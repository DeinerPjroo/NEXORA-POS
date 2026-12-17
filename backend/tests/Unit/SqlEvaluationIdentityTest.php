<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SqlEvaluationIdentityTest extends TestCase
{
    public function test_evaluation_requires_both_explicit_marker_and_testing_environment(): void
    {
        require_once __DIR__.'/../../../scripts/lib/NexoraEvaluationDatabaseIdentity.php';
        $previous = [getenv('APP_ENV'), getenv('NEXORA_SQL_EVALUATION')];
        try {
            foreach ([['local', '6-A2', false], ['production', '6-A2', false], ['testing', '', false], ['testing', '6-A1', false], ['testing', '6-A2', true]] as [$environment, $marker, $expected]) {
                putenv('APP_ENV='.$environment);
                putenv('NEXORA_SQL_EVALUATION='.$marker);
                $this->assertSame($expected, \NexoraEvaluationDatabaseIdentity::enabled());
            }
            $this->expectException(\LogicException::class);
            \NexoraEvaluationDatabaseIdentity::runManifest('nexora_pos', true);
        } finally {
            putenv($previous[0] === false ? 'APP_ENV' : 'APP_ENV='.$previous[0]);
            putenv($previous[1] === false ? 'NEXORA_SQL_EVALUATION' : 'NEXORA_SQL_EVALUATION='.$previous[1]);
        }
    }

    public function test_evaluation_identity_is_fixed_and_rejects_protected_engines_and_other_datadirs(): void
    {
        require_once __DIR__.'/../../../scripts/lib/NexoraEvaluationDatabaseIdentity.php';
        require_once __DIR__.'/../../../scripts/lib/NexoraTestDatabaseIdentity.php';
        $config = ['host' => '127.0.0.1', 'port' => 3322];
        $row = ['port' => 3322, 'datadir' => \NexoraEvaluationDatabaseIdentity::DATA, 'version' => '11.4.14-MariaDB', 'recovery' => 0, 'database_name' => 'nexora_test_0123456789abcdef'];
        \NexoraEvaluationDatabaseIdentity::verify($config, $row);
        $this->addToAssertionCount(1);
        $invalid = [];
        foreach ([3306, 3308, 3318, 3320, 3321, 3323] as $port) {
            $invalid[] = [array_replace($config, ['port' => $port]), $row];
            $invalid[] = [$config, array_replace($row, ['port' => $port])];
        }
        foreach ([\NexoraTestDatabaseIdentity::DATA, 'C:/xampp/mysql/data', 'C:/xampp/htdocs/NEXORA POS/.runtime/sql-test3320/data', \NexoraEvaluationDatabaseIdentity::DATA.'/another'] as $path) {
            $invalid[] = [$config, array_replace($row, ['datadir' => $path])];
        }
        foreach (['nexora_pos', 'mysql', 'old_test', 'nexora_test_0123456789abcdef_extra'] as $name) {
            $invalid[] = [$config, array_replace($row, ['database_name' => $name])];
        }
        foreach (['10.4.34-MariaDB', '11.4.15-MariaDB', '8.4.0'] as $version) {
            $invalid[] = [$config, array_replace($row, ['version' => $version])];
        }
        $invalid[] = [$config, array_replace($row, ['recovery' => 1])];
        foreach (['url' => 'mysql://another', 'unix_socket' => '/tmp/socket', 'read' => ['host' => 'another'], 'write' => ['host' => 'another'], 'host' => 'localhost'] as $key => $value) {
            $invalid[] = [array_replace($config, [$key => $value]), $row];
        }
        foreach ($invalid as [$candidate, $identity]) {
            try {
                \NexoraEvaluationDatabaseIdentity::verify($candidate, $identity);
                $this->fail('Debe rechazar configuracion/identidad alternativa.');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        try {
            \NexoraTestDatabaseIdentity::verify($config, $row);
            $this->fail('El motor habitual debe seguir rechazando3322.');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
    }
}
