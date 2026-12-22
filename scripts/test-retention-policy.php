<?php

require __DIR__.'/lib/NexoraRetentionEvidence.php';
$now = strtotime('2026-12-18T12:00:00Z');
$m = ['phase' => 'ready', 'account_revoked' => true, 'exit_code' => 0];
$checks = 0;
$check = function ($expected, $m, $failed = false) use (&$checks, $now) {
    if (NexoraRetentionEvidence::eligible($m, $failed, $now) !== $expected) {
        throw new RuntimeException('Retention policy failure');
    }$checks++;
};
$check(true, $m);
$check(false, [...$m, 'account_revoked' => false]);
$check(false, [...$m, 'identity_sandbox' => true]);
$check(false, [...$m, 'phase' => 'migrating']);
$check(false, [...$m, 'retention' => ['protected' => true]]);
$check(false, [...$m, 'exit_code' => 1]);
$f = [...$m, 'exit_code' => 1, 'retention' => ['closed_at' => '2026-12-10T12:00:00Z', 'failure_expires_at' => '2026-12-17T12:00:00Z']];
$check(true, $f, true);
$check(false, [...$f, 'retention' => [...$f['retention'], 'closed_at' => '2026-12-17T12:00:00Z']], true);
$check(false, [...$f, 'retention' => [...$f['retention'], 'investigation_active' => true]], true);
$check(false, [...$f, 'retention' => [...$f['retention'], 'failure_expires_at' => '2026-12-19T12:00:00Z']], true);
if (NexoraRetentionEvidence::rowBytes(['n' => 1]) !== NexoraRetentionEvidence::rowBytes(['n' => '1'])) {
    throw new RuntimeException('Driver type normalization failed');
}
if (NexoraRetentionEvidence::rowBytes(['n' => null]) === NexoraRetentionEvidence::rowBytes(['n' => ''])) {
    throw new RuntimeException('Null collision');
}
if (NexoraRetentionEvidence::rowBytes(['n' => "\x00\xff"]) === NexoraRetentionEvidence::rowBytes(['n' => ''])) {
    throw new RuntimeException('Binary collision');
}
$checks += 3;
echo "Retention policy: $checks checks passed; no database connections\n";
