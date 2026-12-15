<?php

namespace App\Domains\Development;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Ramsey\Uuid\Uuid;
use Random\Engine\Mt19937;
use Random\Randomizer;

final class RestaurantSimulationPlan
{
    public function build(array $data, string $timezone, CarbonImmutable $realNow): array
    {
        $from = $this->date($data['from'], $timezone);
        $to = $this->date($data['to'], $timezone);
        $days = (int) $from->diffInDays($to, false) + 1;
        if ($days < 1 || $days > 31 || $to->gte($realNow->setTimezone($timezone)->startOfDay())) {
            throw new InvalidArgumentException('Usa entre1 y31 dias completos anteriores a hoy; no fechas futuras.');
        }
        $daily = (int) $data['daily_orders'];
        if ($daily < 1 || $daily > 500 || ! preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/', $data['batch']) || strlen($data['seed']) < 1 || strlen($data['seed']) > 64) {
            throw new InvalidArgumentException('Intensidad, semilla o identificador de lote no validos.');
        }
        $seed = unpack('N', substr(hash('sha256', $data['seed'], true), 0, 4))[1];
        $random = new Randomizer(new Mt19937($seed));
        $weights = [];
        for ($index = 0; $index < $days; $index++) {
            $weights[] = ($from->addDays($index)->isWeekend() ? 140 : 100) + $random->getInt(-15, 15);
        }
        $allocation = $this->allocate($daily * $days, $weights);
        $calendar = [];
        foreach ($allocation as $index => $count) {
            $channels = $this->allocate($count, [65, 25, 10]);
            $calendar[] = ['date' => $from->addDays($index)->toDateString(), 'orders' => $count,
                'channels' => array_combine(['dine_in', 'delivery', 'takeaway'], $channels),
                'service_windows' => ['11:30-14:30', '17:30-22:30']];
        }
        $configuration = ['schema_version' => 1, 'algorithm' => 'restaurant-plan-v1', 'tenant_id' => (int) $data['tenant'], 'branch_id' => (int) $data['branch'], 'timezone' => $timezone,
            'from' => $from->toDateString(), 'to' => $to->toDateString(), 'seed' => $data['seed'], 'batch' => $data['batch'], 'daily_orders' => $daily];
        $hash = hash('sha256', json_encode([$configuration, $calendar], JSON_THROW_ON_ERROR));
        foreach ($calendar as &$day) {
            $day['namespace'] = Uuid::uuid5(Uuid::NAMESPACE_URL, 'nexora-simulation:'.$hash.':'.$day['date'])->toString();
        }
        unset($day);

        return ['configuration' => $configuration, 'plan_hash' => $hash, 'days' => $calendar,
            'planned_orders' => $daily * $days, 'generated_orders' => 0, 'financial_total' => null,
            'financial_target_forced' => false, 'dry_run' => true];
    }

    private function date(string $value, string $timezone): CarbonImmutable
    {
        if (! preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)) {
            throw new InvalidArgumentException('Fechas requeridas en formato YYYY-MM-DD.');
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        if (! $date || $date->toDateString() !== $value) {
            throw new InvalidArgumentException('Fecha calendario no valida.');
        }

        return $date;
    }

    private function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $counts = [];
        $remainders = [];
        foreach ($weights as $index => $weight) {
            $counts[$index] = intdiv($total * $weight, $sum);
            $remainders[$index] = ($total * $weight) % $sum;
        }
        arsort($remainders, SORT_NUMERIC);
        $remaining = $total - array_sum($counts);
        foreach (array_keys($remainders) as $index) {
            if ($remaining-- <= 0) {
                break;
            }
            $counts[$index]++;
        }
        ksort($counts);

        return $counts;
    }
}
