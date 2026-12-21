<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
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
        $this->ensureCanManageStore($request, $church);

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
                'created_at' => $order->created_at?->toIso8601String(),
                'items' => $order->items->map(fn ($item): array => [
                    'product_name' => $item->product_name,
                    'variant_label' => $item->variant_label,
                    'quantity' => (int) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'total_price' => (float) $item->total_price,
                ])->all(),
            ]);

        return Inertia::render('Admin/Store', [
            'products' => $products,
            'orders' => $orders,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManageStore($request, $church);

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
        $this->ensureCanManageStore($request, $church);
        abort_unless($product->church_id === $church->id, 404);

        $validated = $this->validateProduct($request);
        $product->update($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.products.updated')]);

        return back();
    }

    public function destroy(Request $request, StoreProduct $product): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManageStore($request, $church);
        abort_unless($product->church_id === $church->id, 404);

        $product->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.products.deleted')]);

        return back();
    }

    public function updateOrderStatus(Request $request, StoreOrder $order, StoreCheckoutService $checkout): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManageStore($request, $church);
        abort_unless($order->church_id === $church->id, 404);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['paid', 'fulfilled', 'cancelled'])],
        ]);

        if ($validated['status'] === 'paid') {
            $checkout->markOrderPaid($order);
        } elseif ($validated['status'] === 'cancelled') {
            $checkout->cancelOrder($order);
        } elseif ($validated['status'] === 'fulfilled') {
            if ($order->status !== 'paid') {
                $checkout->markOrderPaid($order);
            }
            $order->update(['status' => 'fulfilled']);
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

    private function ensureCanManageStore(Request $request, Church $church): void
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $role = ChurchAccess::roleFor($user, $church);
        abort_unless(in_array($role, [
            UserRole::MEDIA,
            UserRole::TREASURER,
            UserRole::LEADER,
            UserRole::CHURCH_LEADER,
            UserRole::SUPERADMIN,
            UserRole::SYSTEM,
        ], true), 403);
    }
}
