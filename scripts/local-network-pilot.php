<?php

// Controlled synthetic LAN pilot, never a recovered/operational database.
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraEvaluationDatabaseIdentity.php';
require __DIR__.'/lib/NexoraStorageBudget.php';
if (PHP_SAPI !== 'cli') {
    throw new LogicException('CLI only');
}
$root = NexoraEvaluationDatabaseIdentity::ROOT;
$identityFinal = in_array('--identity-final', $argv, true);
$identityReboot = $identityFinal || in_array('--identity-reboot', $argv, true);
$marker = $root.($identityFinal ? '/local-identity-final-pilot.private.json' : ($identityReboot ? '/local-identity-reboot-pilot.private.json' : '/local-network-pilot.private.json'));
$node = 'C:/Program Files/nodejs/node.exe';
$repo = dirname(__DIR__);
$run = function (array $args, int $timeout = 240) use ($repo) {
    $p = new Process($args, $repo);
    $p->setTimeout($timeout)->mustRun();

    return $p->getOutput();
};
$action = $argv[1] ?? '';
if ($action === '--close-if-expired') {
    if (! is_file($marker)) {
        echo "No pilot; no provisioning performed\n";
        exit;
    }
    $expiryMarker = json_decode(file_get_contents($marker), true, 512, JSON_THROW_ON_ERROR);
    $expiry = strtotime($expiryMarker['expires_at'] ?? '');
    if (! $expiry) {
        throw new LogicException('Invalid pilot expiry; preserve evidence');
    }
    if (! empty($expiryMarker['closed_at']) || $expiry > time()) {
        echo "Pilot retained without renewal; not expired or already closed\n";
        exit;
    }
    $action = '--close';
}
if ($action === '--status') {
    if (! is_file($marker)) {
        throw new LogicException('No prepared pilot');
    }
    $m = json_decode(file_get_contents($marker), true, 512, JSON_THROW_ON_ERROR);
    echo json_encode(array_intersect_key($m, array_flip(['installation', 'url', 'fingerprint', 'expires_at', 'credentials_file', 'closed_at', 'identity_experiment', 'owner_id'])), JSON_PRETTY_PRINT).PHP_EOL;
    exit;
}
if ($action !== '--prepare' && $action !== '--close') {
    throw new LogicException('Use --prepare exact-interface-name | --status | --close');
}
$credentials = json_decode(file_get_contents($root.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$admin = new PDO('mysql:host=127.0.0.1;port=3322;dbname=mysql;charset=utf8mb4', $credentials['username'], $credentials['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $admin->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC), true);
if ($action === '--close') {
    $m = json_decode(file_get_contents($marker), true, 512, JSON_THROW_ON_ERROR);
    if (! empty($m['closed_at'])) {
        echo "Pilot already closed\n";
        exit;
    }
    if (is_file($m['installation'].'/supervisor.lock')) {
        $run([$node, 'local-server/control.mjs', 'stop', $m['installation']], 15);
        $until = time() + 55;
        $lock = $m['installation'].'/supervisor.lock';
        while (time() < $until) {
            clearstatcache(true, $lock);
            if (! is_file($lock)) {
                break;
            }
            usleep(500000);
        }
        clearstatcache(true, $lock);
        if (is_file($lock)) {
            throw new RuntimeException('Drain incomplete; do not revoke account or kill unrelated processes');
        }
    }
    if (! preg_match('/\Anx_eval_[a-f0-9]{16}\z/', $m['sql_user'])) {
        throw new LogicException('Invalid pilot account');
    }
    $admin->exec('DROP USER IF EXISTS '.$admin->quote($m['sql_user'])."@'127.0.0.1'");
    $lease = json_decode(file_get_contents($m['lease']), true);
    $lease['account_revoked'] = true;
    file_put_contents($m['lease'], json_encode($lease));
    $m['closed_at'] = gmdate(DATE_ATOM);
    file_put_contents($marker, json_encode($m, JSON_PRETTY_PRINT));
    echo "Pilot stopped; own SQL account revoked. Database and evidence retained.\n";
    exit;
}
if (is_file($marker)) {
    throw new LogicException('Existing pilot marker preserved; use --status or --close, do not overwrite');
}
$nic = $argv[2] ?? '';
$nics = json_decode($run([$node, 'local-server/network.mjs', '--interfaces']), true);
if (! $nic || ! array_filter($nics, fn ($n) => $n['name'] === $nic && ($identityReboot || ! $n['internal']))) {
    throw new LogicException('Choose one available private non-loopback interface');
}
NexoraStorageBudget::require($root, 'local-network-physical-pilot', 1024 ** 3);
$db = 'nexora_test_'.bin2hex(random_bytes(8));
$user = 'nx_eval_'.bin2hex(random_bytes(8));
$pass = bin2hex(random_bytes(24));
$token = bin2hex(random_bytes(32));
$lease = $root.'/runs/'.$db.'.private.json';
$expires = gmdate(DATE_ATOM, time() + 86400);
$manifest = ['database' => $db, 'token' => $token, 'phase' => 'migrating', 'filter' => 'LocalServerNetworkTest', 'local_network' => true, 'physical_pilot' => true, 'retention' => ['protected' => true, 'investigation_active' => true], 'created_at' => gmdate(DATE_ATOM), 'expires_at' => $expires];
if ($identityReboot) {
    $manifest['filter'] = 'LocalIdentityRuntimeTest';
    $manifest['local_identity'] = true;
    $manifest['physical_reboot'] = true;
}
file_put_contents($lease, json_encode($manifest));
$account = $admin->quote($user)."@'127.0.0.1'";
$env = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3322', 'DB_DATABASE' => $db, 'DB_USERNAME' => $user, 'DB_PASSWORD' => $pass, 'DB_URL' => '', 'NEXORA_SQL_EVALUATION' => '6-A2', 'NEXORA_ISOLATED_DATABASE' => $db, 'NEXORA_EVAL_RUN_TOKEN' => $token, 'NEXORA_LAN_SANDBOX' => '6-B2', 'NEXORA_EVAL_STAGE' => 'migrate', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array', 'BROADCAST_CONNECTION' => 'null', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '12', 'TMP' => $root.'/tmp', 'TEMP' => $root.'/tmp'];
if ($identityReboot) {
    $env['NEXORA_IDENTITY_LOCAL_SANDBOX'] = '6-B3';
}
try {
    $admin->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $admin->exec('CREATE USER '.$account.' IDENTIFIED BY '.$admin->quote($pass));
    $admin->exec('GRANT ALL PRIVILEGES ON `'.$db.'`.* TO '.$account);
    $migration = new Process([PHP_BINARY, __DIR__.'/evaluate-sql.php', '--migrate-stage'], $repo.'/backend', $env);
    $migration->setTimeout(240)->run();
    file_put_contents($root.'/runs/'.$db.'.migration.log', $migration->getOutput().$migration->getErrorOutput());
    if (! $migration->isSuccessful()) {
        throw new RuntimeException('Pilot migrations failed; retained');
    }
    foreach ($env as $k => $v) {
        putenv($k.'='.$v);
        $_ENV[$k] = $v;
        $_SERVER[$k] = $v;
    }
    $app = require $repo.'/backend/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
    PermissionCatalog::seed();
    $loginPass = bin2hex(random_bytes(16));
    $owner = app(RegisterCompany::class)->execute(['company_name' => $identityReboot ? 'SIMULADO Windows reboot 6-B3' : 'SIMULADO LAN 6-B2', 'business_type' => 'restaurant', 'branch_name' => 'Piloto aislado', 'name' => 'Operador piloto', 'email' => 'lan-pilot@example.test', 'password' => $loginPass]);
    $branch = DB::table('branches')->where('tenant_id', $owner->tenant_id)->value('id');
    if (DB::table('sales')->count() !== 0 || DB::table('payments')->count() !== 0) {
        throw new RuntimeException('Pilot must be empty of financial operations');
    }
    $admin->exec('REVOKE ALL PRIVILEGES ON `'.$db.'`.* FROM '.$account);
    $admin->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON `'.$db.'`.* TO '.$account);
    $manifest['phase'] = 'ready';
    file_put_contents($lease, json_encode($manifest));
    $identity = (array) DB::selectOne('SELECT @@datadir datadir,@@version version,@@innodb_force_recovery recovery');
    $input = ['tenant' => $owner->tenant_id, 'branch' => $branch, 'mode' => 'isolated-test', 'http' => 5207, 'backend' => 8027, 'control' => 5297, 'network' => ['version' => 1, 'interfaces' => [$nic], 'port' => 5445, 'discovery' => true], 'sql' => ['host' => '127.0.0.1', 'port' => 3322, 'database' => $db, ...$identity], 'environment' => $env];
    if ($identityReboot) {
        $input = [...$input, 'identityExperiment' => true, 'http' => 5208, 'backend' => 8028, 'control' => 5298, 'network' => ['version' => 1, 'interfaces' => [$nic], 'port' => 5448, 'discovery' => false]];
    }
    $inputFile = $root.'/runs/'.$db.'.input.private.json';
    file_put_contents($inputFile, json_encode($input));
    $installed = json_decode($run([$node, 'local-server/install.mjs', $inputFile]), true);
    $installation = $installed['installation'];
    $profile = json_decode(file_get_contents($installation.'/profile.private.json'), true);
    $privateEnv = json_decode(file_get_contents($installation.'/environment.private.json'), true);
    $tls = json_decode(file_get_contents($installation.'/tls/state.private.json'), true);
    $loginFile = $installation.'/pilot-login.private.json';
    file_put_contents($loginFile, json_encode(['email' => $owner->email, 'password' => $loginPass]));
    $m = ['installation' => $installation, 'url' => $privateEnv['FRONTEND_URL'].'/local-network', 'fingerprint' => $privateEnv['NEXORA_LOCAL_CA_FINGERPRINT'], 'expires_at' => $expires, 'credentials_file' => $loginFile, 'sql_user' => $user, 'lease' => $lease];
    if ($identityReboot) {
        $m['identity_experiment'] = true;
        $m['owner_id'] = $owner->id;
    }
    file_put_contents($marker, json_encode($m, JSON_PRETTY_PRINT));
    $run(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-File', $repo.'/local-server/start.ps1', '-Installation', $profile['installation']], 90);
    echo json_encode(array_intersect_key($m, array_flip(['installation', 'url', 'fingerprint', 'expires_at', 'credentials_file'])), JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $e) {
    // Do not erase a failed fixture; account revocation is safe only before a supervisor exists.
    if (! isset($installation) || ! is_file($installation.'/supervisor.lock')) {
        $admin->exec('DROP USER IF EXISTS '.$account);
        $manifest['account_revoked'] = true;
    }
    $manifest['pilot_error'] = get_class($e);
    file_put_contents($lease, json_encode($manifest));
    throw $e;
}
