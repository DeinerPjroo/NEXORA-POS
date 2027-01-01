<?php

final class B4Attempt10
{
    public static function context(): array
    {
        $root = dirname(__DIR__, 2);
        $id = (string) getenv('NEXORA_B4_SUPERVISION_ID');
        $norm = static fn ($p) => strtolower(str_replace('\\', '/', $p));
        if (PHP_SAPI !== 'cli' || getenv('NEXORA_B4_ATTEMPT') !== '10' || getenv('NEXORA_B4_INTEGRATED') !== '6-B4' || getenv('NEXORA_B4_DIAGNOSTIC') || ! preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/', $id)) {
            throw new RuntimeException('Invalid attempt10 identity');
        }
        $file = $root.'/.runtime/b4-final-20261226/supervision/attempt10-'.$id.'.json';
        if ($norm((string) getenv('NEXORA_B4_SUPERVISION_FILE')) !== $norm($file)) {
            throw new RuntimeException('Invalid attempt10 path');
        }
        for ($p = $file; $norm($p) !== $norm($root); $p = dirname($p)) {
            if (is_link($p)) {
                throw new RuntimeException('Redirected attempt10 path');
            }
        }
        if (! is_file($file) || $norm((string) realpath($file)) !== $norm($file) || ! hash_equals((string) getenv('NEXORA_B4_SUPERVISION_SHA256'), hash_file('sha256', $file))) {
            throw new RuntimeException('Changed attempt10 manifest');
        }
        $c = json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
        require_once __DIR__.'/B4InfrastructureTime.php';
        $temporal = B4InfrastructureTime::profile($c);
        $current = $temporal || ($c['authorization'] ?? '') === 'f74bee37-integral10' && ($c['approval'] ?? '') === 'f74bee37' && ($c['kind'] ?? '') === 'integrated' && ($c['historical_floor'] ?? 0) === 4504125440 && ($c['coordination_version'] ?? 0) === 11 && ($c['task_budget_lease'] ?? '') === 'integration-f74bee37' && preg_match('/\A[a-f0-9]{64}\z/', $c['task_budget_sha256'] ?? '');
        $fresh = $current || ($c['authorization'] ?? '') === '83547469-integral10' && ($c['approval'] ?? '') === '83547469' && ($c['kind'] ?? '') === 'integrated' && ($c['historical_floor'] ?? 0) === 3604447232 && ($c['coordination_version'] ?? 0) === 10 && ($c['task_budget_lease'] ?? '') === 'integration-83547469' && preg_match('/\A[a-f0-9]{64}\z/', $c['task_budget_sha256'] ?? '');
        $joint = $fresh || ($c['authorization'] ?? '') === '275db048-integral10' && ($c['approval'] ?? '') === '275db048' && ($c['kind'] ?? '') === 'integrated' && ($c['historical_floor'] ?? 0) === 3179102208 && ($c['coordination_version'] ?? 0) === 9 && ($c['task_budget_lease'] ?? '') === 'integration-final' && preg_match('/\A[a-f0-9]{64}\z/', $c['task_budget_sha256'] ?? '');
        $copy = ($c['authorization'] ?? '') === '2c8c6a75-integral10';
        $final = ($c['authorization'] ?? '') === 'bd11b12e-integral10';
        $continuous = (($copy && ($c['historical_floor'] ?? 0) === 2546208768) || ($final && ($c['historical_floor'] ?? 0) === 2372235264) || (($c['authorization'] ?? '') === '7b2e09e8-integral10' && ($c['historical_floor'] ?? 0) === 2347565056)) && ($c['coordination_version'] ?? 0) === ($copy ? 5 : 4) && ($c['continuity_required'] ?? false) === true && preg_match('/\A[a-f0-9]{64}\z/', $c['continuity_key_sha256'] ?? '');
        $continuous = $continuous || ($joint && ($c['continuity_required'] ?? false) === true && preg_match('/\A[a-f0-9]{64}\z/', $c['continuity_key_sha256'] ?? ''));
        $safePoint = ($continuous || (($c['authorization'] ?? '') === 'cb9db8bf-integral10' && ($c['historical_floor'] ?? 0) === 2199375872 && ($c['coordination_version'] ?? 0) === 3)) && ($c['storage_policy_version'] ?? 0) === 2 && ($c['owned_inventory_complete'] ?? false) === true;
        if (($c['version'] ?? null) !== 1 || ($c['id'] ?? '') !== $id || ($c['attempt'] ?? null) !== 10 || ! in_array($c['kind'] ?? '', ['integrated', 'directed'], true) || ! ($safePoint || (($c['authorization'] ?? '') === '713aba44-integral10' && ($c['historical_floor'] ?? 0) === 1935421440) || (($c['authorization'] ?? '') === '94845ae7-integral10' && ($c['historical_floor'] ?? 0) === 1979215872 && ($c['coordination_version'] ?? 0) === 1) || (($c['authorization'] ?? '') === '0878cfbd-integral10' && ($c['historical_floor'] ?? 0) === 2051854336 && ($c['coordination_version'] ?? 0) === 2) || (($c['authorization'] ?? '') === 'fa3ebd0b-integral10' && ($c['historical_floor'] ?? 0) === 2123702272 && ($c['coordination_version'] ?? 0) === 3)) || ($c['maximum_additional'] ?? 0) !== ($current ? 461373440 : ($fresh ? 419430400 : ($joint ? 262144000 : ($copy ? 335544320 : ($final ? 272629760 : 209715200))))) || ($c['cumulative_maximum'] ?? 0) !== ($temporal ? 5637144576 : ($current ? 5368709120 : ($fresh ? 4026531840 : ($joint ? 3758096384 : ($copy ? 3221225472 : 2684354560))))) || $norm($c['stop_file'] ?? '') !== $norm(dirname($file).'/attempt10-'.$id.'.stop.json') || $norm($c['run_root'] ?? '') !== $norm($root.'/.runtime/b4-attempt10-'.$id)) {
            throw new RuntimeException('Mismatched attempt10 manifest');
        }

        if (($c['storage_policy_version'] ?? 1) === 2 && ! $safePoint) {
            throw new RuntimeException('Owned policy2 real context blocked: Git coverage pending');
        }

        if ($safePoint && ! hash_equals((string) ($c['inventory_descriptor_sha256'] ?? ''), hash_file('sha256', $c['run_root'].'/inventory-descriptor.json'))) {
            throw new RuntimeException('Safe-point inventory descriptor changed');
        }
        $c['sha'] = hash_file('sha256', $file);

        return $c;
    }

