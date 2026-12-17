<?php

namespace App\Domains\Development\IdentitySandbox;

use Illuminate\Support\Facades\DB;
use LogicException;
use Ramsey\Uuid\Uuid;

/** Sandbox metadata only. No model observers, API routes, auth or financial mutations. */
final class ResourceIdentities
{
    public static function uuid(): string
    {
        return Uuid::uuid4()->toString();
    }

    public static function validateUuid(string $value): void
    {
        if (! preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $value)) {
            throw new LogicException('UUID canonico RFC requerido.');
        }
    }

    private function actor(int $tenant, int $actor): void
    {
        if (! DB::table('users as u')->join('roles as r', fn ($q) => $q->on('u.role_id', '=', 'r.id')->on('u.tenant_id', '=', 'r.tenant_id'))->where('u.id', $actor)->where('u.tenant_id', $tenant)->where('u.is_active', true)->where('r.is_owner', true)->exists()) {
            throw new LogicException('Propietario activo del sandbox requerido.');
        }
    }

    public function installation(int $tenant, int $branch, int $actor, string $uuid, string $dataset, string $kind = 'local_writer'): object
    {
        SandboxGuard::check();
        self::validateUuid($uuid);
        self::validateUuid($dataset);
        if ($uuid === $dataset || ! in_array($kind, ['local_writer', 'cloud_writer', 'replica'], true)) {
            throw new LogicException('Identidad de instalacion inconsistente.');
        }

        return DB::transaction(function () use ($tenant, $branch, $actor, $uuid, $dataset, $kind) {
            DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
            $this->actor($tenant, $actor);
            if (! DB::table('branches')->where('tenant_id', $tenant)->where('id', $branch)->exists()) {
                throw new LogicException('Sucursal ajena.');
            }
            $existing = DB::table('identity_installations')->where('uuid', $uuid)->first();
            if ($existing) {
                if ((int) $existing->tenant_id !== $tenant || (int) $existing->branch_id !== $branch || $existing->dataset_uuid !== $dataset || $existing->kind !== $kind || $existing->state !== 'sandbox_only') {
                    throw new LogicException('Instalacion no puede reasignarse o clonarse silenciosamente.');
                }

                return $existing;
            }
            $id = DB::table('identity_installations')->insertGetId(['tenant_id' => $tenant, 'branch_id' => $branch, 'uuid' => $uuid, 'dataset_uuid' => $dataset, 'kind' => $kind, 'state' => 'sandbox_only', 'created_at' => now()]);
            // Separate assignment-event UUID and batch UUID: neither is an installation credential.
            $this->event($tenant, $id, $actor, self::uuid(), 'installation', '0', $uuid, 'installation_created');

            return DB::table('identity_installations')->where('id', $id)->first();
        }, 3);
    }

    private function context(int $tenant, int $installation, int $actor): object
    {
        DB::table('tenants')->where('id', $tenant)->lockForUpdate()->firstOrFail();
        $this->actor($tenant, $actor);
        $origin = DB::table('identity_installations')->where('tenant_id', $tenant)->where('id', $installation)->where('state', 'sandbox_only')->first();
        if (! $origin) {
            throw new LogicException('Instalacion fuera de empresa o no disponible.');
        }

        return $origin;
    }

    public function assign(int $tenant, int $installation, int $actor, string $kind, string $id, string $batch, ?string $knownUuid = null): string
    {
        SandboxGuard::check();
        self::validateUuid($batch);
        if (! preg_match('/\A[1-9][0-9]{0,19}\z/', $id) || bccomp($id, '18446744073709551615') > 0) {
            throw new LogicException('ID local invalido.');
        }
        if ($knownUuid !== null) {
            self::validateUuid($knownUuid);
        }

        return DB::transaction(function () use ($tenant, $installation, $actor, $kind, $id, $batch, $knownUuid) {
            $origin = $this->context($tenant, $installation, $actor);
            if (in_array($batch, [$origin->uuid, $origin->dataset_uuid], true)) {
                throw new LogicException('Lote e instalacion requieren identidades separadas.');
            }
            $source = ResourceCatalog::source($kind, $tenant, (int) $origin->branch_id, $id);
            $key = ['tenant_id' => $tenant, 'installation_id' => $installation, 'resource_type' => $kind, 'local_id' => $id];
            $alias = DB::table('identity_origins')->where($key)->first();
            if ($alias) {
                if (in_array($alias->resource_uuid, [$batch, $origin->uuid, $origin->dataset_uuid], true)) {
                    throw new LogicException('Responsabilidades de UUID incompatibles.');
                }
                if (($knownUuid !== null && $knownUuid !== $alias->resource_uuid) || ($source->existing_uuid !== null && $source->existing_uuid !== $alias->resource_uuid)) {
                    throw new LogicException('Origen ya asignado con otra identidad.');
                }

                return $alias->resource_uuid;
            }
            $uuid = $knownUuid ?? $source->existing_uuid ?? self::uuid();
            self::validateUuid($uuid);
            if (in_array($uuid, [$batch, $origin->uuid, $origin->dataset_uuid], true)) {
                throw new LogicException('No reutilizar identificadores entre responsabilidades.');
            }
            if ($source->existing_uuid !== null && $source->existing_uuid !== $uuid) {
                throw new LogicException('No sustituir UUID existente.');
            }
            $resource = DB::table('identity_resources')->where('uuid', $uuid)->first();
            if ($resource) {
                if ((int) $resource->tenant_id !== $tenant || $resource->resource_type !== $kind || ($resource->branch_id === null ? null : (int) $resource->branch_id) !== $source->branch_id || $resource->authority !== $source->authority) {
                    throw new LogicException('Identidad global con contexto incompatible.');
                }
            } else {
                if ($knownUuid !== null) {
                    throw new LogicException('Un UUID recibido debe existir en el registro; no importar hechos por este servicio.');
                }
                DB::table('identity_resources')->insert(['tenant_id' => $tenant, 'branch_id' => $source->branch_id, 'resource_type' => $kind, 'uuid' => $uuid, 'origin_installation_id' => $installation, 'authority' => $source->authority, 'observed_revision' => $source->row->revision ?? $source->row->version ?? null, 'reused_uuid' => $source->existing_uuid !== null, 'created_at' => now()]);
            }
            DB::table('identity_origins')->insert([...$key, 'resource_uuid' => $uuid, 'created_at' => now()]);
            $this->event($tenant, $installation, $actor, $batch, $kind, $id, $uuid, $resource ? 'origin_linked' : 'resource_assigned');

            return $uuid;
        }, 3);
    }

    public function resolve(int $tenant, int $installation, int $actor, string $kind, string $uuid): ?string
    {
        SandboxGuard::check();
        self::validateUuid($uuid);
        ResourceCatalog::definition($kind);

        return DB::transaction(function () use ($tenant, $installation, $actor, $kind, $uuid) {
            $origin = $this->context($tenant, $installation, $actor);
            $alias = DB::table('identity_origins')->where(['tenant_id' => $tenant, 'installation_id' => $installation, 'resource_type' => $kind, 'resource_uuid' => $uuid])->first();
            if (! $alias) {
                return null;
            }
            $source = ResourceCatalog::source($kind, $tenant, (int) $origin->branch_id, (string) $alias->local_id);
            if ($source->existing_uuid !== null && $source->existing_uuid !== $uuid) {
                throw new LogicException('UUID del recurso original inconsistente con el mapa.');
            }

            return (string) $alias->local_id;
        });
    }

    /** Bounded keyset scan; committed per-resource receipts are the durable checkpoint. */
    public function backfill(int $tenant, int $installation, int $actor, string $kind, string $batch, string $after = '0', int $limit = 100): array
    {
        SandboxGuard::check();
        self::validateUuid($batch);
        if ($limit < 1 || $limit > 1000 || ! preg_match('/\A(?:0|[1-9][0-9]{0,19})\z/', $after)) {
            throw new LogicException('Pagina de backfill invalida.');
        }
        $origin = DB::transaction(fn () => $this->context($tenant, $installation, $actor));
        [$table] = ResourceCatalog::definition($kind);
        $scope = ResourceCatalog::RESOURCES[$kind][2] ?? null;
        $query = DB::table($table.' as s')->where($kind === 'tenant' ? 's.id' : 's.tenant_id', $tenant)->where('s.id', '>', $after);
        if (is_string($scope)) {
            $query->where(fn ($q) => $q->where('s.'.$scope, $origin->branch_id)->orWhereNull('s.'.$scope));
        } elseif (is_array($scope)) {
            $query->join($scope[0].' as p', fn ($q) => $q->on('s.'.$scope[1], '=', 'p.id')->on('s.tenant_id', '=', 'p.tenant_id'))->where(fn ($q) => $q->where('p.branch_id', $origin->branch_id)->orWhereNull('p.branch_id'));
        }
        if ($kind === 'branch') {
            $query->where('s.id', $origin->branch_id);
        }
        $ids = $query->orderBy('s.id')->limit($limit)->pluck('s.id');
        $last = $after;
        foreach ($ids as $id) {
            $this->assign($tenant, $installation, $actor, $kind, (string) $id, $batch);
            $last = (string) $id;
        }

        return ['processed' => $ids->count(), 'after' => $last, 'batch_uuid' => $batch];
    }

    private function event(int $tenant, int $installation, int $actor, string $batch, string $kind, string $id, string $uuid, string $action): void
    {
        DB::table('identity_assignment_events')->insert(['tenant_id' => $tenant, 'installation_id' => $installation, 'actor_id' => $actor, 'event_uuid' => self::uuid(), 'batch_uuid' => $batch, 'resource_type' => $kind, 'local_id' => $id, 'resource_uuid' => $uuid, 'action' => $action, 'created_at' => now()]);
    }
}
