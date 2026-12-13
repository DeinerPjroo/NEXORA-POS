<?php

namespace App\Domains\Sales;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

final class PaymentsChanged implements ShouldBroadcastNow
{
    public function __construct(private int $tenantId, private int $branchId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('payments.'.$this->tenantId.'.'.$this->branchId)];
    }

    public function broadcastAs(): string
    {
        return 'payments.changed';
    }

    public function broadcastWith(): array
    {
        return ['refresh' => true];
    }
}