    public static function assertRunning(string $role): array
    {
        $c = self::context();
        if (file_exists($c['stop_file'])) {
            throw new RuntimeException('Attempt10 stopped');
        }
        require_once __DIR__.'/B4ContinuityLease.php';
        B4ContinuityLease::assertRunning($c);
        file_put_contents($c['run_root'].'/supervision.jsonl', json_encode(['at' => gmdate('c'), 'id' => $c['id'], 'attempt' => 10, 'role' => $role, 'pid' => getmypid(), 'language' => 'php'], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        return $c;
    }

    public static function assertStorage(): void
    {
        $c = self::assertRunning('financial-storage');
        $p = $c['run_root'].'/storage-latest.json';
        $free = (int) disk_free_space(dirname(__DIR__, 2));
        if (($c['storage_policy_version'] ?? 1) === 2) {
            require_once __DIR__.'/B4OwnedStoragePolicy.php';
            B4OwnedStoragePolicy::readAndValidate($c,$free,static function()use($c){
                $current=self::context();
                if($current['id']!==$c['id']||$current['sha']!==$c['sha'])throw new B4StorageReadException('STORAGE_IDENTITY',['condition'=>'context_revision_changed']);
                B4ContinuityLease::assertRunning($current);
            },static function(string $phase,array $record)use($c){
                if(!in_array($phase,['accepted','retry','rejected'],true))return;
                $file=$c['run_root'].'/budget-read-diagnostics.jsonl';clearstatcache(true,$file);
                if(is_file($file)&&filesize($file)>262144)throw new RuntimeException('Budget read diagnostic bound');
                if(file_put_contents($file,json_encode(['phase'=>$phase,...$record],JSON_THROW_ON_ERROR)."\n",FILE_APPEND|LOCK_EX)===false)throw new RuntimeException('Budget read diagnostic unavailable');
            });

            return;
        }
        $b = json_decode(file_get_contents($p), true, 32, JSON_THROW_ON_ERROR);
        if (($b['id'] ?? '') !== $c['id'] || ! is_int($b['conservative_additional'] ?? null)) {
            throw new RuntimeException('Missing attempt10 storage checkpoint');
        }
        $additional = max($b['conservative_additional'], 0, $c['anchor_free'] - $free);
        if ($free < 8589934592 || $additional > $c['maximum_additional'] || $c['cumulative_maximum'] < $c['historical_floor'] + $additional) {
            throw new RuntimeException('Attempt10 storage limit');
        }
    }

    public static function registerResource(string $path): void
    {
        $c = self::assertRunning('resource-register');
        $root = dirname(__DIR__, 2);
        $p = str_replace('\\', '/', $path);
        if (! str_starts_with(strtolower($p), strtolower(str_replace('\\', '/', $root)).'/') || str_contains($p, '/../')) {
            throw new RuntimeException('Outside attempt10 workspace');
        }
        $rel = substr($p, strlen(str_replace('\\', '/', $root)) + 1);
        if (! preg_match('~\A\.runtime/(?:local-server/[a-f0-9-]{36}|b4-exchange-[a-f0-9]{16}|sql-eval6a2-11\.4\.14-3322/(?:data/nexora_test_[a-f0-9]{16}|runs/nexora_test_[a-f0-9]{16}\.[a-z.]+))\z~', $rel)) {
            throw new RuntimeException('Invalid attempt10 resource');
        }
        $dir = $c['run_root'].'/resources';
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }$f = $dir.'/'.hash('sha256', $p).'.json';
        if (! file_exists($f)) {
            file_put_contents($f.'.pending', json_encode(['id' => $c['id'], 'path' => $p], JSON_THROW_ON_ERROR));
            rename($f.'.pending', $f);
        }
    }
}
