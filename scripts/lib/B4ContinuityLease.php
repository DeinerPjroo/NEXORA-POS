<?php

// Laboratory CLI admission only; no commercial or financial authority is issued.
final class B4ContinuityLease
{
    private static function frame(string $file, string $key, bool $lines = false): array
    {
        if (! is_file($file) || is_link($file)) {
            throw new RuntimeException('Continuity channel unavailable');
        }
        if (filesize($file) > 4194304) {
            throw new RuntimeException('Continuity frame bound');
        }
        if ($lines) {
            $stream = fopen($file, 'rb');
            try {
                $length = min((int) fstat($stream)['size'], 16384);
                fseek($stream, -$length, SEEK_END);
                $bytes = $length > 0 ? fread($stream, $length) : '';
            } finally {
                fclose($stream);
            }
        } else {
            $bytes = file_get_contents($file);
        }
        if ($lines) {
            $end = strrpos($bytes, "\n");
            if ($end === false) {
                throw new RuntimeException('Complete continuity frame required');
            }
            $bytes = rtrim(substr($bytes, 0, $end));
            $start = strrpos($bytes, "\n");
            $bytes = substr($bytes, $start === false ? 0 : $start + 1);
            if (strlen($bytes) > 8192) {
                throw new RuntimeException('Continuity frame length');
            }
        }
        $wire = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        $payload = base64_decode($wire['payload'] ?? '', true);
        if ($payload === false || ! hash_equals(hash_hmac('sha256', $payload, $key), $wire['mac'] ?? '')) {
            throw new RuntimeException('Continuity authentication rejected');
        }

        return json_decode($payload, true, 16, JSON_THROW_ON_ERROR);
    }

    public static function assertRunning(array $c): array
    {
        if (! ($c['continuity_required'] ?? false)) {
            return [];
        }
        if (PHP_SAPI !== 'cli' || file_exists($c['stop_file'])) {
            throw new RuntimeException('Continuity context closed');
        }
        $root = $c['run_root'];
        $key = file_get_contents($root.'/continuity-key.private');
        if (! hash_equals($c['continuity_key_sha256'], hash('sha256', $key))) {
            throw new RuntimeException('Continuity key changed');
        }
        $binding = self::frame($root.'/continuity-active.private.json', $key);
        $phase = $binding['phase'] ?? '';
        if (! in_array($phase, ['prepare', 'integral', 'directed'], true) || ($binding['id'] ?? '') !== $c['id'] || ($binding['context_sha'] ?? '') !== $c['sha']) {
            throw new RuntimeException('Continuity identity rejected');
        }
        $file = $root.'/continuity-'.$phase.'.config.private.json';
        if (! hash_equals($binding['config_sha'], hash_file('sha256', $file))) {
            throw new RuntimeException('Continuity configuration changed');
        }
        $cfg = json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        $b = self::frame($cfg['worker_file'], $key, true);
        $age = (hrtime(true) - (int) ($b['mono_ns'] ?? 0)) / 1000000;
        require_once __DIR__.'/B4InfrastructureTime.php';
        if (($cfg['lease_ms'] ?? 0) !== B4InfrastructureTime::leaseMs($c, $phase) || ($cfg['heartbeat_ms'] ?? 0) !== 5000 || ($b['id'] ?? '') !== $c['id'] || ($b['context_sha'] ?? '') !== $c['sha'] || ($b['pid'] ?? 0) !== ($binding['worker_pid'] ?? null) || ($b['owner_pid'] ?? 0) !== ($binding['owner_pid'] ?? null) || ($b['phase'] ?? '') !== $phase || ($b['state'] ?? '') !== 'open' || ($b['power_request'] ?? false) !== true || $age < 0 || $age > 5000) {
            throw new RuntimeException('Continuity lease rejected');
        }
        $remaining = B4InfrastructureTime::remainingMs($c, $cfg);
        return $remaining === null ? $b : [...$b, 'infrastructure_remaining_ms'=>$remaining];
    }
}
