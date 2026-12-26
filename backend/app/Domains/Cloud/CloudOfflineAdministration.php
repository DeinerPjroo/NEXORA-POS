<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineCanonicalJson;
use App\Domains\Identity\OfflineLicenseClaims;
use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflineSignedControl;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

final class CloudOfflineAdministration
{
    public function __construct(private CloudOfflineSigningCustody $custody) {}

    private function actor(Request $r, string $permission): CloudUser
    {
        $a = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
        abort_unless($a->is_active && $a->auth_version === $r->session()->get('cloud.auth_version'), 401);
        abort_unless($a->canAccess($permission), 403);
        abort_unless($a->mfa_enabled_at && $r->session()->get('cloud.mfa_verified') === $a->auth_version, 403, 'MFA de plataforma verificado requerido.');

        return $a;
    }

    private function validate(string $action, array $data): array
    {
        $fields = match ($action) {
            'key.bootstrap', 'key.rotate', 'key.revoke' => ['revision', 'target_kid', 'current_password', 'method', 'credential'],
            'policy.configure' => ['revision', 'window_seconds', 'device_limit'],
            'installation.register' => ['installation_uuid', 'branch_id', 'branch_uuid', 'receipt_public'],
            'allocation.configure' => ['installation_uuid', 'revision', 'policy_revision', 'commercial_revision', 'budgets'],
            'manifest.issue' => ['installation_uuid', 'revision', 'commercial_revision'],
            'manifest.revoke' => ['installation_uuid', 'revision'],
            'revocation.receive' => ['installation_uuid', 'revision', 'receipt'],
            'allocation.release' => ['installation_uuid', 'revision', 'current_password', 'method', 'credential'],
            'enrollment.prepare' => ['installation_uuid', 'revision', 'current_password', 'method', 'credential'],
            'enrollment.confirm' => ['installation_uuid', 'revision', 'enrollment_uuid', 'proof'],
            default => abort(422, 'Acción comercial desconocida.'),
        };
        $this->fields($data, ['operation_id', 'reason', 'confirmed', ...$fields]);
        $rules = ['operation_id' => 'required|uuid', 'reason' => 'required|string|min:3|max:500', 'confirmed' => 'required|accepted'];
        foreach ($fields as $field) {
            $rules[$field] = match ($field) {
                'installation_uuid', 'branch_uuid', 'enrollment_uuid' => 'required|uuid',
                'revision' => 'required|integer|min:0|max:2000000000',
                'commercial_revision', 'policy_revision', 'branch_id' => 'required|integer|min:1',
                'window_seconds', 'device_limit' => 'required|integer|min:1|max:3000000',
                'target_kid' => 'present|nullable|string|max:64',
                'receipt_public' => 'required|string|max:64',
                'receipt', 'proof' => 'required|string|max:10000',
                'budgets' => 'required|array',
                'method' => 'required|in:totp,recovery',
                default => 'required|string|max:500',
            };
        }

        return Validator::make($data, $rules)->validate();
    }

    private function fields(array $data, array $keys): void
    {
        try {
            OfflineLicenseClaims::keys($data, $keys);
        } catch (\InvalidArgumentException $e) {
            abort(422, 'Campos comerciales no permitidos o incompletos.');
        }
    }

