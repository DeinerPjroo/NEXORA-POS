<?php

use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\LocalProvisioning;
use App\Domains\Identity\OfflineRuntimeLicense;
use App\Domains\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

// Private owner-console helper. No HTTP route and no Cloud credential copying.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = $argv[1];
$action = $argv[2];
require $root.'/backend/vendor/autoload.php';
$app = require $root.'/backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
try {
    $identity = app(LocalIdentity::class);
    $identity->guard();
    $actor = User::where('tenant_id', config('local_server.tenant'))->findOrFail($input['actor_id']);
    $result = app(TenantContext::class)->run($actor->tenant_id, function () use ($actor, $input, $action, $identity) {
        abort_unless($actor->is_active && $actor->role->is_owner && $actor->canAccessBranch(config('local_server.branch')), 403);
        $network = app(LocalNetwork::class);
        $provision = app(LocalProvisioning::class);

        if (str_starts_with($action, 'commercial-')) {
            $service = app(OfflineRuntimeLicense::class);

            return match ($action) {
                'commercial-initialize' => $service->initialize($actor, $input['data']),
                'commercial-enroll' => $service->enroll($actor, $input['data']),
                'commercial-keys' => $service->updateKeys($actor, $input['data']),
                'commercial-receive' => $service->receive($actor, $input['data']),
                'commercial-receive-interrupted' => $service->receive($actor, $input['data'], static fn () => throw new RuntimeException('Laboratory interruption after durable receipt, before signing.')),
                'commercial-status' => $service->status($actor),
                'commercial-operational-status' => $service->operationalStatus($actor),
                'commercial-recovery-confirm' => $service->confirmRecovery($actor, $input['data']),
                default => throw new LogicException('Commercial command rejected'),
            };
        }

        if (str_starts_with($action, 'reboot-')) {
            return (require __DIR__.'/reboot-procedure.php')($actor, $input, $action);
        }

        return match ($action) {
            'connectivity' => (function () {
                abort_unless(Http::preventingStrayRequests(), 503);
                try {
                    Http::get('https://nexora-cloud-unavailable.invalid/blocked-test');
                    throw new LogicException('Expected outbound test block');
                } catch (StrayRequestException $e) {
                    return ['framework_outbound_blocked' => true, 'cloud_connection' => 'not_checked'];
                }
            })(),

            'status' => $provision->status($actor),
            'anchor' => (function () use ($actor, $identity) {
                $identity->anchor($actor);

                return ['anchored' => true];
            })(),
            'prepare' => $provision->prepare($actor, $input['data']),
            'confirm' => $provision->confirm($actor, $input['operation_uuid'], $input['payload_hash']),
            'revoke' => (function () use ($actor, $identity, $input) {
                $identity->revoke($actor, $input['grant_uuid']);

                return ['revoked' => true];
            })(),
            'invite' => $network->invite($actor, ['idempotency_key' => $input['operation_uuid']]),
            'approve' => $network->change($actor, ['id' => $input['device_uuid'], 'revision' => $input['revision'], 'action' => 'approve', 'idempotency_key' => $input['operation_uuid']])->only('public_id', 'state', 'revision'),
            default => throw new LogicException('Action rejected'),
        };
    });
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
    if (str_starts_with($action, 'commercial-')) {
        Log::warning('local.commercial.control_rejected', ['status' => $status, 'installation' => config('local_server.installation'), 'actor_id' => (int) ($input['actor_id'] ?? 0)]);
    }
    fwrite(STDERR, 'Local control rejected: '.get_class($e).' status '.$status.PHP_EOL);
    exit(1);
}
