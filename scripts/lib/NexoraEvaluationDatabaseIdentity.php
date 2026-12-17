<?php

// Opt-in 6-A2 laboratory only. Never a replacement for the normal 3321 guard.
final class NexoraEvaluationDatabaseIdentity
{
    public const ROOT = 'C:/xampp/htdocs/NEXORA POS/.runtime/sql-eval6a2-11.4.14-3322';

    public const PORT = 3322;

    public const DATA = self::ROOT.'/data';

    public const DISTRIBUTION = 'C:/xampp/htdocs/NEXORA POS/.runtime/mariadb-official-11.4.14-a2/distribution/mariadb-11.4.14-winx64';

    public const BIN = self::DISTRIBUTION.'/bin';

    public static function enabled(): bool
    {
        return PHP_SAPI === 'cli' && getenv('APP_ENV') === 'testing' && getenv('NEXORA_SQL_EVALUATION') === '6-A2';
    }

    public static function configuration(array $config): void
    {
        if (PHP_SAPI !== 'cli' || ($config['host'] ?? null) !== '127.0.0.1' || (string) ($config['port'] ?? '') !== '3322'
            || ! empty($config['url']) || ! empty($config['unix_socket']) || ! empty($config['read']) || ! empty($config['write'])) {
            throw new LogicException('Evaluacion exige host/puerto privados fijos3322, sin conexiones alternativas.');
        }
    }

    public static function verify(array $config, array $row, bool $provision = false): void
    {
        self::configuration($config);
        $path = fn ($p) => strtolower(rtrim(str_replace('\\', '/', (string) $p), '/'));
        if ((int) ($row['port'] ?? 0) !== self::PORT || $path($row['datadir'] ?? '') !== $path(self::DATA)
            || (int) ($row['recovery'] ?? -1) !== 0 || ! str_starts_with($row['version'] ?? '', '11.4.14-MariaDB')
            || ($provision ? ($row['database_name'] ?? '') !== 'mysql' : ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $row['database_name'] ?? ''))) {
            throw new LogicException('Identidad de laboratorio6-A2 no autorizada.');
        }
    }

    public static function runManifest(string $database, bool $ready = false): array
    {
        if (! self::enabled() || ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $database) || getenv('NEXORA_ISOLATED_DATABASE') !== $database) {
            throw new LogicException('Esquema/ejecutor de evaluacion no autorizado.');
        }
        $manifest = json_decode(file_get_contents(self::ROOT.'/runs/'.$database.'.private.json'), true, 512, JSON_THROW_ON_ERROR);
        if (($manifest['database'] ?? null) !== $database || ! preg_match('/\A[a-f0-9]{64}\z/', $manifest['token'] ?? '') || ! hash_equals($manifest['token'] ?? '', (string) getenv('NEXORA_EVAL_RUN_TOKEN'))
            || ! in_array($manifest['phase'] ?? '', $ready ? ['ready'] : ['migrating', 'ready'], true)) {
            throw new LogicException('Recibo de provision de laboratorio no valido.');
        }

        return $manifest;
    }

    public static function inspect($connection, bool $provision = false): array
    {
        self::configuration($connection->getConfig());
        if (! $provision) {
            self::runManifest($connection->getDatabaseName());
        }
        $row = (array) $connection->selectOne('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version');
        self::verify($connection->getConfig(), $row, $provision);

        return $row;
    }
}
