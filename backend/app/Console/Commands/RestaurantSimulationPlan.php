<?php

namespace App\Console\Commands;

use App\Domains\Development\RestaurantSimulationPreflight;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RestaurantSimulationPlan extends Command
{
    protected $signature = 'nexora:simulation-plan {--tenant=} {--branch=} {--from=} {--to=} {--seed=} {--batch=} {--daily-orders=90} {--dry-run} {--json}';

    protected $description = 'Plan reproducible y preflight SOLO lectura; no genera operaciones ni modifica contratos';

    public function handle(RestaurantSimulationPreflight $preflight): int
    {
        try {
            $data = Validator::make($this->options(), ['tenant' => ['required', 'integer', 'in:1'], 'branch' => ['required', 'integer', 'min:1'],
                'from' => ['required', 'string'], 'to' => ['required', 'string'], 'seed' => ['required', 'string', 'max:64'],
                'batch' => ['required', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/'], 'daily-orders' => ['required', 'integer', 'between:1,500']])->validate();
            $data['daily_orders'] = (int) $data['daily-orders'];
            $report = $preflight->inspect($data);
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            return $report['preflight']['blockers'] ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable $error) {
            $message = $error instanceof \LogicException || $error instanceof \InvalidArgumentException || $error instanceof ValidationException
                ? $error->getMessage() : 'No se pudo completar la lectura segura; no se generaron operaciones.';
            if ($this->option('json')) {
                $this->line(json_encode(['error' => $message, 'business_records_written' => 0], JSON_THROW_ON_ERROR));
            } else {
                $this->error($message);
            }

            return self::FAILURE;
        }
    }
}
