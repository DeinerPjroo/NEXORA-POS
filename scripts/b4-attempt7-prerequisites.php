<?php

// Unit boundaries only. No kernel bootstrap, PDO or runtime creation.
require __DIR__.'/../backend/vendor/autoload.php';

use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Identity\LocalNetwork;
use App\Domains\Identity\LocalProvisioning;
use App\Domains\Tenancy\TenantContext;
use Illuminate\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\ConnectionResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\B4FilterEvidence;

$app = new Application(realpath(__DIR__.'/../backend'));
Facade::setFacadeApplication($app);
$app->instance('config', new Repository(['app' => ['key' => 'SIMULADO-private-unit-key'], 'local_server' => ['tenant' => 1, 'branch' => 1, 'installation' => '40000000-0000-4000-8000-000000000001']]));
$app->singleton(TenantContext::class);
Gate::swap(new class
{
    public function forUser($u)
    {
        return $this;
    }

    public function allows($p)
    {
        return $p === 'branches.manage';
    }
});
$connection = new class(fn () => throw new RuntimeException('PDO forbidden.'), 'unit') extends Connection
{
    public int $version = 1;

    public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
    {
        if (! str_contains($query, 'users')) {
            throw new RuntimeException('Unexpected unit query.');
        }

        return [['id' => 1, 'tenant_id' => 1, 'is_active' => 1, 'all_branches' => 1, 'mfa_version' => $this->version, 'password' => 'HASH-SIMULADO']];
    }
};
$resolver = new ConnectionResolver(['unit' => $connection]);
$resolver->setDefaultConnection('unit');
Model::setConnectionResolver($resolver);
$network = new LocalNetwork;
$device = (object) ['tenant_id' => 1, 'branch_id' => 1, 'installation_uuid' => config('local_server.installation'), 'state' => 'claimed', 'device_expires_at' => date('Y-m-d H:i:s', time() + 600), 'created_by' => 1, 'issuer_mfa_version' => 1, 'issuer_password_stamp' => hash_hmac('sha256', 'HASH-SIMULADO', config('app.key'))];
$method = new ReflectionMethod(LocalProvisioning::class, 'operationalDevice');
$provision = new LocalProvisioning;
$checks = [];
$assert = function ($ok, $label) use (&$checks) {
    if (! $ok) {
        throw new RuntimeException($label);
    }$checks[$label] = true;
};
$reject = function ($d, $status, $label) use ($method, $provision, $assert) {
    $caught = false;
    try {
        $method->invoke($provision, $d, $status);
    } catch (HttpExceptionInterface $e) {
        $caught = $e->getStatusCode() === $status;
    } $assert($caught, $label);
};
try {
    $assert($network->currentDevice($device), 'valid_device');
    $method->invoke($provision, $device, 403);
    $assert(true, 'valid_provisioning_guard');
    $connection->version = 2;
    $assert(! $network->currentDevice($device), 'issuer_mfa_change_invalidates_device');
    $reject($device, 403, 'prepare_rejects_mfa_invalid_device');
    $reject($device, 409, 'confirm_rejects_mfa_invalid_device');
    $connection->version = 1;
    $revoked = clone $device;
    $revoked->state = 'revoked';
    $assert(! $network->currentDevice($revoked), 'revoked_device_with_matching_issuer');
    $reject($revoked, 403, 'revoked_provisioning_rejected');
    $expired = clone $device;
    $expired->device_expires_at = date('Y-m-d H:i:s', time() - 60);
    $assert(! $network->currentDevice($expired), 'expired_device_with_matching_issuer');
    $reject($expired, 409, 'expired_confirm_rejected');
    $reject(null, 403, 'absent_device_rejected');
    $assert(! OfflineOperationalContext::financialAuthority(), 'ordinary_financial_authority_absent');
} finally {
    Model::unsetConnectionResolver();
}
$root = realpath(__DIR__.'/..');
$source = file_get_contents($root.'/backend/app/Domains/Identity/LocalProvisioning.php');
$assert(substr_count($source, '$this->operationalDevice($device,') === 2, 'prepare_and_confirm_use_existing_guard');
$baseline = new Process(['git', 'show', '65c13a9:backend/app/Domains/Identity/LocalNetwork.php'], $root);
$baseline->mustRun();
$assert(str_replace("\r\n", "\n", $baseline->getOutput()) === str_replace("\r\n", "\n", file_get_contents($root.'/backend/app/Domains/Identity/LocalNetwork.php')), 'network_issuer_source_unchanged');
$browser = file_get_contents($root.'/local-server/lab-local-browser.mjs');
foreach (['assert.notEqual(input.owner_id, userId)', 'stale_grant_rejected_with_main_device_issuer_valid', 'separate_mfa_invalid_device_login_rejected', 'invalid_device_', 'completed_replay_no_reissue'] as $term) {
    $assert(str_contains($browser, $term), 'harness_'.str_replace(' ', '_', $term));
}
$derived = json_decode(file_get_contents($root.'/.runtime/b4-final-20261226/derived-filter-evidence-attempt6.json'), true, 32, JSON_THROW_ON_ERROR);
B4FilterEvidence::verify($root, $derived);
$assert(true, 'prior_filter_evidence_valid');
$result = ['passed' => true, 'attempt' => 7, 'checks' => $checks, 'sql_executed' => false, 'unit_doubles' => ['issuer SQL boundary', 'permission predicate'], 'integration_still_required' => ['new grant', 'stale grant on valid device', 'MFA challenge', 'invalid device HTTP']];
file_put_contents($root.'/.runtime/b4-final-20261226/attempt7-prerequisites.json',json_encode($result,JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
