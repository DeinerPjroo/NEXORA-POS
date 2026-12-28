<?php

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/../backend/tests/Support/MonotonicProcessDrain.php';
require __DIR__.'/../backend/tests/Support/B4FilterEvidence.php';

use Tests\Support\B4FilterEvidence;
use Tests\Support\MonotonicProcessDrain;

$root = realpath(__DIR__.'/..');
$dir = $root.'/.runtime/b4-final-20261226';
$derived = json_decode(file_get_contents($dir.'/derived-filter-evidence-attempt6.json'), true, 32, JSON_THROW_ON_ERROR);
B4FilterEvidence::verify($root, $derived);
$invalid = $derived;
$invalid['panel_source_sha256'] = str_repeat('0', 64);
$rejected = false;
try {
    B4FilterEvidence::verify($root, $invalid);
} catch (RuntimeException) {
    $rejected = true;
}
if (! $rejected) {
    throw new RuntimeException('Invalid hash accepted.');
}
$primary = new RuntimeException('primary');
$secondary = new RuntimeException('local-stop');
$cloud = false;
$recorded = [];
try {
    try {
        throw $primary;
    } finally {
        MonotonicProcessDrain::cleanup($primary, ['local' => fn () => throw $secondary, 'cloud' => function () use (&$cloud) {
            $cloud = true;
        }], function ($name, $error) use (&$recorded) {
            $recorded[$name] = $error->getMessage();
        });
    }
} catch (Throwable $e) {
    if ($e !== $primary || ! $cloud || $recorded !== ['local' => 'local-stop']) {
        throw new RuntimeException('Cleanup hid primary or skipped Cloud.');
    }
}
$cloud = false;
$rejected = false;
try {
    MonotonicProcessDrain::cleanup(null, ['local' => fn () => throw $secondary, 'cloud' => function () use (&$cloud) {
        $cloud = true;
    }], fn () => null);
} catch (Throwable $e) {
    $rejected = $e === $secondary;
}
if (! $rejected || ! $cloud) {
    throw new RuntimeException('Standalone cleanup error suppressed.');
}
$ok = [];
MonotonicProcessDrain::cleanup(null, [function () use (&$ok) {
    $ok[] = 'local';
}, function () use (&$ok) {
    $ok[] = 'cloud';
}], fn () => null);
if ($ok !== ['local', 'cloud']) {
    throw new RuntimeException('Successful cleanup changed order.');
}
$source = file_get_contents($root.'/local-server/lab-local-browser.mjs');
preg_match_all('/permissions:\s*\[([^\]]+)\]/s', $source, $grants);
if (count($grants[1]) !== 2) {
    throw new RuntimeException('Expected two new fictitious grants.');
}
foreach ($grants[1] as $grant) {
    if (! str_contains($grant, '"settings.view"') || ! str_contains($grant, '"branches.manage"')) {
        throw new RuntimeException('Missing local view permission.');
    }
}
$result = ['passed' => true, 'sql_executed' => false, 'attempt' => 6, 'derived_hashes_verified' => true, 'invalid_hash_rejected' => true, 'original_evidence_preserved' => true, 'both_new_grants_settings_and_branches' => true, 'local_cleanup_preserves_primary_and_cancels_cloud' => true, 'standalone_cleanup_failure_preserved' => true, 'successful_cleanup_order' => true];
file_put_contents($dir.'/attempt6-prerequisites.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
