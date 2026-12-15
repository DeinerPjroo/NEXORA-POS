<?php

namespace App\Domains\Development;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CompanyAccess;
use App\Domains\Identity\Audit;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;
use Ramsey\Uuid\Uuid;

/** Append-only receipts in the existing audit ledger, committed with domain writes. */
final class SimulationJournal
{
    public function step(string $name, array $payload, callable $operation): Model
    {
        $scope = HistoricalSimulation::metadata() ?? throw new LogicException('Falta contexto de simulacion.');
        if (! preg_match('/\A[a-zA-Z0-9._:-]{1,120}\z/', $name)) {
            throw new LogicException('Paso invalido.');
        }
        $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'nexora-simulation:'.$scope['batch'].':'.$name)->toString();
        $hash = hash('sha256', json_encode($this->canonical($payload), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($scope, $key, $hash, $name, $payload, $operation) {
            Tenant::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::findOrFail($scope['actor_id']);
            if (! $actor->is_active || $actor->mfa_version !== $scope['auth_version'] || ! $actor->role()->where('is_owner', true)->exists() || ! $actor->canAccessBranch($scope['branch_id'])) {
                throw new LogicException('Acceso de simulacion revocado.');
            }
            CompanyAccess::assertWritable(1);
            $license = CloudLicense::forCompany(1);
            if (! in_array($license['coverage_state'], ['active', 'trial'], true) || ! $license['terms'] || $license['revision'] !== $scope['contract_revision']) {
                throw new LogicException('Contrato actual no disponible.');
            }
            $batch = AuditLog::where('action', 'simulation.batch')->where('metadata->simulation->batch', $scope['batch'])->first();
            if ($batch && (! hash_equals($batch->metadata['simulation']['plan_hash'], $scope['plan_hash']) || $batch->metadata['simulation']['actor_id'] !== $scope['actor_id'])) {
                throw new LogicException('El lote ya pertenece a otro plan o actor.');
            }
            if (! $batch) {
                Audit::record('simulation.batch', 'SIMULADO: lote historico vinculado a un plan inmutable.', $actor);
            }
            $receipt = AuditLog::where('action', 'simulation.step')->where('simulation_step_key', $key)->first();
            if ($receipt) {
                $metadata = $receipt->metadata;
                if (! hash_equals($metadata['payload_hash'], $hash) || ! hash_equals($metadata['simulation']['plan_hash'], $scope['plan_hash']) || $metadata['simulation']['actor_id'] !== $scope['actor_id'] || $metadata['simulation']['historical_at'] !== $scope['historical_at']) {
                    throw new LogicException('El paso ya existe con otro contenido, plan, fecha o actor.');
                }
                $model = $metadata['resource_type'];
                if (! is_string($model) || ! str_starts_with($model, 'App\\Models\\') || ! is_subclass_of($model, Model::class)) {
                    throw new LogicException('Recibo de simulacion invalido.');
                }

                return $model::findOrFail($metadata['resource_id']);
            }
            $model = $operation($key, $payload);
            if (! $model instanceof Model || ! $model->exists || (int) $model->tenant_id !== 1) {
                throw new LogicException('El paso no devolvio un recurso propio persistido.');
            }
            Audit::record('simulation.step', 'SIMULADO: recibo atomico de operacion historica.', User::findOrFail($scope['actor_id']), [
                'step' => $name, 'step_key' => $key, 'payload_hash' => $hash, 'resource_type' => $model::class, 'resource_id' => $model->getKey(),
            ]);

            return $model;
        });
    }

    private function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }
        foreach ($value as &$entry) {
            if (is_array($entry)) {
                $entry = $this->canonical($entry);
            }
        }

        return $value;
    }
}
