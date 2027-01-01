<?php

// CLI laboratory infrastructure only. Financial and commercial clocks are unchanged.
final class B4InfrastructureTime
{
    public static function policy(): array
    {
        return json_decode(file_get_contents(__DIR__.'/b4-infrastructure-time.json'), true, 16, JSON_THROW_ON_ERROR);
    }

    public static function profile(array $c): bool
    {
        $p = self::policy();
        if (($c['authorization'] ?? '') !== $p['profile']['authorization']) {
            return false;
        }
        foreach ($p['profile'] as $k => $v) {
            if (($c[$k] ?? null) !== $v) {
                throw new RuntimeException('B4 infrastructure profile changed');
            }
        }
        if (($c['infrastructure_time_sha256'] ?? '') !== hash_file('sha256', __DIR__.'/b4-infrastructure-time.json') || !preg_match('/\A[a-f0-9]{64}\z/', $c['task_budget_sha256'] ?? '')) {
            throw new RuntimeException('B4 infrastructure policy changed');
        }
        return true;
    }

    public static function leaseMs(array $c, string $phase): int
    {
        if (!in_array($phase, ['prepare', 'integral', 'directed'], true)) {
            throw new RuntimeException('Infrastructure phase rejected');
        }
        return self::profile($c) && $phase !== 'directed' ? self::policy()[$phase.'_ms'] : ($phase === 'integral' ? 1500000 : 900000);
    }

    public static function remainingMs(array $c, array $cfg, ?int $now = null): ?float
    {
        if (!self::profile($c)) {
            return null;
        }
        if (($cfg['time_policy_sha256'] ?? '') !== $c['infrastructure_time_sha256'] || !preg_match('/\A[0-9]{1,20}\z/', $cfg['started_mono_ns'] ?? '') || $cfg['lease_ms'] !== self::leaseMs($c, $cfg['phase'])) {
            throw new RuntimeException('Infrastructure deadline binding changed');
        }
        $elapsed = (($now ?? hrtime(true)) - (int) $cfg['started_mono_ns']) / 1e6;
        if ($elapsed < 0 || $elapsed > $cfg['lease_ms']) {
            throw new RuntimeException('Infrastructure duration expired');
        }
        return $cfg['lease_ms'] - $elapsed;
    }

    public static function startChild(array $c): void
    {
        if (!self::profile($c)) return;
        $value = ['id'=>$c['id'], 'context_sha'=>$c['sha'], 'duration_ms'=>self::policy()['integral_child_ms'], 'started_mono_ns'=>(string) hrtime(true)];
        $key = file_get_contents($c['run_root'].'/continuity-key.private');
        if (!hash_equals($c['continuity_key_sha256'], hash('sha256', $key))) throw new RuntimeException('Continuity key changed');
        $payload = json_encode($value, JSON_THROW_ON_ERROR);
        $wire = json_encode(['payload'=>base64_encode($payload),'mac'=>hash_hmac('sha256',$payload,$key)], JSON_THROW_ON_ERROR);
        $f = fopen($c['run_root'].'/integral-child-time.private.json', 'x');
        if (!$f) throw new RuntimeException('Child infrastructure deadline already issued');
        try { fwrite($f, $wire); fflush($f); } finally { fclose($f); }
    }

    public static function childRemainingMs(array $c): ?float
    {
        $f = $c['run_root'].'/integral-child-time.private.json';
        if (!self::profile($c) || !is_file($f)) return null;
        $key = file_get_contents($c['run_root'].'/continuity-key.private');
        if (!hash_equals($c['continuity_key_sha256'],hash('sha256',$key)) || is_link($f) || filesize($f)>8192) throw new RuntimeException('Child deadline channel changed');
        $wire=json_decode(file_get_contents($f),true,16,JSON_THROW_ON_ERROR);$payload=base64_decode($wire['payload']??'',true);
        if($payload===false||!hash_equals(hash_hmac('sha256',$payload,$key),$wire['mac']??''))throw new RuntimeException('Child deadline authentication rejected');
        $v=json_decode($payload,true,16,JSON_THROW_ON_ERROR);
        if(($v['id']??'')!==$c['id']||($v['context_sha']??'')!==$c['sha']||($v['duration_ms']??0)!==self::policy()['integral_child_ms']||!preg_match('/\A[0-9]{1,20}\z/',$v['started_mono_ns']??''))throw new RuntimeException('Child deadline identity changed');
        $elapsed=(hrtime(true)-(int)$v['started_mono_ns'])/1e6;
        if($elapsed<0||$elapsed>$v['duration_ms'])throw new RuntimeException('Child infrastructure duration expired');
        return $v['duration_ms']-$elapsed;
    }

    public static function admit(array $c, int $requiredMs, string $label): void
    {
        if (!self::profile($c)) return;
        require_once __DIR__.'/B4ContinuityLease.php';
        $v=B4ContinuityLease::assertRunning($c);
        $remaining=$v['infrastructure_remaining_ms'];$child=self::childRemainingMs($c);
        if($child!==null)$remaining=min($remaining,$child);
        if($requiredMs<0||$remaining<$requiredMs)throw new RuntimeException('Insufficient infrastructure time: '.$label);
    }
}
