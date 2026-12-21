<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappInstance extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'church_id',
        'instance_name',
        'label',
        'phone_number',
        'status',
        'api_token',
        'allowed_roles',
        'allowed_user_ids',
        'ai_enabled',
        'ai_guide',
        'qr_code',
        'last_connected_at',
    ];

    protected $hidden = [
        'api_token',
    ];

    protected $attributes = [
        'status' => 'disconnected',
        'ai_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'api_token' => 'encrypted',
            'allowed_roles' => 'array',
            'allowed_user_ids' => 'array',
            'ai_enabled' => 'boolean',
            'last_connected_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return HasMany<WhatsappTicket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(WhatsappTicket::class);
    }

    public function allowsUser(User $user): bool
    {
        if ($user->role === UserRole::GUEST) {
            return false;
        }

        if ($user->role === UserRole::SYSTEM) {
            return true;
        }

        if ($this->church_id !== null && app(\App\Support\ChurchAccess::class)->hasPermission($user, $this->church_id, \App\Enums\ChurchPermission::WHATSAPP_MANAGE)) {
            return true;
        }

        $allowedUsers = is_array($this->allowed_user_ids) ? $this->allowed_user_ids : [];
        if (in_array((string) $user->id, array_map('strval', $allowedUsers), true)) {
            return true;
        }

        if ($user->role === UserRole::MEMBER) {
            return $this->church_id !== null
                && app(\App\Support\ChurchAccess::class)->hasPermission($user, $this->church_id, \App\Enums\ChurchPermission::WHATSAPP_VIEW);
        }

        if ($user->role === UserRole::CHURCH_LEADER) {
            return true;
        }

        $roleValue = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;
        $allowedRoles = is_array($this->allowed_roles) ? $this->allowed_roles : [];

        return in_array($roleValue, $allowedRoles, true);
    }

    /**
     * @return array{id: string, church_id: string, instance_name: string, label: string|null, phone_number: string|null, status: string, allowed_roles: list<string>, allowed_user_ids: list<string>, ai_enabled: bool, ai_guide: string|null, qr_code: string|null, last_connected_at: string|null}
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'church_id' => $this->church_id,
            'instance_name' => $this->instance_name,
            'label' => $this->label,
            'phone_number' => $this->phone_number,
            'status' => $this->status,
            'allowed_roles' => array_values($this->allowed_roles ?? []),
            'allowed_user_ids' => array_values($this->allowed_user_ids ?? []),
            'ai_enabled' => (bool) $this->ai_enabled,
            'ai_guide' => $this->ai_guide,
            'qr_code' => $this->qr_code,
            'last_connected_at' => $this->last_connected_at?->toIso8601String(),
        ];
    }
}
