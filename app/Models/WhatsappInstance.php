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
        'phone_number',
        'status',
        'api_token',
        'allowed_roles',
        'qr_code',
        'last_connected_at',
    ];

    protected $hidden = [
        'api_token',
    ];

    protected $attributes = [
        'status' => 'disconnected',
    ];

    protected function casts(): array
    {
        return [
            'api_token' => 'encrypted',
            'allowed_roles' => 'array',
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
        if (in_array($user->role, [UserRole::SYSTEM, UserRole::CHURCH_LEADER], true)) {
            return true;
        }

        $roleValue = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;
        $allowed = is_array($this->allowed_roles) ? $this->allowed_roles : [];

        return in_array($roleValue, $allowed, true);
    }

    /**
     * @return array{id: string, church_id: string, instance_name: string, phone_number: string|null, status: string, allowed_roles: list<string>, qr_code: string|null, last_connected_at: string|null}
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'church_id' => $this->church_id,
            'instance_name' => $this->instance_name,
            'phone_number' => $this->phone_number,
            'status' => $this->status,
            'allowed_roles' => array_values($this->allowed_roles ?? []),
            'qr_code' => $this->qr_code,
            'last_connected_at' => $this->last_connected_at?->toIso8601String(),
        ];
    }
}
