<?php

use App\Domains\Identity\Audit;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\MultiFactor;
use App\Domains\Identity\Totp;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Console-only, registered synthetic OS-reboot fixture. No HTTP or main activation.
return function (User $owner, array $input, string $action): array {
    $identity = app(LocalIdentity::class);
    $identity->guard();
    // Runtime is APP_ENV=local by design, not the migration evaluator. Preserve
    // its independent guards and require the same live lease validated by Node.
    $manifest = json_decode(file_get_contents(NexoraEvaluationDatabaseIdentity::ROOT.'/runs/'.DB::getDatabaseName().'.private.json'), true, 512, JSON_THROW_ON_ERROR);
    abort_unless(PHP_SAPI === 'cli' && ($manifest['database'] ?? '') === DB::getDatabaseName() && ($manifest['phase'] ?? '') === 'ready' && ($manifest['physical_reboot'] ?? false) === true && ($manifest['local_identity'] ?? false) === true && ($manifest['local_network'] ?? false) === true && ! ($manifest['account_revoked'] ?? false) && strtotime($manifest['expires_at'] ?? '') > time() && hash_equals($manifest['token'] ?? '', (string) getenv('NEXORA_EVAL_RUN_TOKEN')) && $manifest['filter'] === 'LocalIdentityRuntimeTest' && $owner->tenant->name === 'SIMULADO Windows reboot 6-B3', 403);
    $file = base_path('../reboot-fixture.private.json');
    if ($action === 'reboot-fixture') {
        if (is_file($file)) {
            $existing = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
            abort_unless($existing['installation'] === config('local_server.installation') && $existing['owner']['id'] === $owner->id, 409);

            return ['fixture_file' => $file, 'already_prepared' => true];
        }
        $result = DB::transaction(function () use ($owner) {
            Tenant::whereKey($owner->tenant_id)->lockForUpdate()->firstOrFail();
            abort_unless(User::where('tenant_id', $owner->tenant_id)->count() === 1 && ! $owner->mfa_enabled_at && DB::table('local_identity_grants')->count() === 0 && DB::table('sales')->count() === 0 && DB::table('payments')->count() === 0, 409, 'New synthetic fixture required.');
            $login = json_decode(file_get_contents(base_path('../pilot-login.private.json')), true);
            abort_unless($login['email'] === $owner->email && Hash::check($login['password'], $owner->password), 409);
            $codes = array_map(fn () => strtoupper(bin2hex(random_bytes(16))), range(1, 8));
            $owner->forceFill(['mfa_secret' => app(Totp::class)->secret(), 'mfa_enabled_at' => now(), 'mfa_recovery_hashes' => array_map(fn ($c) => hash('sha256', $c), $codes), 'security_revision' => $owner->security_revision + 1, 'mfa_version' => $owner->mfa_version + 1])->save();
            $role = Role::create(['name' => 'SIMULADO reboot orders']);
            $role->permissions()->syncWithPivotValues($owner->role->permissions->where('key', 'orders.view')->pluck('id')->all(), ['tenant_id' => $owner->tenant_id]);
            $users = [];
            foreach (['authorized', 'revoked', 'expired'] as $kind) {
                $password = bin2hex(random_bytes(18));
                $pin = (string) random_int(100000, 999999);
                $u = new User(['name' => 'SIMULADO '.$kind, 'email' => 'reboot-'.$kind.'@example.test', 'password' => $password]);
                $u->forceFill(['tenant_id' => $owner->tenant_id, 'role_id' => $role->id, 'is_active' => true, 'all_branches' => false, 'pin_hash' => Hash::make($pin)])->save();
                $u->branches()->syncWithPivotValues([config('local_server.branch')], ['tenant_id' => $owner->tenant_id]);
                $users[$kind] = ['id' => $u->id, 'email' => $u->email, 'password' => $password, 'pin' => $pin];
            }
            Audit::record('local.reboot_fixture_prepared', 'Synthetic Windows restart validation prepared.', $owner);

            return ['installation' => config('local_server.installation'), 'owner' => ['id' => $owner->id, ...$login, 'recovery_codes' => $codes], 'users' => $users, 'new_pin' => (string) random_int(100000, 999999)];
        });
        if (file_put_contents($file, json_encode($result, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new RuntimeException('Preserve fixture; private credential checkpoint write failed');
        }

        return ['fixture_file' => $file, 'already_prepared' => false];
    }
    if ($action === 'reboot-snapshot') {
        $tables = [];
        foreach (['users', 'roles', 'role_permission', 'employee_branches', 'local_network_links', 'local_network_events', 'local_identity_grants', 'local_identity_sessions', 'local_identity_receipts', 'local_identity_enrollments', 'local_identity_events', 'sessions'] as $table) {
            $rows = DB::table($table)->get()->map(function ($row) {
                $row = (array) $row;
                unset($row['last_seen_at'], $row['last_activity']);
                ksort($row);

                return json_encode($row, JSON_THROW_ON_ERROR);
            })->all();
            sort($rows);
            $tables[$table] = ['count' => count($rows), 'sha256' => hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR))];
        }
        $f = json_decode(file_get_contents($file), true);
        $credentials = [];
        foreach ($f['users'] as $kind => $data) {
            $u = User::where('tenant_id', $owner->tenant_id)->findOrFail($data['id']);
            $credentials[$kind] = ['id' => $u->id, 'password_valid' => Hash::check($data['password'], $u->password), 'pin_valid' => Hash::check($kind === 'authorized' ? $f['new_pin'] : $data['pin'], $u->pin_hash), 'security_revision' => $u->security_revision, 'mfa_version' => $u->mfa_version];
        }

        return ['installation' => config('local_server.installation'), 'boot_uuid' => config('local_server.boot_uuid'), 'wall_utc' => gmdate(DATE_ATOM), 'tables' => $tables, 'credentials' => $credentials, 'clock' => (array) DB::table('local_identity_clocks')->where('installation_uuid', config('local_server.installation'))->first(), 'grants' => DB::table('local_identity_grants')->get(['user_id', 'public_id', 'revision', 'expires_at', 'revoked_at'])->map(fn ($g) => [...(array) $g, 'expires_epoch' => CarbonImmutable::parse($g->expires_at)->timestamp])->all(), 'sales' => DB::table('sales')->count(), 'payments' => DB::table('payments')->count()];
    }
    if ($action === 'reboot-clock') {
        try {
            $identity->clock();

            return ['allowed' => true, 'clock' => (array) DB::table('local_identity_clocks')->where('installation_uuid', config('local_server.installation'))->first()];
        } catch (HttpExceptionInterface $e) {
            abort_unless($e->getStatusCode() === 423, $e->getStatusCode());

            return ['allowed' => false, 'status' => 423, 'clock' => (array) DB::table('local_identity_clocks')->where('installation_uuid', config('local_server.installation'))->first()];
        }
    }
    if ($action === 'reboot-revalidate') {
        $initialReview = ($input['initial_time_review'] ?? false) === true;
        $runtimeBoot = json_decode(file_get_contents(base_path('../runtime-boot.private.json')), true, 512, JSON_THROW_ON_ERROR);
        abort_unless($runtimeBoot['boot'] === config('local_server.boot_uuid'), 403);
        if (! $initialReview) {
            $checkpointFile = base_path('../reboot-checkpoint.private.json');
            abort_unless(is_file($checkpointFile) && hash_equals(trim(file_get_contents(base_path('../reboot-checkpoint.sha256'))), hash_file('sha256', $checkpointFile)), 409);
            $checkpoint = json_decode(file_get_contents($checkpointFile), true, 512, JSON_THROW_ON_ERROR);
            $runtimeBoot = json_decode(file_get_contents(base_path('../runtime-boot.private.json')), true, 512, JSON_THROW_ON_ERROR);
            $timeReview = ($input['time_review'] ?? false) === true;
            abort_unless($checkpoint['installation'] === config('local_server.installation') && ($timeReview || ($input['previous_boot'] ?? '') === $checkpoint['boot']['boot']) && $runtimeBoot['boot'] === config('local_server.boot_uuid') && strtotime($runtimeBoot['osBoot']) >= strtotime($checkpoint['createdAt']) - 5, 403, 'A real OS boot after the checkpoint is required.');
            abort_unless(($input['time_checked'] ?? false) === true && Str::isUuid($input['operation_uuid'] ?? '') && Str::isUuid($input['previous_boot'] ?? '') && ($timeReview ? ($input['expected_runtime_boot'] ?? '') === config('local_server.boot_uuid') : $input['previous_boot'] !== config('local_server.boot_uuid')), 422, 'Explicit owner time confirmation and valid boot required.');
        } else {
            abort_unless(($input['time_checked'] ?? false) === true && Str::isUuid($input['operation_uuid'] ?? '') && ($input['expected_runtime_boot'] ?? '') === config('local_server.boot_uuid'), 422, 'Explicit initial owner time confirmation required.');
        }
        $hash = hash_hmac('sha256', json_encode($input, JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($owner, $input, $hash, $identity, $initialReview) {
            Tenant::whereKey($owner->tenant_id)->lockForUpdate()->firstOrFail();
            $u = User::where('tenant_id', $owner->tenant_id)->lockForUpdate()->findOrFail($owner->id);
            $old = DB::table('audit_logs')->where('tenant_id', $owner->tenant_id)->where('action', 'local.boot_revalidated')->where('metadata->operation_uuid', $input['operation_uuid'])->first();
            if ($old) {
                $metadata = json_decode($old->metadata, true);
                abort_unless($old->actor_id === $owner->id && hash_equals($metadata['request_hash'], $hash), 409);

                return $metadata['result'];
            }
            $clock = DB::table('local_identity_clocks')->where('installation_uuid', config('local_server.installation'))->lockForUpdate()->first();
            abort_unless(($initialReview ? $clock === null : ($clock && $clock->quarantined && $clock->boot_uuid === $input['previous_boot'] && now()->timestamp >= $clock->last_wall)) && Hash::check($input['current_password'] ?? '', $u->password), 403, 'Previous quarantine or new empty fixture, valid time and personal factors required.');
            app(MultiFactor::class)->verifyLocalFactor($u, 'recovery', $input['credential'] ?? '');
            $identity->anchor($u);
            $result = ['revalidated' => true, 'boot_uuid' => config('local_server.boot_uuid'), 'grant_deadlines_extended' => false];
            Audit::record('local.boot_revalidated', 'Explicit synthetic owner/MFA/time revalidation.', $u, ['operation_uuid' => $input['operation_uuid'], 'request_hash' => $hash, 'previous_boot' => $input['previous_boot'] ?? null, 'time_review' => $input['time_review'] ?? false, 'initial_time_review' => $initialReview, 'result' => $result]);

            return $result;
        });
    }
    abort(403);
};
