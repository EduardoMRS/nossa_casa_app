<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KidsCheckin extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'kids_checkins';

    protected $fillable = [
        'church_id',
        'kids_child_id',
        'room_name',
        'checkin_guardian_id',
        'expected_pickup_guardian_id',
        'actual_pickup_guardian_id',
        'checked_in_by_id',
        'checked_out_by_id',
        'pickup_code',
        'checkin_method',
        'checkout_method',
        'checked_in_at',
        'checked_out_at',
    ];

    protected function casts(): array
    {
        return [
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsTo<KidsChild, $this> */
    public function child(): BelongsTo
    {
        return $this->belongsTo(KidsChild::class, 'kids_child_id');
    }

    /** @return BelongsTo<KidsGuardian, $this> */
    public function checkinGuardian(): BelongsTo
    {
        return $this->belongsTo(KidsGuardian::class, 'checkin_guardian_id');
    }

    /** @return BelongsTo<KidsGuardian, $this> */
    public function expectedPickupGuardian(): BelongsTo
    {
        return $this->belongsTo(KidsGuardian::class, 'expected_pickup_guardian_id');
    }

    /** @return BelongsTo<KidsGuardian, $this> */
    public function actualPickupGuardian(): BelongsTo
    {
        return $this->belongsTo(KidsGuardian::class, 'actual_pickup_guardian_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by_id');
    }
}
