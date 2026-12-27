<?php

use Illuminate\Foundation\Application;

// No kernel, authentication, database connection or business guard is invoked.
// This reproduces only Laravel's Windows cache path normalization.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = realpath(__DIR__.'/..');
require $root.'/backend/vendor/autoload.php';
$dir = $root.'/.runtime/b4-final-20261226/cache-path-probe';
if (! is_dir($dir)) {
    mkdir($dir, 0700, true);
}
$app = new Application($root.'/backend');
$checks = [
    'APP_CONFIG_CACHE' => 'getCachedConfigPath',
    'APP_SERVICES_CACHE' => 'getCachedServicesPath',
    'APP_PACKAGES_CACHE' => 'getCachedPackagesPath',
];
$result = [];
foreach ($checks as $env => $method) {
    putenv($env.'='.$dir.'/probe.php');
    $_ENV[$env] = $_SERVER[$env] = $dir.'/probe.php';
    $broken = $app->$method();
    if (! preg_match('~[\\\\/]backend[\\\\/][A-Za-z]:[\\\\/]~', $broken)) {
        throw new RuntimeException('Windows drive-prefix defect did not reproduce');
    }
    $result['before_failure_reproduced'] = true;
    $relative = '../.runtime/b4-final-20261226/cache-path-probe/probe.php';
    putenv($env.'='.$relative);
    $_ENV[$env] = $_SERVER[$env] = $relative;
    $fixed = $app->$method();
    if (realpath(dirname($fixed)) !== realpath($dir)) {
        throw new RuntimeException('Cache escaped private storage');
    }
    $result[$env] = true;
}
echo json_encode(['passed' => true, 'database_access' => false, 'checks' => $result], JSON_THROW_ON_ERROR);
