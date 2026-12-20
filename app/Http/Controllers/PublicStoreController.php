<?php

namespace App\Http\Controllers;

use App\Enums\PaymentProvider;
use App\Models\ChurchPaymentGateway;
use App\Models\StoreProduct;
use App\Services\Store\StoreCheckoutService;
use App\Support\ChurchDomainContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PublicStoreController extends Controller
{
    public function index(StoreCheckoutService $checkout): Response
    {
        $church = app(ChurchDomainContext::class)->church();
        abort_if($church === null, 404);

        $checkout->releaseExpiredReservations($church->id);

        $products = StoreProduct::query()
            ->where('church_id', $church->id)
            ->where('is_active', true)
            ->latest()
            ->get()
            ->map(fn (StoreProduct $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'description' => $product->description,
                'price' => (float) $product->price,
                'promotional_price' => $product->promotional_price !== null ? (float) $product->promotional_price : null,
                'promotion_active' => (bool) $product->promotion_active,
                'effective_price' => $product->effectivePrice(),
                'available_stock' => $product->availableStock(),
                'max_per_document' => $product->max_per_document,
                'variants' => $product->variants ?? [],
                'images' => $product->images ?? [],
            ]);

        $gateways = ChurchPaymentGateway::query()
            ->where('church_id', $church->id)
            ->where('is_active', true)
            ->get()
            ->map(fn (ChurchPaymentGateway $gateway): array => [
                'provider' => $gateway->provider instanceof PaymentProvider ? $gateway->provider->value : (string) $gateway->provider,
                'label' => $gateway->label ?: strtoupper((string) ($gateway->provider?->value ?? $gateway->provider)),
                'supported_methods' => $gateway->supported_methods ?? ['pix', 'card'],
            ]);

        return Inertia::render('Store/Index', [
            'church' => ['id' => $church->id, 'name' => $church->name],
            'products' => $products,
            'gateways' => $gateways,
        ]);
    }

    public function checkout(Request $request, StoreCheckoutService $checkout): JsonResponse
    {
        $church = app(ChurchDomainContext::class)->church();
        abort_if($church === null, 404);

        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:160'],
            'customer_email' => ['required', 'email', 'max:160'],
            'customer_phone' => ['nullable', 'string', 'max:40'],
            'customer_document' => ['nullable', 'string', 'max:64'],
            'coupon_code' => ['nullable', 'string', 'max:64'],
            'payment_provider' => ['nullable', Rule::enum(PaymentProvider::class)],
            'payment_method' => ['nullable', Rule::in(['card', 'pix', 'boleto'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'string'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'items.*.variant_label' => ['nullable', 'string', 'max:120'],
        ]);

        $result = $checkout->checkout($church, $validated, $request->user());
        $order = $result['order'];
        $transaction = $result['transaction'];

        return response()->json([
            'order' => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status,
                'subtotal_amount' => (float) $order->subtotal_amount,
                'discount_amount' => (float) $order->discount_amount,
                'total_amount' => (float) $order->total_amount,
                'is_full_exemption' => (bool) $order->is_full_exemption,
                'discount_summary' => $order->discount_summary,
                'reservation_expires_at' => $order->reservation_expires_at?->toIso8601String(),
            ],
            'payment' => $transaction ? [
                'id' => $transaction->id,
                'provider' => $transaction->provider,
                'provider_reference' => $transaction->provider_reference,
                'status' => $transaction->status,
                'checkout_url' => $transaction->checkout_url,
                'pix_qr_code' => $transaction->pix_qr_code,
                'boleto_url' => $transaction->boleto_url,
            ] : null,
        ], 201);
    }
}
