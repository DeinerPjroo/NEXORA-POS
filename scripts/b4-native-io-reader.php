<?php

if (PHP_SAPI !== 'cli') {
    throw new LogicException('CLI only');
}
$c = json_decode(file_get_contents($argv[1]), true, 32, JSON_THROW_ON_ERROR);
$trace = static function ($event, $extra = []) use ($c) {
    file_put_contents($c['events'], json_encode(['at' => microtime(true), 'mono_ns' => hrtime(true), 'pid' => getmypid(), 'event' => $event, ...$extra], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
};
$result = ['pid' => getmypid(), 'php_version' => PHP_VERSION, 'valid_records' => 0, 'errors' => 0, 'last_sequence' => -1];
try {
    for ($i = 0; $i < $c['iterations']; $i++) {
        if (is_file($c['stop'])) {
            break;
        }
        $handle = null;
        if ($c['hold_ms'] > 0) {
            $handle = fopen($c['latest'], 'rb');
            $bytes = stream_get_contents($handle);
        } else {
            $bytes = file_get_contents($c['latest']);
        }
        $j = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
        if ($j['id'] !== $c['id'] || ! hash_equals($j['payload_sha256'], hash('sha256', $j['payload'])) || $j['sequence'] < $result['last_sequence']) {
            throw new RuntimeException('Native reader integrity failed');
        }
        $result['last_sequence'] = $j['sequence'];
        $result['valid_records']++;
        $trace('read_valid', ['sequence' => $j['sequence'], 'handle_open' => $handle !== null]);
        if ($handle !== null) {
            file_put_contents($c['opened'], json_encode(['pid' => getmypid(), 'at' => microtime(true)]));
            if ($c['stop_in_hold']) {
                $until = hrtime(true) + 300000000;
                while (! is_file($c['publication']) && hrtime(true) < $until) {
                    usleep(1000);
                    clearstatcache(true, $c['publication']);
                }
                file_put_contents($c['stop'], json_encode(['id' => $c['id'], 'reason' => 'native_reader_stop']));
                usleep($c['hold_ms'] * 1000);
            } else {
                usleep($c['hold_ms'] * 1000);
            }
            fclose($handle);
            $trace('reader_closed');
        }
        usleep($c['interval_ms'] * 1000);
    }
} catch (Throwable $e) {
    $result['errors']++;
    $result['error_class'] = get_class($e);
    $trace('reader_failed', ['error_class' => get_class($e)]);
}
file_put_contents($c['result'], json_encode($result, JSON_THROW_ON_ERROR));
echo json_encode(['pid' => getmypid(), 'valid_records' => $result['valid_records'], 'errors' => $result['errors']]);
exit($result['errors'] ? 1 : 0);
