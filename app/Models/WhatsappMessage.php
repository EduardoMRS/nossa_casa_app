<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessage extends Model
{
    use HasFactory, HasUlids;

    protected $fillable = [
        'whatsapp_ticket_id',
        'external_id',
        'direction',
        'sender_id',
        'body',
        'media_url',
        'media_type',
        'media_mime',
        'media_filename',
        'buttons',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'buttons' => 'array',
            'sent_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<WhatsappTicket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(WhatsappTicket::class, 'whatsapp_ticket_id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
