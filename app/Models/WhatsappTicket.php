<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WhatsappTicket extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'church_id',
        'whatsapp_instance_id',
        'contact_phone',
        'contact_name',
        'contact_avatar_url',
        'user_id',
        'assigned_to_id',
        'department_role',
        'status',
        'ai_paused',
        'human_requested',
        'unread_count',
        'last_message_preview',
        'last_message_at',
        'closed_at',
    ];

    protected $attributes = [
        'status' => 'open',
        'ai_paused' => false,
        'human_requested' => false,
        'unread_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'ai_paused' => 'boolean',
            'human_requested' => 'boolean',
            'unread_count' => 'integer',
            'last_message_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Church, $this> */
    public function church(): BelongsTo
    {
        return $this->belongsTo(Church::class);
    }

    /** @return BelongsTo<WhatsappInstance, $this> */
    public function instance(): BelongsTo
    {
        return $this->belongsTo(WhatsappInstance::class, 'whatsapp_instance_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    /** @return HasMany<WhatsappMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }
}
