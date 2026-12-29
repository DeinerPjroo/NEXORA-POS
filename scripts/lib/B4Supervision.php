<?php

final class B4Supervision
{
    private static array $seen = [];

    public static function context(): array
    {
        if (getenv('NEXORA_B4_ATTEMPT') === '10') {
            require_once __DIR__.'/B4Attempt10.php';

            return B4Attempt10::context();
        }
        if (getenv('NEXORA_B4_DIAGNOSTIC')) {
            require_once __DIR__.'/B4LoginSupervision.php';

            return B4LoginSupervision::context();
        }
        $root = dirname(__DIR__, 2);
        $id = (string) getenv('NEXORA_B4_SUPERVISION_ID');
        $file = $root.'/.runtime/b4-final-20261226/supervision/attempt9-'.$id.'.json';
        $norm = static fn ($p) => strtolower(str_replace('\\', '/', $p));
        if (getenv('NEXORA_B4_ATTEMPT') !== '9' || ! preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}\z/', $id) || $norm((string) getenv('NEXORA_B4_SUPERVISION_FILE')) !== $norm($file)) {
            throw new RuntimeException('Invalid active B4 supervision identity or path');
        }
        for ($p = $file; $norm($p) !== $norm($root); $p = dirname($p)) {
            if (is_link($p)) {
                throw new RuntimeException('Redirected B4 supervision path');
            }
        }
        if (! is_file($file) || $norm((string) realpath($file)) !== $norm($file) || ! hash_equals((string) getenv('NEXORA_B4_SUPERVISION_SHA256'), hash_file('sha256', $file))) {
            throw new RuntimeException('Missing or changed B4 supervision manifest');
        }
        $c = json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
        $stop = $root.'/.runtime/b4-final-20261226/supervision/attempt9-'.$id.'.stop.json';
        if (($c['version'] ?? null) !== 1 || ($c['attempt'] ?? null) !== 9 || ($c['id'] ?? '') !== $id || $norm($c['stop_file'] ?? '') !== $norm($stop)) {
            throw new RuntimeException('Mismatched active B4 supervision manifest');
        }
        $c['stop_file'] = $stop;

        return $c;
    }

    public static function assertRunning(string $role): array
    {
        if (getenv('NEXORA_B4_ATTEMPT') === '10') {
            require_once __DIR__.'/B4Attempt10.php';

            return B4Attempt10::assertRunning($role);
        }
        if (getenv('NEXORA_B4_DIAGNOSTIC')) {
            require_once __DIR__.'/B4LoginSupervision.php';

            return B4LoginSupervision::assertRunning($role);
        }
        $c = self::context();
        if (file_exists($c['stop_file'])) {
            if (is_link($c['stop_file'])) {
                throw new RuntimeException('Redirected B4 stop signal');
            }
            $s = json_decode(file_get_contents($c['stop_file']), true, 16, JSON_THROW_ON_ERROR);
            if (($s['id'] ?? '') !== $c['id'] || ($s['attempt'] ?? null) !== 9 || ! is_string($s['reason'] ?? null)) {
                throw new RuntimeException('Invalid active B4 stop signal');
            }
            throw new RuntimeException('B4 active execution stopped: '.$s['reason']);
        }
        $key = $c['id'].':'.$role;
        if (! isset(self::$seen[$key])) {
            $file = dirname($c['stop_file']).'/attempt9-'.$c['id'].'.receipts.jsonl';
            file_put_contents($file, json_encode(['at' => gmdate('c'), 'role' => $role, 'id' => $c['id'], 'attempt' => 9, 'pid' => getmypid(), 'language' => 'php'], JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
            self::$seen[$key] = true;
        }

        return $c;
    }

    public static function storageAllowed(array $b, int $free): bool
    {
        foreach (['retained_consumption_floor_bytes', 'supervision_consumption_floor_bytes', 'supervision_anchor_free_bytes', 'attempt8_consumption_floor_bytes', 'attempt8_anchor_free_bytes', 'budget_anchor_free_bytes', 'continuation_owned_allocated_bytes', 'continuation_anchor_free_bytes', 'maximum_additional_bytes', 'minimum_free_bytes'] as $key) {
            if (! isset($b[$key]) || ! is_int($b[$key])) {
                return false;
            }
        }
        $consumed = max($b['retained_consumption_floor_bytes'], $b['supervision_consumption_floor_bytes'] + max(0, $b['supervision_anchor_free_bytes'] - $free), $b['attempt8_consumption_floor_bytes'] + max(0, $b['attempt8_anchor_free_bytes'] - $free), $b['budget_anchor_free_bytes'] - $free, $b['continuation_owned_allocated_bytes'] + $b['continuation_anchor_free_bytes'] - $free);

        return $b['maximum_additional_bytes'] === 2147483648 && $b['minimum_free_bytes'] === 8589934592 && $free >= $b['minimum_free_bytes'] && $consumed <= $b['maximum_additional_bytes'];
    }

    public static function assertStorage(): void
    {
        if (getenv('NEXORA_B4_ATTEMPT') === '10') {
            require_once __DIR__.'/B4Attempt10.php';
            B4Attempt10::assertStorage();

            return;
        }
        self::assertRunning('financial-storage');
        $root = dirname(__DIR__, 2);
        $b = json_decode(file_get_contents($root.'/.runtime/b4-final-20261226/budget-and-browser.json'), true, 32, JSON_THROW_ON_ERROR);
        $free = (int) disk_free_space($root);
        if (! self::storageAllowed($b, $free)) {
            throw new RuntimeException('B4 financial storage guard rejected');
        }
    }
}
