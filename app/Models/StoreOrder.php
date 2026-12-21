<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreOrder extends Model
{
    use HasUlids;

    protected $fillable = [
        'church_id',
        'user_id',
        'coupon_id',
        'order_number',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_document',
        'status',
        'subtotal_amount',
        'discount_amount',
        'total_amount',
        'is_full_exemption',
        'discount_summary',
        'payment_provider',
        'payment_method',
        'tracking_code',
        'tracking_url',
        'reservation_expires_at',
        'paid_at',
        'shipped_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'is_full_exemption' => 'boolean',
            'discount_summary' => 'array',
            'reservation_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return HasMany<StoreOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class, 'order_id');
    }

    /** @return HasMany<StoreStockReservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(StoreStockReservation::class, 'order_id');
    }
}
