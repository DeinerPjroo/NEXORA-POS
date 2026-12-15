<?php

namespace Tests\Unit;

use App\Domains\Development\RestaurantSimulationPlan;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;

class RestaurantSimulationPlanUnitTest extends TestCase
{
    private function input(): array
    {
        return ['tenant' => 1, 'branch' => 1, 'from' => '2026-11-15', 'to' => '2026-12-14', 'seed' => 'louis-v1', 'batch' => 'louis-month-demo', 'daily_orders' => 90];
    }

    public function test_plan_is_reproducible_conserves_counts_and_increases_weekend_activity(): void
    {
        $engine = new RestaurantSimulationPlan;
        $now = CarbonImmutable::parse('2026-12-15 12:00', 'America/Bogota');
        $plan = $engine->build($this->input(), 'America/Bogota', $now);
        $this->assertSame($plan, $engine->build($this->input(), 'America/Bogota', $now));
        $this->assertCount(30, $plan['days']);
        $this->assertSame(2700, array_sum(array_column($plan['days'], 'orders')));
        $weekend = $weekday = $weekendDays = $weekdayDays = 0;
        foreach ($plan['days'] as $day) {
            $this->assertSame($day['orders'], array_sum($day['channels']));
            $this->assertTrue(Uuid::isValid($day['namespace']));
            if (CarbonImmutable::parse($day['date'])->isWeekend()) {
                $weekend += $day['orders'];
                $weekendDays++;
            } else {
                $weekday += $day['orders'];
                $weekdayDays++;
            }
        }
        $this->assertGreaterThan($weekday * $weekendDays, $weekend * $weekdayDays);
        $this->assertSame(0, $plan['generated_orders']);
        $this->assertNull($plan['financial_total']);
        $this->assertNotSame($plan['plan_hash'], $engine->build([...$this->input(), 'seed' => 'other'], 'America/Bogota', $now)['plan_hash']);
    }

    public function test_plan_rejects_current_future_reversed_invalid_dates_and_path_like_batch(): void
    {
        $now = CarbonImmutable::parse('2026-12-15 12:00', 'America/Bogota');
        foreach ([['to' => '2026-12-15'], ['to' => '2026-11-14'], ['from' => '2026-02-30'], ['batch' => '../other']] as $override) {
            try {
                (new RestaurantSimulationPlan)->build([...$this->input(), ...$override], 'America/Bogota', $now);
                $this->fail('Invalid plan accepted.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
