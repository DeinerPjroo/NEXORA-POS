<?php

namespace App\Domains\Operations;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class BackupStorageBudget
{
    public static function assess(int $free, int $databaseBytes, int $mediaBytes): array
    {
        if (min($free, $databaseBytes, $mediaBytes) < 0) {
            throw new RuntimeException('Estimacion de almacenamiento invalida.');
        }
        // Allow SQL quoting growth plus simultaneous plaintext/encrypted archive, media and metadata.
        $required = 6 * $databaseBytes + 2 * $mediaBytes + 64 * 1024 ** 2;
        $margin = max(256 * 1024 ** 2, (int) ceil($required * 0.25));

        return ['allowed' => $free >= $required + $margin, 'free_bytes' => $free, 'required_bytes' => $required, 'margin_bytes' => $margin, 'warning' => $free < 15 * 1024 ** 3];
    }

    public static function require(string $target, int $databaseBytes, array $mediaRoots): array
    {
        $mediaBytes = 0;
        foreach (array_unique(array_filter($mediaRoots)) as $root) {
            if (! is_dir($root)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && ! $file->isLink()) {
                    $mediaBytes += $file->getSize();
                }
            }
        }
        $free = disk_free_space($target);
        if ($free === false) {
            throw new RuntimeException('No se pudo verificar el espacio del destino privado.');
        }
        $budget = self::assess((int) $free, $databaseBytes, $mediaBytes);
        if (! $budget['allowed']) {
            throw new RuntimeException('Espacio insuficiente para SQL, archivos, cifrado y margen; no se inicio el respaldo.');
        }

        return $budget;
    }
}
