<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class KidsChild extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'kids_children';

    protected $fillable = [
        'church_id',
        'name',
        'birth_date',
        'allergies',
        'notes',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsToMany<KidsGuardian, $this> */
    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(KidsGuardian::class, 'kids_child_guardian')
            ->withPivot('is_authorized_pickup')
            ->withTimestamps();
    }

    /** @return HasMany<KidsCheckin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(KidsCheckin::class, 'kids_child_id');
    }

    /** @return HasOne<FaceProfile, $this> */
    public function faceProfile(): HasOne
    {
        return $this->hasOne(FaceProfile::class, 'subject_id')
            ->where('subject_type', FaceProfile::SUBJECT_CHILD);
    }
}
