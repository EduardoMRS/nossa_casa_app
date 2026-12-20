<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreProduct extends Model
{
    use HasUlids;

    protected $fillable = [
        'church_id',
        'category_id',
        'name',
        'slug',
        'description',
        'price',
        'promotional_price',
        'promotion_active',
        'stock_quantity',
        'max_per_document',
        'variants',
        'images',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'promotional_price' => 'decimal:2',
            'promotion_active' => 'boolean',
            'stock_quantity' => 'integer',
            'max_per_document' => 'integer',
            'variants' => 'array',
            'images' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<StoreStockReservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(StoreStockReservation::class, 'product_id');
    }

    /** @return HasMany<StoreOrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class, 'product_id');
    }

    public function effectivePrice(): float
    {
        if ($this->promotion_active && $this->promotional_price !== null) {
            return (float) $this->promotional_price;
        }

        return (float) $this->price;
    }

    public function activeReservedQuantity(): int
    {
        return (int) $this->reservations()
            ->where('status', 'active')
            ->where('expires_at', '>', now())
            ->sum('quantity');
    }

    public function availableStock(): int
    {
        return max(0, (int) $this->stock_quantity - $this->activeReservedQuantity());
    }
}