    public function execute(Request $r, string $action, ?int $tenant, #[\SensitiveParameter] array $data): array
    {
        OfflineCommercialSandbox::guard();
        $data = $this->validate($action, $data);
        $keyAction = str_starts_with($action, 'key.');
        abort_unless($keyAction ? $tenant === null : $tenant !== null, 422);
        $permission = $keyAction ? 'cloud.offline.keys.manage' : ($action === 'allocation.release' ? 'cloud.offline.release' : 'cloud.offline.manage');
        try {
            $hash = hash_hmac('sha256', OfflineCanonicalJson::encode(['tenant' => $tenant, 'action' => $action, 'data' => $data]), config('app.key'));
        } catch (\InvalidArgumentException $e) {
            abort(422, 'Formato comercial no permitido.');
        }

        return DB::transaction(function () use ($r, $action, $tenant, $data, $permission, $hash, $keyAction) {
            $actor = $this->actor($r, $permission);
            // Consistent order: actor -> vault -> tenant -> installation.
            $vault = DB::table('cloud_offline_vault')->where('id', 1)->lockForUpdate()->first();
            abort_unless($vault, 503);
            $prior = DB::table('cloud_offline_operations')->where('operation_uuid', $data['operation_id'])->first();
            if ($prior) {
                abort_unless($prior->cloud_user_id === $actor->id && $prior->tenant_id === $tenant && $prior->action === $action && hash_equals($prior->request_hash, $hash), 409, 'UUID utilizado con otros datos.');

                return json_decode($prior->result, true, 512, JSON_THROW_ON_ERROR);
            }
            if ($tenant !== null) {
                Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
            }
            if ($keyAction) {
                abort_unless((int) $data['revision'] === $vault->revision, 409);
                app(CloudMultiFactor::class)->verifySensitive($actor, $data);
                $result = $this->custody->change($action, $vault, $actor, $data['target_kid']);
            } elseif ($action === 'policy.configure') {
                $result = $this->policy($tenant, $data);
            } elseif ($action === 'installation.register') {
                $result = $this->register($tenant, $data);
            } else {
                $i = DB::table('cloud_offline_installations')->where('tenant_id', $tenant)->where('installation_uuid', $data['installation_uuid'])->lockForUpdate()->first();
                abort_unless($i, 404);
                abort_unless($i->revision === (int) $data['revision'], 409, 'La asignación cambió.');
                $result = match ($action) {
                    'allocation.configure' => $this->allocate($i, $data),
                    'manifest.issue', 'manifest.revoke' => $this->issue($i, $data, $action === 'manifest.revoke'),
                    'revocation.receive' => $this->acknowledge($i, $data),
                    'allocation.release' => $this->release($i, $data, $actor),
                    'enrollment.prepare' => app(CloudOfflineEnrollment::class)->prepare($i, $data, $actor, $this->custody),
                    'enrollment.confirm' => app(CloudOfflineEnrollment::class)->confirm($i, $data, $actor),
                };
            }
            DB::table('cloud_offline_operations')->insert(['operation_uuid' => $data['operation_id'], 'cloud_user_id' => $actor->id, 'tenant_id' => $tenant, 'action' => $action, 'request_hash' => $hash, 'result' => json_encode($result, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.offline.'.$action, 'context' => ['tenant_id' => $tenant, 'operation_id' => $data['operation_id'], 'reason' => $data['reason'], 'result' => $result], 'created_at' => now()]);

            return $result;
        });
    }

    private function policy(int $tenant, array $d): array
    {
        abort_unless(in_array((int) $d['window_seconds'], OfflineLicenseClaims::WINDOWS, true) && $d['device_limit'] <= 1000000, 422);
        $p = DB::table('cloud_offline_policies')->where('tenant_id', $tenant)->first();
        abort_unless(($p?->revision ?? 0) === (int) $d['revision'], 409);
        $held = $this->held($tenant);
        abort_unless($held['device'] <= $d['device_limit'], 409, 'Dispositivos reservados superan el cupo propuesto.');
        $revision = ($p?->revision ?? 0) + 1;
        DB::table('cloud_offline_policies')->updateOrInsert(['tenant_id' => $tenant], ['revision' => $revision, 'window_seconds' => (int) $d['window_seconds'], 'device_limit' => (int) $d['device_limit'], 'updated_at' => now()]);

        return ['tenant_id' => $tenant, 'revision' => $revision, 'window_seconds' => (int) $d['window_seconds'], 'device_limit' => (int) $d['device_limit']];
    }

    private function register(int $tenant, array $d): array
    {
        abort_unless(strtolower($d['installation_uuid']) === $d['installation_uuid'] && strtolower($d['branch_uuid']) === $d['branch_uuid'], 422);
        try {
            $public = OfflineManifestVerifier::decode64($d['receipt_public']);
        } catch (\InvalidArgumentException $e) {
            abort(422, 'Clave publica de acuses no valida.');
        }
        abort_unless(strlen($public) === 32, 422, 'Solo clave pública de acuses.');
        abort_unless(DB::table('branches')->where('tenant_id', $tenant)->where('id', $d['branch_id'])->where('is_active', true)->exists(), 404);
        abort_if(DB::table('cloud_offline_installations')->where('installation_uuid', $d['installation_uuid'])->exists(), 409);
        $branchMapping = DB::table('cloud_offline_installations')->where('tenant_id', $tenant)->where('branch_id', $d['branch_id'])->first();
        abort_if($branchMapping && $branchMapping->branch_uuid !== $d['branch_uuid'], 409, 'Identidad de sucursal distinta.');
        abort_if(DB::table('cloud_offline_installations')->where('branch_uuid', $d['branch_uuid'])->where(fn ($q) => $q->where('tenant_id', '!=', $tenant)->orWhere('branch_id', '!=', $d['branch_id']))->exists(), 409);
        $license = (string) Str::uuid();
        $zero = array_fill_keys(OfflineLicenseClaims::limitKinds(), 0);
        DB::table('cloud_offline_installations')->insert(['installation_uuid' => $d['installation_uuid'], 'license_uuid' => $license, 'tenant_id' => $tenant, 'branch_id' => $d['branch_id'], 'tenant_uuid' => Tenant::findOrFail($tenant)->public_id, 'branch_uuid' => $d['branch_uuid'], 'receipt_public' => $d['receipt_public'], 'budgets' => json_encode($zero), 'held_budgets' => json_encode($zero), 'created_at' => now()]);

        return ['installation_uuid' => $d['installation_uuid'], 'license_uuid' => $license, 'revision' => 1, 'state' => 'registered'];
    }

    private function held(int $tenant, ?string $except = null): array
    {
        $sum = array_fill_keys(OfflineLicenseClaims::limitKinds(), 0);
        foreach (DB::table('cloud_offline_installations')->where('tenant_id', $tenant)->when($except, fn ($q) => $q->where('installation_uuid', '!=', $except))->get(['held_budgets']) as $row) {
            foreach (json_decode($row->held_budgets, true) as $kind => $n) {
                $sum[$kind] += $n;
            }
        }

        return $sum;
    }

    private function assertBudgets(int $tenant, array $budgets, array $held, object $policy, array $license): void
    {
        $this->fields($budgets, OfflineLicenseClaims::limitKinds());
        abort_unless($license['mode'] === 'subscription' && $license['company_status'] === 'active' && $license['commercial_access_state'] === 'enabled' && in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) && $license['terms'], 409);
        foreach ($budgets as $kind => $n) {
            abort_unless(is_int($n) && $n >= 0 && $n <= 1000000, 422, 'Presupuestos finitos explícitos requeridos.');
            $limit = $kind === 'device' ? ['configured' => true, 'unlimited' => false, 'limit' => $policy->device_limit] : ($license['terms']['limits'][$kind] ?? ['configured' => false]);
            abort_unless(($limit['configured'] ?? false) || ($n + $held[$kind] === 0), 409, 'Cupo contractual no configurado.');
            if (($limit['configured'] ?? false) && ! $limit['unlimited']) {
                abort_unless($n + $held[$kind] <= $limit['limit'], 409, 'La suma de asignaciones supera el cupo global.');
            }
        }
    }

    private function allocate(object $i, array $d): array
    {
        abort_unless(in_array($i->state, ['registered', 'allocated', 'active'], true) && ! $i->security_hold, 409);
        $p = DB::table('cloud_offline_policies')->where('tenant_id', $i->tenant_id)->first();
        abort_unless($p && $p->revision === (int) $d['policy_revision'], 409);
        $license = CloudLicense::forCompany($i->tenant_id);
        abort_unless($license['revision'] === (int) $d['commercial_revision'], 409);
        $this->fields($d['budgets'], OfflineLicenseClaims::limitKinds());
        $old = json_decode($i->held_budgets, true);
        $held = [];
        foreach ($old as $kind => $n) {
            abort_unless(is_int($d['budgets'][$kind]) && $d['budgets'][$kind] >= 0 && $d['budgets'][$kind] <= 1000000, 422);
            $held[$kind] = $i->manifest_revision > 0 ? max($n, $d['budgets'][$kind]) : $d['budgets'][$kind];
        }
        abort_unless($d['budgets']['branch'] === 1, 422, 'Una instalación debe reservar su sucursal.');
        $this->assertBudgets($i->tenant_id, $held, $this->held($i->tenant_id, $i->installation_uuid), $p, $license);
        DB::table('cloud_offline_installations')->where('installation_uuid', $i->installation_uuid)->update(['revision' => $i->revision + 1, 'state' => $i->state === 'registered' ? 'allocated' : $i->state, 'budgets' => json_encode($d['budgets']), 'held_budgets' => json_encode($held)]);

        return ['installation_uuid' => $i->installation_uuid, 'revision' => $i->revision + 1, 'state' => $i->state === 'registered' ? 'allocated' : $i->state, 'budgets' => $d['budgets'], 'held_budgets' => $held];
    }

    private function issue(object $i, array $d, bool $revoke): array
    {
        abort_unless($revoke ? in_array($i->state, ['active', 'allocated'], true) && $i->manifest_revision > 0 : in_array($i->state, ['allocated', 'active'], true) && ! $i->security_hold, 409);
        $revision = $i->manifest_revision + 1;
        if ($revoke) {
            $prior = DB::table('cloud_offline_issuances')->where('installation_uuid', $i->installation_uuid)->orderByDesc('revision')->first();
            $parts = explode('.', $prior->compact);
            $c = OfflineCanonicalJson::decode(OfflineManifestVerifier::decode64($parts[1]));
            $issued = now()->timestamp;
            $c = [...$c, 'revision' => $revision, 'status' => 'revoked', 'issued_at' => $issued, 'not_before' => $issued, 'expires_at' => $issued, 'offline_deadline' => $issued, 'modules' => [], 'payment_capabilities' => [], 'budgets' => array_fill_keys(OfflineLicenseClaims::limitKinds(), 0)];
        } else {
            $p = DB::table('cloud_offline_policies')->where('tenant_id', $i->tenant_id)->first();
            abort_unless($p, 409);
            $enrollment = DB::table('cloud_offline_enrollments')->where('installation_uuid', $i->installation_uuid)->orderByDesc('expires_at')->first();
            abort_if($enrollment && ! $enrollment->confirmed_at, 409, 'Enrollment proof not confirmed.');
            $license = CloudLicense::forCompany($i->tenant_id);
            abort_unless($license['revision'] === (int) $d['commercial_revision'], 409);
            $held = json_decode($i->held_budgets, true);
            $this->assertBudgets($i->tenant_id, $held, $this->held($i->tenant_id, $i->installation_uuid), $p, $license);
            $c = CloudOfflineSnapshot::fromLicense($license, ['license_uuid' => $i->license_uuid, 'tenant_uuid' => $i->tenant_uuid, 'branch_uuid' => $i->branch_uuid, 'installation_uuid' => $i->installation_uuid], $revision, now()->timestamp, ['deployment' => 'local_cloud', 'window_seconds' => $p->window_seconds, 'device_limit' => $p->device_limit, 'budgets' => json_decode($i->budgets, true)]);
        }
        $signed = $this->custody->sign($c);
        $digest = hash('sha256', $signed['compact']);
        DB::table('cloud_offline_issuances')->insert(['tenant_id' => $i->tenant_id, 'installation_uuid' => $i->installation_uuid, 'revision' => $revision, 'kid' => $signed['kid'], 'digest' => $digest, 'compact' => $signed['compact'], 'status' => $revoke ? 'revoked' : 'active', 'offline_deadline' => $c['offline_deadline'], 'created_at' => now()]);
        DB::table('cloud_offline_installations')->where('installation_uuid', $i->installation_uuid)->update(['manifest_revision' => $revision, 'revision' => $i->revision + 1, 'state' => $revoke ? 'revocation_issued' : 'active']);

        return ['installation_uuid' => $i->installation_uuid, 'revision' => $i->revision + 1, 'manifest_revision' => $revision, 'digest' => $digest, 'kid' => $signed['kid'], 'offline_deadline' => $c['offline_deadline'], 'state' => $revoke ? 'revocation_issued' : 'active'];
    }

    private function acknowledge(object $i, array $d): array
    {
        abort_unless($i->state === 'revocation_issued', 409);
        try {
            $ack = OfflineSignedControl::verify($d['receipt'], OfflineSignedControl::RECEIPT, [$i->installation_uuid => OfflineManifestVerifier::decode64($i->receipt_public)]);
            OfflineLicenseClaims::keys($ack, ($ack['schema_version'] ?? null) === 2 ? ['schema_version', 'installation_uuid', 'tenant_uuid', 'branch_uuid', 'license_uuid', 'manifest_revision', 'digest', 'operation_uuid', 'phase'] : ['schema_version', 'installation_uuid', 'license_uuid', 'manifest_revision', 'digest', 'phase']);
        } catch (\InvalidArgumentException|\JsonException $e) {
            abort(422, 'Acuse firmado no válido.');
        }
        $manifest = DB::table('cloud_offline_issuances')->where('installation_uuid', $i->installation_uuid)->where('revision', $i->manifest_revision)->first();
        $enrolled = DB::table('cloud_offline_enrollments')->where('installation_uuid', $i->installation_uuid)->whereNotNull('confirmed_at')->exists();
        abort_unless(in_array($ack['schema_version'], [1, 2], true) && (! $enrolled || $ack['schema_version'] === 2) && $ack['installation_uuid'] === $i->installation_uuid && $ack['license_uuid'] === $i->license_uuid && $ack['manifest_revision'] === $i->manifest_revision && $ack['phase'] === 'revocation_received' && is_string($ack['digest']) && hash_equals($manifest->digest, $ack['digest']), 409);
        if ($ack['schema_version'] === 2) {
            abort_unless($ack['tenant_uuid'] === $i->tenant_uuid && $ack['branch_uuid'] === $i->branch_uuid && is_string($ack['operation_uuid']) && Str::isUuid($ack['operation_uuid']), 409);
            $delivery = DB::table('cloud_offline_operations')->where('tenant_id', $i->tenant_id)->where('action', 'manifest.revoke')->where('result->digest', $manifest->digest)->value('operation_uuid');
            abort_unless($delivery && hash_equals($delivery, $ack['operation_uuid']), 409, 'Receipt does not confirm the emitted delivery operation.');
        }
        DB::table('cloud_offline_installations')->where('installation_uuid', $i->installation_uuid)->update(['revision' => $i->revision + 1, 'state' => 'revocation_received', 'revocation_received_at' => now()]);

        return ['installation_uuid' => $i->installation_uuid, 'revision' => $i->revision + 1, 'state' => 'revocation_received', 'capacity_released' => false, 'verified_receipt' => $d['receipt'], 'receipt_sha256' => hash('sha256', $d['receipt'])];
    }

    private function release(object $i, array $d, CloudUser $actor): array
    {
        abort_unless($i->state === 'revocation_received' && ! $i->security_hold, 409, 'Falta acuse o se requiere recuperación/fencing posterior.');
        $last = DB::table('cloud_offline_issuances')->where('installation_uuid', $i->installation_uuid)->where('status', 'active')->max('offline_deadline');
        abort_unless($last !== null && now()->timestamp >= (int) $last, 409, 'Todavía existen autorizaciones offline anteriores vigentes.');
        app(CloudMultiFactor::class)->verifySensitive($actor, $d);
        DB::table('cloud_offline_installations')->where('installation_uuid', $i->installation_uuid)->update(['revision' => $i->revision + 1, 'state' => 'released', 'held_budgets' => json_encode(array_fill_keys(OfflineLicenseClaims::limitKinds(), 0))]);

        return ['installation_uuid' => $i->installation_uuid, 'revision' => $i->revision + 1, 'state' => 'released', 'capacity_released' => true, 'financial_authority' => 'none'];
    }

    public function inspect(Request $r, ?int $tenant = null, ?string $installation = null): array
    {
        OfflineCommercialSandbox::guard();
        $page = (int) Validator::make(['page' => $r->query('page', 1)], ['page' => 'required|integer|min:1|max:1000000'])->validate()['page'];

        return DB::transaction(function () use ($r, $tenant, $installation, $page) {
            $this->actor($r, 'cloud.offline.view');
            DB::table('cloud_offline_vault')->where('id', 1)->lockForUpdate()->first();
            if ($tenant === null) {
                return $this->custody->publicSet();
            }
            Tenant::whereKey($tenant)->firstOrFail();
            $q = DB::table('cloud_offline_installations')->where('tenant_id', $tenant);
            if ($installation !== null) {
                $i = (clone $q)->where('installation_uuid', $installation)->first();
                abort_unless($i, 404);

                $history = DB::table('cloud_offline_issuances')->where('tenant_id', $tenant)->where('installation_uuid', $installation);

                $receipts = DB::table('cloud_offline_operations')->where('tenant_id', $tenant)->where('action', 'revocation.receive')->where('result->installation_uuid', $installation)->orderByDesc('created_at')->limit(100)->get(['operation_uuid', 'result', 'created_at'])->map(fn ($v) => ['operation_uuid' => $v->operation_uuid, 'created_at' => $v->created_at, 'result' => json_decode($v->result, true, 512, JSON_THROW_ON_ERROR)])->all();

                return ['installation' => (array) $i, 'receipts' => $receipts, 'history_total' => (clone $history)->count(), 'history' => $history->orderByDesc('revision')->offset(($page - 1) * 100)->limit(100)->get(['revision', 'kid', 'digest', 'status', 'offline_deadline', 'created_at'])->map(fn ($v) => (array) $v)->all(), 'page' => $page, 'history_limit' => 100];
            }

            $license = CloudLicense::forCompany($tenant);

            return ['policy' => (array) DB::table('cloud_offline_policies')->where('tenant_id', $tenant)->first(), 'held_budgets' => $this->held($tenant), 'commercial_revision' => $license['revision'], 'windows' => OfflineLicenseClaims::WINDOWS, 'limit_kinds' => OfflineLicenseClaims::limitKinds(), 'limits' => $license['terms']['limits'] ?? [], 'branches' => DB::table('branches')->where('tenant_id', $tenant)->get(['id', 'name'])->all(), 'installations_total' => (clone $q)->count(), 'page' => $page, 'installations_limit' => 100, 'installations' => $q->orderBy('installation_uuid')->offset(($page - 1) * 100)->limit(100)->get()->map(function ($i) use ($tenant) {
                $last = DB::table('cloud_offline_issuances')->where('tenant_id', $tenant)->where('installation_uuid', $i->installation_uuid)->orderByDesc('revision')->first();
                $claims = $last ? json_decode(OfflineManifestVerifier::decode64(explode('.', $last->compact)[1]), true, 512, JSON_THROW_ON_ERROR) : null;

                return [...(array) $i, 'modality' => $claims['deployment'] ?? 'local_cloud', 'effective_state' => $i->state === 'active' && $claims && now()->timestamp >= $claims['expires_at'] ? 'expired' : ($i->state === 'active' && $last && now()->timestamp >= $last->offline_deadline ? 'offline_expired' : $i->state), 'last_issuance' => $last ? ['revision' => $last->revision, 'offline_deadline' => $last->offline_deadline, 'expires_at' => $claims['expires_at'], 'created_at' => $last->created_at] : null];
            })->all(), 'financial_authority' => 'none'];
        });
    }

    public function manifest(Request $r, int $tenant, string $installation, int $revision): array
    {
        return DB::transaction(function () use ($r, $tenant, $installation, $revision) {
            $this->inspect($r, $tenant, $installation);
            $m = DB::table('cloud_offline_issuances')->where('tenant_id', $tenant)->where('installation_uuid', $installation)->where('revision', $revision)->first();
            abort_unless($m, 404);

            $operation = DB::table('cloud_offline_operations')->where('tenant_id', $tenant)->whereIn('action', ['manifest.issue', 'manifest.revoke'])->where('result->digest', $m->digest)->value('operation_uuid');

            return ['revision' => $m->revision, 'digest' => $m->digest, 'compact' => $m->compact, 'operation_uuid' => $operation];
        });
    }
}
