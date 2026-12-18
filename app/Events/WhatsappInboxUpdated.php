<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WhatsappInboxUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly string $churchId,
        public readonly ?string $ticketId = null,
        public readonly string $eventType = 'updated',
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('whatsapp.church.'.$this->churchId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'whatsapp.inbox.updated';
    }

    /** @return array{church_id: string, ticket_id: string|null, event_type: string} */
    public function broadcastWith(): array
    {
        return [
            'church_id' => $this->churchId,
            'ticket_id' => $this->ticketId,
            'event_type' => $this->eventType,
        ];
    }
}
