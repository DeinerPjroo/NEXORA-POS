<?php

namespace App\Domains\Identity;

// Experimental clock evidence only; does not anchor time or change grant expiry.
final class LocalClockEvidence
{
    public static function sample(object $clock, string $boot, int $wall, int $tick): array
    {
        $expected = (int) $clock->anchor_wall + intdiv($tick - (int) $clock->anchor_tick, 1000000000);
        $reason = match (true) {
            $clock->boot_uuid !== $boot => 'boot_changed',
            $wall < (int) $clock->last_wall => 'utc_backwards',
            $tick < (int) $clock->anchor_tick => 'monotonic_backwards',
            abs($wall - $expected) > 5 => 'utc_monotonic_difference',
            default => null,
        };

        return ['reason' => $reason, 'observed_wall' => $wall, 'observed_tick_ns' => $tick,
            'expected_wall' => $expected, 'difference_seconds' => $wall - $expected,
            'last_wall' => (int) $clock->last_wall, 'anchor_wall' => (int) $clock->anchor_wall,
            'anchor_tick_ns' => (int) $clock->anchor_tick, 'persisted_boot' => $clock->boot_uuid,
            'current_boot' => $boot, 'tolerance_seconds' => 5];
    }
}
