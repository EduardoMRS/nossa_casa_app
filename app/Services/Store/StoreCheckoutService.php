<?php

namespace App\Services\Store;

use App\Enums\CouponScope;
use App\Enums\UserRole;
use App\Models\Church;
use App\Models\ChurchPaymentGateway;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\StoreProduct;
use App\Models\StoreStockReservation;
use App\Models\User;
use App\Notifications\StoreOrderCreatedNotification;
use App\Services\Payments\PaymentGatewayManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StoreCheckoutService
{
    public const RESERVATION_TTL_MINUTES = 15;

    public function __construct(
        private readonly CouponService $coupons,
        private readonly PaymentGatewayManager $payments,
    ) {}

    /**
     * Release all expired stock reservations and mark their unpaid orders as expired.
     */
    public function releaseExpiredReservations(?string $churchId = null): int
    {
        $query = StoreStockReservation::query()
            ->where('status', 'active')
            ->where('expires_at', '<=', now());

        if ($churchId !== null) {
            $query->where('church_id', $churchId);
        }

        $expiredOrderIds = (clone $query)->pluck('order_id')->unique()->all();
        $count = $query->update(['status' => 'expired']);

        if (! empty($expiredOrderIds)) {
            StoreOrder::query()
                ->whereIn('id', $expiredOrderIds)
                ->whereIn('status', ['reserved', 'pending_payment'])
                ->update([
                    'status' => 'expired',
                    'cancelled_at' => now(),
                ]);
        }

        return $count;
    }

    /**
     * Create a store order with concurrency-safe stock reservation, per-document limit enforcement,
     * coupon transparency, and optional gateway payment initiation.
     *
     * @param  array{
     *     customer_name: string,
     *     customer_email: string,
     *     customer_phone?: string|null,
     *     customer_document?: string|null,
     *     coupon_code?: string|null,
     *     payment_provider?: string|null,
     *     payment_method?: string|null,
     *     items: array<int, array{product_id: string, quantity: int, variant_label?: string|null}>
     * }  $payload
     * @return array{order: StoreOrder, transaction: \App\Models\PaymentTransaction|null}
     */
    public function checkout(Church $church, array $payload, ?User $user = null): array
    {
        $this->releaseExpiredReservations($church->id);

        return DB::transaction(function () use ($church, $payload, $user): array {
            $normalizedDocument = CouponService::normalizeDocument($payload['customer_document'] ?? null);
            $requestedItems = $payload['items'];

            $productIds = collect($requestedItems)->pluck('product_id')->unique()->values()->all();
            $products = StoreProduct::query()
                ->where('church_id', $church->id)
                ->where('is_active', true)
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $subtotal = 0.0;
            $preparedItems = [];

            foreach ($requestedItems as $item) {
                /** @var StoreProduct|null $product */
                $product = $products->get($item['product_id']);
                $quantity = (int) $item['quantity'];

                if (! $product || $quantity < 1) {
                    throw ValidationException::withMessages([
                        'items' => [__('store.errors.product_unavailable')],
                    ]);
                }

                $availableStock = $product->availableStock();
                if ($quantity > $availableStock) {
                    throw ValidationException::withMessages([
                        'items' => [__('store.errors.insufficient_stock', [
                            'product' => $product->name,
                            'available' => $availableStock,
                        ])],
                    ]);
                }

                if ($product->max_per_document !== null) {
                    if ($normalizedDocument === null) {
                        throw ValidationException::withMessages([
                            'customer_document' => [__('store.errors.document_required', [
                                'product' => $product->name,
                            ])],
                        ]);
                    }

                    $alreadyBought = (int) StoreOrderItem::query()
                        ->where('product_id', $product->id)
                        ->whereHas('order', function ($q) use ($church, $normalizedDocument): void {
                            $q->where('church_id', $church->id)
                                ->where('customer_document', $normalizedDocument)
                                ->whereNotIn('status', ['cancelled', 'expired']);
                        })
                        ->sum('quantity');

                    if (($alreadyBought + $quantity) > $product->max_per_document) {
                        throw ValidationException::withMessages([
                            'customer_document' => [__('store.errors.document_limit_exceeded', [
                                'product' => $product->name,
                                'limit' => $product->max_per_document,
                            ])],
                        ]);
                    }
                }

                $unitPrice = $product->effectivePrice();
                $lineTotal = round($unitPrice * $quantity, 2);
                $subtotal = round($subtotal + $lineTotal, 2);

                $preparedItems[] = [
                    'product' => $product,
                    'variant_label' => $item['variant_label'] ?? null,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'total_price' => $lineTotal,
                ];
            }

            $couponCalculation = null;
            $couponCode = trim((string) ($payload['coupon_code'] ?? ''));
            if ($couponCode !== '') {
                $couponCalculation = $this->coupons->validateAndCalculate(
                    $church,
                    $couponCode,
                    CouponScope::STORE->value,
                    $subtotal,
                    $user,
                    $normalizedDocument,
                );
            }

            $discountAmount = $couponCalculation['discount_amount'] ?? 0.0;
            $totalAmount = $couponCalculation['final_amount'] ?? $subtotal;
            $isFullExemption = $couponCalculation['is_full_exemption'] ?? ($totalAmount <= 0.0);

            $discountSummary = $couponCalculation ? [
                'coupon_code' => $couponCalculation['code'],
                'discount_type' => $couponCalculation['discount_type'],
                'nominal_discount' => $couponCalculation['discount_amount'],
                'effective_percentage' => $couponCalculation['effective_percentage'],
                'is_full_exemption' => $isFullExemption,
                'original_amount' => $subtotal,
                'final_amount' => $totalAmount,
            ] : null;

            $expiresAt = now()->addMinutes(self::RESERVATION_TTL_MINUTES);

            $order = StoreOrder::query()->create([
                'church_id' => $church->id,
                'user_id' => $user?->id,
                'coupon_id' => $couponCalculation['coupon']->id ?? null,
                'order_number' => 'ORD-'.strtoupper(Str::random(8)),
                'customer_name' => $payload['customer_name'],
                'customer_email' => $payload['customer_email'],
                'customer_phone' => $payload['customer_phone'] ?? null,
                'customer_document' => $normalizedDocument,
                'status' => $isFullExemption ? 'paid' : 'reserved',
                'subtotal_amount' => $subtotal,
                'discount_amount' => $discountAmount,
                'total_amount' => $totalAmount,
                'is_full_exemption' => $isFullExemption,
                'discount_summary' => $discountSummary,
                'payment_provider' => $isFullExemption ? 'exempt' : ($payload['payment_provider'] ?? null),
                'payment_method' => $isFullExemption ? 'exempt' : ($payload['payment_method'] ?? 'pix'),
                'reservation_expires_at' => $isFullExemption ? null : $expiresAt,
                'paid_at' => $isFullExemption ? now() : null,
            ]);

            foreach ($preparedItems as $line) {
                /** @var StoreProduct $product */
                $product = $line['product'];

                $order->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'variant_label' => $line['variant_label'],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'total_price' => $line['total_price'],
                ]);

                if ($isFullExemption) {
                    $product->decrement('stock_quantity', $line['quantity']);
                    StoreStockReservation::query()->create([
                        'church_id' => $church->id,
                        'product_id' => $product->id,
                        'order_id' => $order->id,
                        'quantity' => $line['quantity'],
                        'status' => 'committed',
                        'expires_at' => now(),
                    ]);
                } else {
                    StoreStockReservation::query()->create([
                        'church_id' => $church->id,
                        'product_id' => $product->id,
                        'order_id' => $order->id,
                        'quantity' => $line['quantity'],
                        'status' => 'active',
                        'expires_at' => $expiresAt,
                    ]);
                }
            }

            if ($couponCalculation !== null) {
                $this->coupons->recordRedemption(
                    $church,
                    $couponCalculation,
                    'store_order',
                    $order->id,
                    $user,
                    $normalizedDocument,
                );
            }

            $transaction = null;
            if (! $isFullExemption && ! empty($payload['payment_provider'])) {
                $gateway = ChurchPaymentGateway::query()
                    ->where('church_id', $church->id)
                    ->where('provider', $payload['payment_provider'])
                    ->where('is_active', true)
                    ->first();

                if ($gateway) {
                    $transaction = $this->payments->createCharge($church, $gateway, [
                        'payable_type' => 'store_order',
                        'payable_id' => $order->id,
                        'method' => $payload['payment_method'] ?? 'pix',
                        'gross_amount' => $subtotal,
                        'discount_amount' => $discountAmount,
                        'net_amount' => $totalAmount,
                        'description' => "{$church->name} - {$order->order_number}",
                        'customer_name' => $order->customer_name,
                        'customer_email' => $order->customer_email,
                        'customer_document' => $order->customer_document,
                    ]);
                    $order->update(['status' => 'pending_payment']);
                }
            }

            $freshOrder = $order->fresh(['items', 'coupon']);

            $this->notifyChurchTeam($church, $freshOrder);

            return [
                'order' => $freshOrder,
                'transaction' => $transaction,
            ];
        });
    }

    private function notifyChurchTeam(Church $church, StoreOrder $order): void
    {
        try {
            $recipients = User::query()
                ->whereHas('profile', fn ($q) => $q->where('church_id', $church->id))
                ->whereIn('role', [
                    UserRole::MEDIA->value,
                    UserRole::LEADER->value,
                    UserRole::TREASURER->value,
                    UserRole::CHURCH_LEADER->value,
                ])
                ->get();

            if ($recipients->isNotEmpty()) {
                Notification::send($recipients, new StoreOrderCreatedNotification($order));
            }
        } catch (\Throwable) {
            // Do not block order checkout if notification dispatch fails
        }
    }

    /**
     * Commit stock reservations and mark an order as paid.
     */
    public function markOrderPaid(StoreOrder $order): StoreOrder
    {
        if ($order->status === 'paid' || $order->status === 'fulfilled') {
            return $order;
        }

        return DB::transaction(function () use ($order): StoreOrder {
            $reservations = $order->reservations()->where('status', 'active')->get();

            foreach ($reservations as $reservation) {
                $product = StoreProduct::query()->lockForUpdate()->find($reservation->product_id);
                if ($product) {
                    $product->stock_quantity = max(0, (int) $product->stock_quantity - (int) $reservation->quantity);
                    $product->save();
                }
                $reservation->update(['status' => 'committed']);
            }

            $order->update([
                'status' => 'paid',
                'paid_at' => $order->paid_at ?? now(),
                'reservation_expires_at' => null,
            ]);

            return $order->fresh(['items']);
        });
    }

    /**
     * Cancel an order and release or restore its stock.
     */
    public function cancelOrder(StoreOrder $order): StoreOrder
    {
        if ($order->status === 'cancelled') {
            return $order;
        }

        return DB::transaction(function () use ($order): StoreOrder {
            $reservations = $order->reservations()->get();

            foreach ($reservations as $reservation) {
                if ($reservation->status === 'committed') {
                    $product = StoreProduct::query()->lockForUpdate()->find($reservation->product_id);
                    if ($product) {
                        $product->increment('stock_quantity', (int) $reservation->quantity);
                    }
                    $reservation->update(['status' => 'released']);
                } elseif ($reservation->status === 'active') {
                    $reservation->update(['status' => 'released']);
                }
            }

            $order->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'reservation_expires_at' => null,
            ]);

            return $order->fresh(['items']);
        });
    }
}
