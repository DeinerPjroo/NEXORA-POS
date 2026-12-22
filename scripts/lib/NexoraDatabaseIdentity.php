<?php

// Fixed local identity: changing .env alone must never authorize another server.
final class NexoraDatabaseIdentity
{
    public const PORT = 3323;

    public const DATA = 'C:/xampp/htdocs/NEXORA POS/.runtime/main11-3323-20261222/data';

    public static function configuration(array $config): void
    {
        if (($config['host'] ?? null) !== '127.0.0.1' || (string) ($config['port'] ?? '') !== (string) self::PORT
            || ! empty($config['unix_socket']) || ! empty($config['url']) || ! empty($config['read']) || ! empty($config['write'])) {
            throw new LogicException('Servidor no autorizado: solo Nexora local3323; original3318 y XAMPP prohibidos.');
        }
    }

    public static function verify(array $config, array $identity, bool $testing = false): void
    {
        if ($testing) {
            require_once __DIR__.'/NexoraEvaluationDatabaseIdentity.php';
            if (NexoraEvaluationDatabaseIdentity::enabled()) {
                NexoraEvaluationDatabaseIdentity::verify($config, $identity);

                return;
            }
            require_once __DIR__.'/NexoraTestDatabaseIdentity.php';
            NexoraTestDatabaseIdentity::verify($config, $identity);

            return;
        }
        self::configuration($config);
        $path = static fn ($value) => strtolower(rtrim(str_replace('\\', '/', (string) $value), '/'));
        $database = (string) ($identity['database_name'] ?? '');
        if ((int) ($identity['port'] ?? 0) !== self::PORT || $path($identity['datadir'] ?? '') !== $path(self::DATA)
            || ! str_starts_with((string) ($identity['version'] ?? ''), '11.4.14-MariaDB')
            || (int) ($identity['recovery'] ?? -1) !== 0
            || ($testing ? ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $database) : $database !== 'nexora_pos')) {
            throw new LogicException('Identidad SQL no autorizada; operacion detenida sin escribir.');
        }
    }

    public static function inspect($connection, bool $testing = false): array
    {
        if ($testing) {
            require_once __DIR__.'/NexoraEvaluationDatabaseIdentity.php';
            if (NexoraEvaluationDatabaseIdentity::enabled()) {
                return NexoraEvaluationDatabaseIdentity::inspect($connection);
            }
            require_once __DIR__.'/NexoraTestDatabaseIdentity.php';

            return NexoraTestDatabaseIdentity::inspect($connection);
        }
        self::configuration($connection->getConfig());
        $row = (array) $connection->selectOne('SELECT @@port AS port, @@datadir AS datadir, @@version AS version, @@innodb_force_recovery AS recovery, DATABASE() AS database_name, @@pid_file AS pid_file');
        self::verify($connection->getConfig(), $row, $testing);

        return $row;
    }
}
