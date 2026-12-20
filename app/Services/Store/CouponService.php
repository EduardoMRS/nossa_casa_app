<?php

namespace App\Services\Store;

use App\Enums\CouponDiscountType;
use App\Enums\CouponScope;
use App\Models\Church;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class CouponService
{
    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    public static function normalizeDocument(?string $document): ?string
    {
        if ($document === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $document) ?? '';

        return $digits !== '' ? $digits : null;
    }

    /**
     * Validate a coupon for a given scope and amount and compute transparent accounting breakdown.
     *
     * @return array{
     *     coupon: Coupon,
     *     code: string,
     *     discount_type: string,
     *     discount_value: float,
     *     original_amount: float,
     *     discount_amount: float,
     *     final_amount: float,
     *     effective_percentage: float,
     *     is_full_exemption: bool
     * }
     */
    public function validateAndCalculate(
        Church $church,
        string $code,
        string $scope,
        float $amount,
        ?User $user = null,
        ?string $document = null,
    ): array {
        $normalizedCode = self::normalizeCode($code);

        $coupon = Coupon::query()
            ->where('church_id', $church->id)
            ->where('code', $normalizedCode)
            ->first();

        if (! $coupon || ! $coupon->is_active) {
            throw ValidationException::withMessages([
                'coupon_code' => [__('store.coupons.invalid')],
            ]);
        }

        $now = now();

        if ($coupon->starts_at && $now->lt($coupon->starts_at)) {
            throw ValidationException::withMessages([
                'coupon_code' => [__('store.coupons.not_started')],
            ]);
        }

        if ($coupon->expires_at && $now->gt($coupon->expires_at)) {
            throw ValidationException::withMessages([
                'coupon_code' => [__('store.coupons.expired')],
            ]);
        }

        $couponScope = $coupon->scope?->value ?? CouponScope::BOTH->value;
        if ($couponScope !== CouponScope::BOTH->value && $couponScope !== $scope) {
            throw ValidationException::withMessages([
                'coupon_code' => [__('store.coupons.invalid_scope')],
            ]);
        }

        if ($coupon->max_uses !== null && $coupon->used_count >= $coupon->max_uses) {
            throw ValidationException::withMessages([
                'coupon_code' => [__('store.coupons.limit_reached')],
            ]);
        }

        $normalizedDocument = self::normalizeDocument($document);
        if ($coupon->max_uses_per_user !== null && ($user !== null || $normalizedDocument !== null)) {
            $userRedemptions = CouponRedemption::query()
                ->where('coupon_id', $coupon->id)
                ->where(function ($query) use ($user, $normalizedDocument): void {
                    if ($user !== null) {
                        $query->where('user_id', $user->id);
                    }
                    if ($normalizedDocument !== null) {
                        $method = $user !== null ? 'orWhere' : 'where';
                        $query->{$method}('customer_document', $normalizedDocument);
                    }
                })
                ->count();

            if ($userRedemptions >= $coupon->max_uses_per_user) {
                throw ValidationException::withMessages([
                    'coupon_code' => [__('store.coupons.user_limit_reached')],
                ]);
            }
        }

        $originalAmount = round(max(0.0, $amount), 2);
        $discountType = $coupon->discount_type ?? CouponDiscountType::PERCENTAGE;

        $discountAmount = match ($discountType) {
            CouponDiscountType::FREE => $originalAmount,
            CouponDiscountType::PERCENTAGE => round($originalAmount * (min(100.0, max(0.0, (float) $coupon->discount_value)) / 100), 2),
            CouponDiscountType::FIXED => round(min($originalAmount, max(0.0, (float) $coupon->discount_value)), 2),
        };

        $finalAmount = round(max(0.0, $originalAmount - $discountAmount), 2);
        $effectivePercentage = $originalAmount > 0
            ? round(($discountAmount / $originalAmount) * 100, 2)
            : ($discountType === CouponDiscountType::FREE ? 100.0 : 0.0);
        $isFullExemption = $finalAmount <= 0.0;

        return [
            'coupon' => $coupon,
            'code' => $coupon->code,
            'discount_type' => $discountType->value,
            'discount_value' => (float) $coupon->discount_value,
            'original_amount' => $originalAmount,
            'discount_amount' => $discountAmount,
            'final_amount' => $finalAmount,
            'effective_percentage' => $effectivePercentage,
            'is_full_exemption' => $isFullExemption,
        ];
    }

    /**
     * Record a coupon redemption for accounting transparency.
     *
     * @param  array{
     *     coupon: Coupon,
     *     original_amount: float,
     *     discount_amount: float,
     *     final_amount: float,
     *     effective_percentage: float,
     *     is_full_exemption: bool
     * }  $calculation
     */
    public function recordRedemption(
        Church $church,
        array $calculation,
        string $redeemableType,
        string $redeemableId,
        ?User $user = null,
        ?string $document = null,
    ): CouponRedemption {
        /** @var Coupon $coupon */
        $coupon = $calculation['coupon'];
        $coupon->increment('used_count');

        return CouponRedemption::query()->create([
            'coupon_id' => $coupon->id,
            'church_id' => $church->id,
            'user_id' => $user?->id,
            'customer_document' => self::normalizeDocument($document),
            'redeemable_type' => $redeemableType,
            'redeemable_id' => $redeemableId,
            'original_amount' => $calculation['original_amount'],
            'discount_amount' => $calculation['discount_amount'],
            'final_amount' => $calculation['final_amount'],
            'discount_percentage_effective' => $calculation['effective_percentage'],
            'is_full_exemption' => $calculation['is_full_exemption'],
            'redeemed_at' => now(),
        ]);
    }
}
