<?php

require __DIR__.'/../backend/app/Domains/Operations/BackupStorageBudget.php';
use App\Domains\Operations\BackupStorageBudget;

$g = 1024 ** 3;
$checks = 0;
$check = function ($expected, $free, $db, $media) use (&$checks) {
    if (BackupStorageBudget::assess($free, $db, $media)['allowed'] !== $expected) {
        throw new RuntimeException('Backup budget failed');
    }$checks++;
};
$check(true, 6 * $g, 512 * 1024 ** 2, 0);
$check(false, $g, 512 * 1024 ** 2, 0);
$check(false, 6 * $g, $g, $g);
$check(true, 512 * 1024 ** 2, 0, 0);
try {
    BackupStorageBudget::assess(-1, 0, 0);
    throw new RuntimeException('Negative accepted');
} catch (RuntimeException $e) {
    if ($e->getMessage() === 'Negative accepted') {
        throw $e;
    }$checks++;
}
echo "Backup storage budget:$checks checks passed; no backup or SQL created\n";
