<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    use HasUlids;

    protected $fillable = [
        'church_id',
        'gateway_id',
        'provider',
        'provider_reference',
        'payable_type',
        'payable_id',
        'method',
        'currency',
        'gross_amount',
        'discount_amount',
        'net_amount',
        'status',
        'checkout_url',
        'pix_qr_code',
        'boleto_url',
        'metadata',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'net_amount' => 'decimal:2',
            'metadata' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsTo<ChurchPaymentGateway, $this> */
    public function gateway(): BelongsTo
    {
        return $this->belongsTo(ChurchPaymentGateway::class, 'gateway_id');
    }
}
