<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class KidsGuardian extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'kids_guardians';

    protected $fillable = [
        'church_id',
        'user_id',
        'name',
        'phone',
        'relationship',
    ];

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

    /** @return BelongsToMany<KidsChild, $this> */
    public function children(): BelongsToMany
    {
        return $this->belongsToMany(KidsChild::class, 'kids_child_guardian')
            ->withPivot('is_authorized_pickup')
            ->withTimestamps();
    }

    /** @return HasOne<FaceProfile, $this> */
    public function faceProfile(): HasOne
    {
        return $this->hasOne(FaceProfile::class, 'subject_id')
            ->where('subject_type', FaceProfile::SUBJECT_GUARDIAN);
    }
}
