<?php

// CLI only, executed with the private instance environment. Never an HTTP route.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = $argv[1];
$profile = json_decode(file_get_contents($root.'/profile.private.json'), true, 512, JSON_THROW_ON_ERROR);
$pdo = new PDO('mysql:host=127.0.0.1;port='.$profile['sql']['port'].';dbname='.$profile['sql']['database'].';charset=utf8mb4', getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
$actual = $pdo->query('SELECT @@port port,@@datadir datadir,@@version version,@@innodb_force_recovery recovery,DATABASE() db')->fetch(PDO::FETCH_ASSOC);
$path = fn ($v) => strtolower(rtrim(str_replace('\\', '/', $v), '/'));
if ((int) $actual['port'] !== $profile['sql']['port'] || $actual['db'] !== $profile['sql']['database'] || $path($actual['datadir']) !== $path($profile['sql']['datadir']) || $actual['version'] !== $profile['sql']['version'] || (int) $actual['recovery'] !== 0) {
    throw new LogicException('SQL identity mismatch');
}
$scoped = false;
foreach ($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant) {
    if (! preg_match('/^GRANT (.+?) ON (.+?) TO /', $grant, $parts)) {
        throw new LogicException('Unrecognized SQL grant');
    }
    if ($parts[1] === 'USAGE' && $parts[2] === '*.*') {
        continue;
    }
    $privileges = explode(', ', $parts[1]);
    sort($privileges);
    if ($parts[2] !== '`'.$profile['sql']['database'].'`.*' || $privileges !== ['DELETE', 'INSERT', 'SELECT', 'UPDATE'] || str_contains($grant, 'WITH GRANT OPTION')) {
        throw new LogicException('Service account must have only schema-scoped DML');
    }
    $scoped = true;
}
if (! $scoped) {
    throw new LogicException('Missing scoped service account');
}
$check = $pdo->prepare('SELECT COUNT(*) FROM branches WHERE id=? AND tenant_id=? AND is_active=1');
$check->execute([$profile['branch'], $profile['tenant']]);
if ((int) $check->fetchColumn() !== 1) {
    throw new LogicException('Branch identity mismatch');
}
echo json_encode(['ok' => true, 'port' => (int) $actual['port']]);
