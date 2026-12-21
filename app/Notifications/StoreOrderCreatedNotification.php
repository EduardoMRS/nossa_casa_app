<?php

namespace App\Notifications;

use App\Models\StoreOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class StoreOrderCreatedNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly StoreOrder $order) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'store_order_created',
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'customer_name' => $this->order->customer_name,
            'status' => $this->order->status,
            'total_amount' => (float) $this->order->total_amount,
            'is_full_exemption' => (bool) $this->order->is_full_exemption,
            'items_count' => (int) $this->order->items()->sum('quantity'),
        ];
    }
}
