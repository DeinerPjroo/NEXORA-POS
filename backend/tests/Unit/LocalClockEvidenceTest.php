<?php

namespace Tests\Unit;

use App\Domains\Identity\LocalClockEvidence;
use PHPUnit\Framework\TestCase;

final class LocalClockEvidenceTest extends TestCase
{
    public function test_observed_post_resume_sample_still_blocks_with_exact_evidence(): void
    {
        $c = (object) ['boot_uuid' => 'same', 'last_wall' => 1798150072, 'anchor_wall' => 1798150018, 'anchor_tick' => 26956891616600];
        $wall = 1798192824;
        $tick = 69769625180000;
        // Reproduce the original condition before checking its instrumented replacement.
        self::assertTrue(abs($wall - ($c->anchor_wall + intdiv($tick - $c->anchor_tick, 1000000000))) > 5);
        $result = LocalClockEvidence::sample($c, 'same', $wall, $tick);
        self::assertSame('utc_monotonic_difference', $result['reason']);
        self::assertSame(1798192830, $result['expected_wall']);
        self::assertSame(-6, $result['difference_seconds']);
        self::assertSame(5, $result['tolerance_seconds']);
    }

    public function test_boundaries_and_long_consistent_interruption_do_not_relax_protection(): void
    {
        $c = (object) ['boot_uuid' => 'same', 'last_wall' => 1000, 'anchor_wall' => 1000, 'anchor_tick' => 1000000000000];
        self::assertNull(LocalClockEvidence::sample($c, 'same', 44200, 44200000000000)['reason']);
        self::assertNull(LocalClockEvidence::sample($c, 'same', 1005, 1000000000000)['reason']);
        self::assertSame('utc_monotonic_difference', LocalClockEvidence::sample($c, 'same', 1006, 1000000000000)['reason']);
        self::assertSame('utc_monotonic_difference', LocalClockEvidence::sample($c, 'same', 1000, 1006000000000)['reason']);
        self::assertSame('boot_changed', LocalClockEvidence::sample($c, 'different', 1000, 1000000000000)['reason']);
        self::assertSame('utc_backwards', LocalClockEvidence::sample($c, 'same', 999, 1000000000000)['reason']);
        self::assertSame('monotonic_backwards', LocalClockEvidence::sample($c, 'same', 1000, 999999999999)['reason']);
    }
}
