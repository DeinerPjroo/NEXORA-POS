<?php

// A distinct, CLI-only authorization; never an integrated attempt or financial scope.
final class B4LoginSupervision
{
    public static function context(): array
    {
        $root = dirname(__DIR__, 2);
        $id = (string) getenv('NEXORA_B4_SUPERVISION_ID');
        if (PHP_SAPI !== 'cli' || getenv('NEXORA_B4_DIAGNOSTIC') !== 'cloud-login' || getenv('NEXORA_B4_ATTEMPT') !== 'cloud-login' || getenv('NEXORA_B4_INTEGRATED') || getenv('NEXORA_OFFLINE_FINANCIAL_TEST') || ! preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/', $id)) {
            throw new RuntimeException('Invalid login diagnostic identity');
        }
        $norm = static fn ($p) => strtolower(str_replace('\\', '/', $p));
        $file = $root.'/.runtime/b4-final-20261226/supervision/cloud-login-'.$id.'.json';
        if ($norm((string) getenv('NEXORA_B4_SUPERVISION_FILE')) !== $norm($file)) {
            throw new RuntimeException('Invalid login diagnostic path');
        }
        for ($p = $file; $norm($p) !== $norm($root); $p = dirname($p)) {
            if (is_link($p)) {
                throw new RuntimeException('Redirected login diagnostic path');
            }
        }
        if (! is_file($file) || $norm((string) realpath($file)) !== $norm($file) || ! hash_equals((string) getenv('NEXORA_B4_SUPERVISION_SHA256'), hash_file('sha256', $file))) {
            throw new RuntimeException('Changed login diagnostic manifest');
        }
        $c = json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        $stop = dirname($file).'/cloud-login-'.$id.'.stop.json';
        $legacy = ($c['version'] ?? null) === 1 && ($c['maximum_bytes'] ?? 0) === 67108864 && ($c['historical_floor'] ?? 0) === 1792176128;
        $current = ($c['version'] ?? null) === 2 && ($c['authorization'] ?? '') === 'cloud-login-96-6ccbcb0' && ($c['maximum_bytes'] ?? 0) === 100663296 && ($c['historical_floor'] ?? 0) === 1845706752 && ($c['cumulative_maximum'] ?? 0) === 2684354560;
        $third = ($c['version'] ?? null) === 3 && ($c['authorization'] ?? '') === 'cloud-login-third-ff02c04' && ($c['maximum_bytes'] ?? 0) === 100663296 && ($c['historical_floor'] ?? 0) === 1890545664 && ($c['cumulative_maximum'] ?? 0) === 2684354560;
        if ((! $legacy && ! $current && ! $third) || ($c['id'] ?? '') !== $id || ($c['attempt'] ?? '') !== 'cloud-login' || ($c['purpose'] ?? '') !== 'cloud-auth-only' || $norm($c['stop_file'] ?? '') !== $norm($stop) || $norm($c['directory'] ?? '') !== $norm($root.'/.runtime/b4-login-'.$id)) {
            throw new RuntimeException('Mismatched login diagnostic manifest');
        }
        $c['stop_file'] = $stop;

        return $c;
    }

    public static function assertRunning(string $role): array
    {
        $c = self::context();
        if (! in_array($role, ['cloud-http-php', 'sql-evaluator', 'sql-before-fixture', 'login-diagnostic'], true) || file_exists($c['stop_file'])) {
            throw new RuntimeException('Login diagnostic role or state rejected');
        }
        $free = (int) disk_free_space(dirname(__DIR__, 2));
        if ($free < 8589934592 || max(0, $c['anchor_free'] - $free) > $c['maximum_bytes']) {
            throw new RuntimeException('Login diagnostic storage rejected');
        }
        file_put_contents($c['directory'].'/supervision.jsonl', json_encode(['role' => $role, 'id' => $c['id'], 'pid' => getmypid(), 'language' => 'php'], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        return $c;
    }
}
