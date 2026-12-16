<?php

final class NexoraTestDatabaseIdentity
{
    public const ROOT = 'C:/xampp/htdocs/NEXORA POS/.runtime/sql-test3321-official-20261216';

    public const PORT = 3321;

    public const DISTRIBUTION = 'C:/xampp/htdocs/NEXORA POS/.runtime/mariadb-official-10.4.34/distribution/mariadb-10.4.34-winx64';

    public const BIN = self::DISTRIBUTION.'/bin';

    public const DATA = self::ROOT.'/data';

    public static function configuration(array $config): void
    {
        if (($config['host'] ?? null) !== '127.0.0.1' || (string) ($config['port'] ?? '') !== (string) self::PORT || ! empty($config['url']) || ! empty($config['unix_socket']) || ! empty($config['read']) || ! empty($config['write'])) {
            throw new LogicException('Pruebas SQL requieren exclusivamente el motor privado3321.');
        }
    }

    public static function verify(array $config, array $identity, bool $provision = false): void
    {
        self::configuration($config);
        $path = static fn ($p) => strtolower(rtrim(str_replace('\\', '/', (string) $p), '/'));
        $database = (string) ($identity['database_name'] ?? '');
        if ((int) ($identity['port'] ?? 0) !== self::PORT || $path($identity['datadir'] ?? '') !== $path(self::DATA) || (int) ($identity['recovery'] ?? -1) !== 0 || ($provision ? $database !== 'mysql' : ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $database))) {
            throw new LogicException('Identidad de pruebas no autorizada.');
        }
    }

    public static function inspect($connection, bool $provision = false): array
    {
        self::configuration($connection->getConfig());
        $row = (array) $connection->selectOne('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name');
        self::verify($connection->getConfig(), $row, $provision);

        return $row;
    }
}
