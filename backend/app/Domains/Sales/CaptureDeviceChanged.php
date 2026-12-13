<?php

namespace App\Domains\Sales;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

final class CaptureDeviceChanged implements ShouldBroadcastNow
{
    public function __construct(private string $publicId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('capture-device.'.$this->publicId)];
    }

    public function broadcastAs(): string
    {
        return 'capture.changed';
    }

    public function broadcastWith(): array
    {
        return ['refresh' => true];
    }
}
