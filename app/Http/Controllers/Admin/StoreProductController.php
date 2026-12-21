<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ChurchPermission;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Services\Store\StoreCheckoutService;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StoreProductController extends Controller
{
    public function index(Request $request, StoreCheckoutService $checkout): Response
    {
        $church = $this->currentChurch($request);
        $this->ensureStorePermission($request, $church, [
            ChurchPermission::STORE_VIEW,
            ChurchPermission::STORE_CREATE,
            ChurchPermission::STORE_EDIT,
            ChurchPermission::STORE_DELETE,
            ChurchPermission::STORE_ORDERS_MANAGE,
        ]);

        $checkout->releaseExpiredReservations($church->id);

        $products = StoreProduct::query()
            ->where('church_id', $church->id)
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
                'stock_quantity' => (int) $product->stock_quantity,
                'reserved_quantity' => $product->activeReservedQuantity(),
                'available_stock' => $product->availableStock(),
                'max_per_document' => $product->max_per_document,
                'variants' => $product->variants ?? [],
                'images' => $product->images ?? [],
                'is_active' => (bool) $product->is_active,
            ]);

        $orders = StoreOrder::query()
            ->where('church_id', $church->id)
            ->with(['items', 'coupon'])
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn (StoreOrder $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name,
                'customer_email' => $order->customer_email,
                'customer_document' => $order->customer_document,
                'status' => $order->status,
                'subtotal_amount' => (float) $order->subtotal_amount,
                'discount_amount' => (float) $order->discount_amount,
                'total_amount' => (float) $order->total_amount,
                'is_full_exemption' => (bool) $order->is_full_exemption,
                'discount_summary' => $order->discount_summary,
                'payment_provider' => $order->payment_provider,
                'payment_method' => $order->payment_method,
                'tracking_code' => $order->tracking_code,
                'tracking_url' => $order->tracking_url,
                'shipped_at' => $order->shipped_at?->toIso8601String(),
                'created_at' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn ($item): array => [
                    'product_name' => $item->product_name,
                    'variant_label' => $item->variant_label,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'total_price' => (float) $item->total_price,
                ])->all(),
            ]);

        $salesSummary = [
            'total_orders' => $orders->count(),
            'paid_orders' => $orders->whereIn('status', ['paid', 'preparing', 'shipped', 'fulfilled'])->count(),
            'reserved_orders' => $orders->whereIn('status', ['reserved', 'pending_payment'])->count(),
            'shipped_orders' => $orders->whereIn('status', ['shipped', 'fulfilled'])->count(),
            'net_revenue' => round((float) $orders->whereIn('status', ['paid', 'preparing', 'shipped', 'fulfilled'])->sum('total_amount'), 2),
        ];

        return Inertia::render('Admin/Store', [
            'products' => $products,
            'orders' => $orders,
            'salesSummary' => $salesSummary,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureStorePermission($request, $church, [ChurchPermission::STORE_CREATE]);

        $validated = $this->validateProduct($request);
        $baseSlug = Str::slug($validated['name']);
        $slug = $baseSlug;
        $counter = 2;
        while (StoreProduct::query()->where('church_id', $church->id)->where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        StoreProduct::query()->create([
            ...$validated,
            'church_id' => $church->id,
            'slug' => $slug,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.products.created')]);

        return back();
    }

    public function update(Request $request, StoreProduct $product): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureStorePermission($request, $church, [ChurchPermission::STORE_EDIT]);
        abort_unless($product->church_id === $church->id, 404);

        $validated = $this->validateProduct($request);
        $product->update($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.products.updated')]);

        return back();
    }

    public function destroy(Request $request, StoreProduct $product): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureStorePermission($request, $church, [ChurchPermission::STORE_DELETE]);
        abort_unless($product->church_id === $church->id, 404);

        $product->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.products.deleted')]);

        return back();
    }

    public function updateOrderStatus(Request $request, StoreOrder $order, StoreCheckoutService $checkout): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureStorePermission($request, $church, [ChurchPermission::STORE_ORDERS_MANAGE]);
        abort_unless($order->church_id === $church->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['paid', 'preparing', 'shipped', 'fulfilled', 'cancelled'])],
            'tracking_code' => ['nullable', 'string', 'max:120'],
            'tracking_url' => ['nullable', 'url', 'max:500'],
        ]);

        if ($validated['status'] === 'paid') {
            $checkout->markOrderPaid($order);
        } elseif ($validated['status'] === 'cancelled') {
            $checkout->cancelOrder($order);
        } else {
            if (in_array($order->status, ['reserved', 'pending_payment'], true)) {
                $checkout->markOrderPaid($order);
            }
            $update = ['status' => $validated['status']];
            if (array_key_exists('tracking_code', $validated)) {
                $update['tracking_code'] = $validated['tracking_code'] ?: null;
            }
            if (array_key_exists('tracking_url', $validated)) {
                $update['tracking_url'] = $validated['tracking_url'] ?: null;
            }
            if ($validated['status'] === 'shipped' && $order->shipped_at === null) {
                $update['shipped_at'] = now();
            }
            $order->update($update);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.orders.status_updated')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProduct(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'promotional_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'promotion_active' => ['boolean'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:999999'],
            'max_per_document' => ['nullable', 'integer', 'min:1', 'max:999'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['string', 'max:80'],
            'images' => ['nullable', 'array'],
            'images.*' => ['string', 'max:500'],
            'is_active' => ['boolean'],
        ]);
    }

    private function currentChurch(Request $request): Church
    {
        $church = app(ChurchDomainContext::class)->church() ?? $request->user()?->church;
        abort_if($church === null, 404);

        return $church;
    }

    /**
     * @param  list<ChurchPermission>  $permissions
     */
    private function ensureStorePermission(Request $request, Church $church, array $permissions): void
    {
        abort_unless(
            $this->churchAccess()->hasAnyPermission($request->user(), $church->id, $permissions),
            403,
        );
    }
}
