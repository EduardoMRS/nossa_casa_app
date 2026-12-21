<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChurchRole extends Model
{
    use HasUlids;

    protected $fillable = [
        'church_id',
        'slug',
        'name',
        'description',
        'base_role',
        'is_system_default',
        'permissions',
    ];

    protected function casts(): array
    {
        return [
            'is_system_default' => 'boolean',
            'permissions' => 'array',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return HasMany<UserProfile, $this> */
    public function userProfiles(): HasMany
    {
        return $this->hasMany(UserProfile::class, 'church_role_id');
    }
}
