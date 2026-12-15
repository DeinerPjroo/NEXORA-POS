<?php

namespace App\Console\Commands;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Development\HistoricalSimulation;
use App\Domains\Development\RestaurantSimulationPreflight;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class RestaurantSimulationPlan extends Command
{
    protected $signature = 'nexora:simulation-plan {--tenant=} {--branch=} {--from=} {--to=} {--seed=} {--batch=} {--daily-orders=90} {--dry-run} {--json} {--historical-development} {--actor=}';

    protected $description = 'Plan reproducible y preflight SOLO lectura; no genera operaciones ni modifica contratos';

    public function handle(RestaurantSimulationPreflight $preflight): int
    {
        try {
            $data = Validator::make($this->options(), ['tenant' => ['required', 'integer', 'in:1'], 'branch' => ['required', 'integer', 'min:1'],
                'from' => ['required', 'string'], 'to' => ['required', 'string'], 'seed' => ['required', 'string', 'max:64'],
                'batch' => ['required', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/'], 'daily-orders' => ['required', 'integer', 'between:1,500']])->validate();
            $data['daily_orders'] = (int) $data['daily-orders'];
            $report = $preflight->inspect($data);
            if ($this->option('historical-development')) {
                $actorId = Validator::make(['actor' => $this->option('actor')], ['actor' => ['required', 'integer', 'min:1']])->validate()['actor'];
                $actor = User::where('tenant_id', 1)->findOrFail($actorId);
                $historical = CarbonImmutable::parse($data['from'].' 10:00:00', $report['plan']['configuration']['timezone']);
                $authorization = app(HistoricalSimulation::class)->run($actor, $report['plan'], $historical, function () {
                    $license = CloudLicense::forCompany(1);

                    return ['coverage_state' => $license['coverage_state'], 'evaluated_at' => $license['evaluated_at'], 'revision' => $license['revision'],
                        'modules' => array_column($license['terms']['modules'], 'code'), 'limits' => $license['terms']['limits'], 'simulation' => HistoricalSimulation::metadata()];
                });
                $report['preflight']['blockers'] = array_values(array_filter($report['preflight']['blockers'], fn ($b) => $b['code'] !== 'historical_commercial_coverage'));
                $report['preflight']['historical_check'] = 'current_contract_authorized_development_context_only';
                $report['preflight']['development_authorization'] = $authorization;
                $report['pending'] = array_values(array_diff($report['pending'], ['historical_coverage_resolution_if_blocked']));
            }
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
