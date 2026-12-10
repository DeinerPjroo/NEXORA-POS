<?php

namespace App\Domains\Dining;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

final class DiningChanged implements ShouldBroadcastNow
{
    public function __construct(private int $tenantId, private int $branchId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('dining.'.$this->tenantId.'.'.$this->branchId)];
    }

    public function broadcastAs(): string
    {
        return 'dining.changed';
    }

    public function broadcastWith(): array
    {
        return ['refresh' => true];
    }
}
