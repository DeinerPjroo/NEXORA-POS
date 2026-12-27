<?php

use App\Domains\Cloud\OfflineOperationAccess;
use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\OfflineRuntimeLicense;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Gate;
use Illuminate\Auth\RequestGuard;
use Illuminate\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolver;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Unit boundary doubles only; not a substitute for the real runtime/SQL trial.
return function (Application $app): array {
    $app->instance('env', 'testing');
    $app->instance('config', new Repository([
        'database' => ['connections' => ['mysql' => ['host' => '127.0.0.1', 'port' => '3322']]],
        'local_server' => ['identity_experiment' => true, 'network' => true, 'tenant' => 1, 'branch' => 1,
            'installation' => '40000000-0000-4000-8000-000000000001', 'boot_uuid' => '40000000-0000-4000-8000-000000000002'],
    ]));
    $oldIdentity = getenv('NEXORA_IDENTITY_LOCAL_SANDBOX');
    $oldRoot = getenv('NEXORA_LOCAL_COMMERCIAL_ROOT');
    putenv('NEXORA_IDENTITY_LOCAL_SANDBOX=6-B3');
    putenv('NEXORA_LOCAL_COMMERCIAL_ROOT=unit-boundary-no-runtime');
    require_once __DIR__.'/NexoraEvaluationDatabaseIdentity.php';
    $database = new class
    {
        public int $devices = 0;

        public function getDatabaseName()
        {
            return 'nexora_test_0000000000000001';
        }

        public function selectOne($query)
        {
            return (object) ['port' => 3322, 'datadir' => NexoraEvaluationDatabaseIdentity::DATA, 'version' => '11.4.14-MariaDB', 'recovery' => 0];
        }

        public function table($table)
        {
            return new class($this, $table)
            {
                public function __construct(private object $db, private string $table) {}

                public function __call($name, $args)
                {
                    return $this;
                }

                public function count()
                {
                    return $this->table === 'local_network_links' ? $this->db->devices : 0;
                }

                public function sum($column)
                {
                    return 0;
                }

                public function exists()
                {
                    return false;
                }
            };
        }
    };
    DB::swap($database);
    $connection = new class(fn () => throw new RuntimeException('PDO must never be opened.'), 'unit') extends Connection
    {
        public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
        {
            return str_contains(strtolower($query), 'aggregate') ? [['aggregate' => 0]] : [];
        }
    };
    $resolver = new ConnectionResolver(['unit' => $connection]);
    $resolver->setDefaultConnection('unit');
    Model::setConnectionResolver($resolver);
    $guard = new RequestGuard(fn () => null, new Request);
    Auth::swap(new class($guard)
    {
        public function __construct(private object $guard) {}

        public function guard()
        {
            return $this->guard;
        }

        public function user()
        {
            return $this->guard->user();
        }
    });
    $gate = new Gate($app, fn () => $guard->user());
    $gate->define('branches.manage', fn ($user) => $user->role->permissions->contains('key', 'branches.manage'));
    Illuminate\Support\Facades\Gate::swap($gate);
    $license = new class
    {
        public string $status = 'active';

        public function forEmployee($user)
        {
            if (Auth::user() !== $user) {
                throw new RuntimeException('Wrong scoped identity.');
            }

            return ['status' => $this->status, 'claims' => ['installation_uuid' => config('local_server.installation'), 'budgets' => ['device' => 1]]];
        }
    };
    $app->instance(OfflineRuntimeLicense::class, $license);
    $owner = new User;
    $owner->forceFill(['id' => 1, 'tenant_id' => 1, 'is_active' => true, 'all_branches' => true]);
    $role = new Role;
    $role->forceFill(['is_owner' => true]);
    $permission = new Permission;
    $permission->forceFill(['key' => 'branches.manage']);
    $role->setRelation('permissions', new Collection([$permission]));
    $owner->setRelation('role', $role);
    $method = new ReflectionMethod(LocalNetwork::class, 'withConsoleOwner');
    $network = new LocalNetwork;
    $checks = [];
    $run = fn ($user, $operation) => $method->invoke($network, $user, $operation);
    $deny = function ($name, $operation, $status = null) use (&$checks) {
        $previous = Auth::user();
        try {
            $operation();
        } catch (Throwable $e) {
            if (is_string($status) && ! is_a($e, $status)) {
                throw $e;
            }
            if (is_int($status) && (! $e instanceof HttpExceptionInterface || $e->getStatusCode() !== $status)) {
                throw $e;
            }
            if (Auth::user() !== $previous) {
                throw new RuntimeException('Context changed after rejection: '.$name);
            }
            $checks[$name] = true;

            return;
        }
        throw new RuntimeException('Expected rejection: '.$name);
    };
    try {
        $deny('old_null_auth_snapshot_rejected', fn () => OfflineOperationalContext::snapshot(1), 403);
        $run($owner, function () use ($owner, &$checks) {
            OfflineOperationAccess::deviceCapacity($owner);
            if (OfflineOperationalContext::financialAuthority()) {
                throw new RuntimeException('Financial scope leaked.');
            }
            $checks['authorized_owner_capacity_and_no_financial_authority'] = true;
        });
        if ($guard->user() !== null) {
            throw new RuntimeException('Null context not restored.');
        }
        $checks['restored_after_success'] = true;
        $deny('ordinary_financial_write_rejected', fn () => $run($owner, fn () => OfflineOperationAccess::security($owner, true)), 403);
        $deny('absent_identity', fn () => $run(null, fn () => throw new RuntimeException('Must not run')), TypeError::class);
        $other = clone $owner;
        $other->tenant_id = 2;
        $deny('other_tenant', fn () => $run($other, fn () => null), 404);
        $other = clone $owner;
        $other->all_branches = false;
        $deny('wrong_branch', fn () => $run($other, fn () => null), 404);
        $other = clone $owner;
        $otherRole = clone $role;
        $otherRole->setRelation('permissions', new Collection);
        $other->setRelation('role', $otherRole);
        $deny('missing_permission', fn () => $run($other, fn () => null), AuthorizationException::class);
        $otherRole = clone $role;
        $otherRole->is_owner = false;
        $other->setRelation('role', $otherRole);
        $deny('non_owner', fn () => $run($other, fn () => null), 403);
        $database->devices = 1;
        $deny('capacity_exhausted', fn () => $run($owner, fn () => OfflineOperationAccess::deviceCapacity($owner)), 409);
        $database->devices = 0;
        $license->status = 'revoked';
        $deny('revoked_license_projection', fn () => $run($owner, fn () => OfflineOperationAccess::deviceCapacity($owner)), 423);
        $license->status = 'active';
        config(['local_server.installation' => 'invalid']);
        $deny('invalid_installation', fn () => $run($owner, fn () => null), 403);
        config(['local_server.installation' => '40000000-0000-4000-8000-000000000001']);
        $previous = clone $owner;
        $previous->id = 99;
        $guard->setUser($previous);
        $sentinel = new RuntimeException('Operation sentinel');
        try {
            $run($owner, fn () => throw $sentinel);
        } catch (Throwable $e) {
            if ($e !== $sentinel) {
                throw $e;
            }
        }
        if ($guard->user() !== $previous) {
            throw new RuntimeException('Previous identity not restored.');
        }
        $checks['restored_previous_after_exception'] = true;
        $guard->forgetUser();
        $deny('identity_not_reusable', fn () => OfflineOperationalContext::snapshot(1), 403);
        $deny('unlisted_console_operation', fn () => $network->console($owner, 'collect', []), 403);

        return ['passed' => true, 'checks' => $checks, 'database_connections' => 0, 'unit_doubles' => ['SQL query boundary', 'commercial license projection'], 'real_runtime_integration' => 'pending'];
    } finally {
        Model::unsetConnectionResolver();
        $guard->forgetUser();
        putenv($oldIdentity === false ? 'NEXORA_IDENTITY_LOCAL_SANDBOX' : 'NEXORA_IDENTITY_LOCAL_SANDBOX='.$oldIdentity);
        putenv($oldRoot === false ? 'NEXORA_LOCAL_COMMERCIAL_ROOT' : 'NEXORA_LOCAL_COMMERCIAL_ROOT='.$oldRoot);
    }
};
