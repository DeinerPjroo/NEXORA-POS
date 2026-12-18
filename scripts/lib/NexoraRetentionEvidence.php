<?php

final class NexoraRetentionEvidence
{
    public static function sources(): string
    {
        $root = realpath(__DIR__.'/../../backend/tests');
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && $f->getExtension() === 'php') {
                $files[] = $f->getPathname();
            }
        }sort($files);
        $ctx = hash_init('sha256');
        foreach ($files as $file) {
            hash_update($ctx, str_replace('\\', '/', substr($file, strlen($root))).hash_file('sha256', $file));
        }

        return hash_final($ctx);
    }

    public static function eligible(array $m, bool $expiredFailure, int $now): bool
    {
        if (($m['phase'] ?? '') !== 'ready' || ($m['account_revoked'] ?? false) !== true || ! empty($m['identity_sandbox']) || ! empty($m['retention']['protected']) || ! empty($m['retention']['investigation_active'])) {
            return false;
        }
        if (! $expiredFailure) {
            return ($m['exit_code'] ?? null) === 0;
        }
        $expiry = strtotime($m['retention']['failure_expires_at'] ?? '');
        $closed = strtotime($m['retention']['closed_at'] ?? '');

        return is_int($m['exit_code'] ?? null) && $m['exit_code'] > 0 && $expiry && $closed && $expiry <= $now && $now - $closed >= 7 * 86400;
    }

    public static function rowBytes(array $row): string
    {
        return serialize(array_map(fn ($value) => $value === null ? null : (string) $value, $row));
    }

    public static function snapshot(PDO $pdo, string $database): string
    {
        if (! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $database)) {
            throw new LogicException('Only registered test schema snapshots');
        }
        $tables = $pdo->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='.$pdo->quote($database).' ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN);
        $ctx = hash_init('sha256');
        foreach ($tables as $table) {
            $quoted = '`'.$database.'`.`'.str_replace('`', '``', $table).'`';
            if ($pdo->query('SELECT COUNT(*) FROM '.$quoted)->fetchColumn() > 10000) {
                throw new LogicException('Large fixture requires manual retention review');
            }
            $definition = $pdo->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM);
            hash_update($ctx, serialize($definition));
            $keys = $pdo->query('SHOW KEYS FROM '.$quoted." WHERE Key_name='PRIMARY'")->fetchAll(PDO::FETCH_ASSOC);
            $order = $keys ? ' ORDER BY '.implode(',', array_map(fn ($k) => '`'.str_replace('`', '``', $k['Column_name']).'`', $keys)) : '';
            $rows = [];
            $statement = $pdo->query('SELECT * FROM '.$quoted.$order);
            while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                $rows[] = self::rowBytes($row);
            }
            if (! $keys) {
                sort($rows, SORT_STRING);
            }
            foreach ($rows as $row) {
                hash_update($ctx, $row);
            }
        }

        return hash_final($ctx);
    }

    public static function close(array $manifest, string $file, string $owner, string $output, bool $protected = false, ?PDO $pdo = null): array
    {
        $sourceDigest = self::sources();
        $protected = $protected || ($manifest['source_digest_at_start'] ?? '') !== $sourceDigest;
        $dataHash = null;
        try {
            if (! $pdo) {
                throw new LogicException('Missing fixture connection');
            } $dataHash = self::snapshot($pdo, $manifest['database']);
        } catch (Throwable) {
            $protected = true;
        }
        file_put_contents($file.'.result.log', $output);
        $manifest['retention'] = ['purpose' => 'regenerable_test_fixture', 'owner' => $owner, 'lease_closed' => true, 'closed_at' => gmdate(DATE_ATOM), 'failure_expires_at' => gmdate(DATE_ATOM, time() + 7 * 86400), 'investigation_active' => false, 'protected' => $protected, 'source_digest' => $sourceDigest, 'data_sha256' => $dataHash, 'result_sha256' => hash_file('sha256', $file.'.result.log')];
        file_put_contents($file, json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return $manifest;
    }
}
