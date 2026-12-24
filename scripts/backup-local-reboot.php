<?php

use Symfony\Component\Process\Process;

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/NexoraEvaluationDatabaseIdentity.php';
require __DIR__.'/lib/NexoraStorageBudget.php';
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$marker = json_decode(file_get_contents(NexoraEvaluationDatabaseIdentity::ROOT.'/local-identity-reboot-pilot.private.json'), true, 512, JSON_THROW_ON_ERROR);
$profile = json_decode(file_get_contents($marker['installation'].'/profile.private.json'), true, 512, JSON_THROW_ON_ERROR);
$lease = json_decode(file_get_contents($marker['lease']), true, 512, JSON_THROW_ON_ERROR);
$db = $profile['sql']['database'];
if (! ($lease['physical_reboot'] ?? false) || ($lease['account_revoked'] ?? false) || ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $db) || $lease['database'] !== $db || strtotime($lease['expires_at']) <= time()) {
    throw new LogicException('Live Windows reboot fixture required');
}
$admin = json_decode(file_get_contents(NexoraEvaluationDatabaseIdentity::ROOT.'/admin.private.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('mysql:host=127.0.0.1;port=3322;dbname='.$db, $admin['username'], $admin['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
NexoraEvaluationDatabaseIdentity::verify(['host' => '127.0.0.1', 'port' => 3322], $pdo->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC));
$sql = $marker['installation'].'/reboot-before.sql';
if (is_file($sql)) {
    throw new LogicException('Preserve existing backup');
}
NexoraStorageBudget::require($marker['installation'], 'reboot-fixture-backup', 128 * 1024 ** 2);
$config = $marker['installation'].'/reboot-client-'.bin2hex(random_bytes(6)).'.private.cnf';
$quote = fn ($v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $v).'"';
file_put_contents($config, "[client]\nuser=".$quote($admin['username'])."\npassword=".$quote($admin['password'])."\n");
try {
    $process = new Process([NexoraEvaluationDatabaseIdentity::BIN.'/mariadb-dump.exe', '--defaults-extra-file='.$config, '--protocol=tcp', '--host=127.0.0.1', '--port=3322', '--single-transaction', '--routines', '--triggers', '--hex-blob', '--default-character-set=utf8mb4', '--result-file='.$sql, $db]);
    $process->setTimeout(120)->mustRun();
    if (! is_file($sql) || filesize($sql) === 0) {
        throw new RuntimeException('Fixture backup empty');
    }
    $proof = ['file' => $sql, 'bytes' => filesize($sql), 'sha256' => hash_file('sha256', $sql), 'database' => $db, 'restoration_tested_this_increment' => false];
    file_put_contents($marker['installation'].'/reboot-backup-proof.json', json_encode($proof, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo json_encode($proof, JSON_THROW_ON_ERROR).PHP_EOL;
} finally {
    // Remove only this newly created temporary credential file, never SQL/backups.
    if (is_file($config)) {
        unlink($config);
    }
}
