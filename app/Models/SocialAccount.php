<?php

namespace App\Models;

use App\Enums\SocialPlatform;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialAccount extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'church_id',
        'platform',
        'external_id',
        'name',
        'username',
        'page_id',
        'access_token',
        'token_expires_at',
        'is_active',
        'connected_by_id',
    ];

    protected $hidden = [
        'access_token',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'access_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsTo<User, $this> */
    public function connectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by_id');
    }

    /** @return HasMany<SocialPostPublication, $this> */
    public function publications(): HasMany
    {
        return $this->hasMany(SocialPostPublication::class);
    }

    /**
     * @return array{id: string, church_id: string, platform: string, external_id: string, name: string, username: string|null, is_active: bool, token_expires_at: string|null}
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'church_id' => $this->church_id,
            'platform' => $this->platform instanceof SocialPlatform ? $this->platform->value : (string) $this->platform,
            'external_id' => $this->external_id,
            'name' => $this->name,
            'username' => $this->username,
            'is_active' => (bool) $this->is_active,
            'token_expires_at' => $this->token_expires_at?->toIso8601String(),
        ];
    }
}
