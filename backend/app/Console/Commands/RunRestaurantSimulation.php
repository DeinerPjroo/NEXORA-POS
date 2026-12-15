<?php

namespace App\Console\Commands;

use App\Domains\Development\RestaurantSimulationEngine;
use App\Domains\Development\RestaurantSimulationPreflight;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class RunRestaurantSimulation extends Command
{
    protected $signature = 'nexora:simulation-run {--tenant=1} {--branch=1} {--from=} {--to=} {--seed=} {--batch=} {--daily-orders=90} {--actor=1} {--execute} {--confirm-batch=} {--pilot-days=31} {--verified-backup=}';

    protected $description = 'Simulacion historica por servicios existentes, protegida y reanudable';

    public function handle(RestaurantSimulationPreflight $preflight, RestaurantSimulationEngine $engine): int
    {
        try {
            $data = Validator::make($this->options(), ['tenant' => 'required|integer|in:1', 'branch' => 'required|integer|min:1', 'from' => 'required|string', 'to' => 'required|string', 'seed' => 'required|string|max:64', 'batch' => ['required', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/'], 'daily-orders' => 'required|integer|between:1,500', 'actor' => 'required|integer|min:1', 'pilot-days' => 'required|integer|between:1,31'])->validate();
            $data['daily_orders'] = (int) $data['daily-orders'];
            $report = $preflight->inspect($data);
            $plan = $report['plan'];
            if (! $this->option('execute')) {
                $this->line(json_encode($report, JSON_THROW_ON_ERROR));

                return 0;
            }
            if ($this->option('confirm-batch') !== $data['batch']) {
                throw new \LogicException('Confirma el identificador exacto del lote.');
            }
            if (app()->environment('local')) {
                $path = realpath((string) $this->option('verified-backup'));
                $root = realpath(base_path('../.runtime/backups'));
                if (! $path || ! str_starts_with(str_replace('\\', '/', $path), str_replace('\\', '/', $root).'/')) {
                    throw new \LogicException('Falta manifiesto de respaldo verificado.');
                }
                $backup = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
                if (($backup['plan_hash'] ?? null) !== $plan['plan_hash'] || ! ($backup['restore_counts_equal'] ?? false) || ! ($backup['pilot']['ok'] ?? false) || $backup['pilot']['database_port'] !== 3320 || time() - $backup['verified_at_unix'] > 86400 || ! is_file($backup['sql']) || ! hash_equals($backup['sha256'], hash_file('sha256', $backup['sql']))) {
                    throw new \LogicException('Respaldo/piloto no verificables para este plan.');
                }
                if ((int) $data['pilot-days'] < count($plan['days'])) {
                    throw new \LogicException('Generacion principal requiere el periodo completo.');
                }
            }
            $owner = User::where('tenant_id', 1)->findOrFail($data['actor']);
            if (app()->environment('testing') && getenv('NEXORA_SIMULATION_EVIDENCE_ROOT')) {
                config(['filesystems.disks.payment_evidence.root' => getenv('NEXORA_SIMULATION_EVIDENCE_ROOT')]);
            }
            $result = $engine->execute($owner, $plan, (int) $data['pilot-days'], fn ($date, $count) => $this->line(json_encode(['day' => $date, 'processed' => $count], JSON_THROW_ON_ERROR)));
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return 0;
        } catch (\Throwable $e) {
            $this->error(get_class($e).': '.$e->getMessage());

            return 1;
        }
    }
}
