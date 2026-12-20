<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CouponDiscountType;
use App\Enums\CouponScope;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\Coupon;
use App\Services\Store\CouponService;
use App\Support\ChurchAccess;
use App\Support\ChurchDomainContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CouponController extends Controller
{
    public function index(Request $request): Response
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManageCoupons($request, $church);

        $coupons = Coupon::query()
            ->where('church_id', $church->id)
            ->withSum('redemptions as total_discount_granted', 'discount_amount')
            ->withCount(['redemptions as full_exemptions_count' => fn ($q) => $q->where('is_full_exemption', true)])
            ->latest()
            ->get()
            ->map(fn (Coupon $coupon): array => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'description' => $coupon->description,
                'scope' => $coupon->scope?->value ?? CouponScope::BOTH->value,
                'discount_type' => $coupon->discount_type?->value ?? CouponDiscountType::PERCENTAGE->value,
                'discount_value' => (float) $coupon->discount_value,
                'max_uses' => $coupon->max_uses,
                'max_uses_per_user' => $coupon->max_uses_per_user,
                'used_count' => (int) $coupon->used_count,
                'starts_at' => $coupon->starts_at?->toIso8601String(),
                'expires_at' => $coupon->expires_at?->toIso8601String(),
                'is_active' => (bool) $coupon->is_active,
                'total_discount_granted' => (float) ($coupon->total_discount_granted ?? 0),
                'full_exemptions_count' => (int) ($coupon->full_exemptions_count ?? 0),
            ]);

        return Inertia::render('Admin/Coupons', [
            'coupons' => $coupons,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManageCoupons($request, $church);

        $validated = $this->validateCoupon($request, $church);

        Coupon::query()->create([
            ...$validated,
            'church_id' => $church->id,
            'created_by' => $request->user()?->id,
            'code' => CouponService::normalizeCode($validated['code']),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.coupons.created')]);

        return back();
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManageCoupons($request, $church);
        abort_unless($coupon->church_id === $church->id, 404);

        $validated = $this->validateCoupon($request, $church, $coupon->id);

        $coupon->update([
            ...$validated,
            'code' => CouponService::normalizeCode($validated['code']),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.coupons.updated')]);

        return back();
    }

    public function destroy(Request $request, Coupon $coupon): RedirectResponse
    {
        $church = $this->currentChurch($request);
        $this->ensureCanManageCoupons($request, $church);
        abort_unless($coupon->church_id === $church->id, 404);

        $coupon->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('store.coupons.deleted')]);

        return back();
    }

    public function validateCode(Request $request, CouponService $service): JsonResponse
    {
        $church = app(ChurchDomainContext::class)->church() ?? $request->user()?->church;
        abort_if($church === null, 404);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64'],
            'scope' => ['required', Rule::in([CouponScope::STORE->value, CouponScope::EVENTS->value])],
            'amount' => ['required', 'numeric', 'min:0'],
            'customer_document' => ['nullable', 'string', 'max:64'],
        ]);

        $calculation = $service->validateAndCalculate(
            $church,
            $validated['code'],
            $validated['scope'],
            (float) $validated['amount'],
            $request->user(),
            $validated['customer_document'] ?? null,
        );

        return response()->json([
            'valid' => true,
            'code' => $calculation['code'],
            'discount_type' => $calculation['discount_type'],
            'discount_value' => $calculation['discount_value'],
            'original_amount' => $calculation['original_amount'],
            'discount_amount' => $calculation['discount_amount'],
            'final_amount' => $calculation['final_amount'],
            'effective_percentage' => $calculation['effective_percentage'],
            'is_full_exemption' => $calculation['is_full_exemption'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCoupon(Request $request, Church $church, ?string $ignoreId = null): array
    {
        $codeRule = Rule::unique('coupons', 'code')
            ->where('church_id', $church->id);

        if ($ignoreId !== null) {
            $codeRule->ignore($ignoreId);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', $codeRule],
            'description' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', Rule::enum(CouponScope::class)],
            'discount_type' => ['required', Rule::enum(CouponDiscountType::class)],
            'discount_value' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'max_uses_per_user' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['boolean'],
        ]);

        if ($validated['discount_type'] === CouponDiscountType::FREE->value) {
            $validated['discount_value'] = 100;
        } elseif ($validated['discount_type'] === CouponDiscountType::PERCENTAGE->value) {
            $validated['discount_value'] = min(100, (float) ($validated['discount_value'] ?? 0));
        } else {
            $validated['discount_value'] = (float) ($validated['discount_value'] ?? 0);
        }

        return $validated;
    }

    private function currentChurch(Request $request): Church
    {
        $church = app(ChurchDomainContext::class)->church() ?? $request->user()?->church;
        abort_if($church === null, 404);

        return $church;
    }

    private function ensureCanManageCoupons(Request $request, Church $church): void
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $role = ChurchAccess::roleFor($user, $church);
        abort_unless(in_array($role, [
            UserRole::TREASURER,
            UserRole::LEADER,
            UserRole::CHURCH_LEADER,
            UserRole::SUPERADMIN,
            UserRole::SYSTEM,
        ], true), 403);
    }
}
