<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class OperationalDatabaseIdentityTest extends TestCase
{
    public function test_promoted_identity_accepts_only_the_fixed_operational_instance(): void
    {
        require_once __DIR__.'/../../../scripts/lib/NexoraDatabaseIdentity.php';
        $config = ['host' => '127.0.0.1', 'port' => 3323];
        $row = ['port' => 3323, 'datadir' => \NexoraDatabaseIdentity::DATA, 'version' => '11.4.14-MariaDB', 'recovery' => 0, 'database_name' => 'nexora_pos'];
        \NexoraDatabaseIdentity::verify($config, $row);
        $this->addToAssertionCount(1);
        $invalid = [];
        foreach ([3306, 3308, 3318, 3319, 3320, 3321, 3322] as $port) {
            $invalid[] = [array_replace($config, ['port' => $port]), $row];
            $invalid[] = [$config, array_replace($row, ['port' => $port])];
        }
        foreach (['recovery' => 1, 'datadir' => 'C:/xampp/mysql/data', 'database_name' => 'nexora_test_0123456789abcdef', 'version' => '10.4.32-MariaDB'] as $key => $value) {
            $invalid[] = [$config, array_replace($row, [$key => $value])];
        }
        foreach (['url', 'unix_socket', 'read', 'write'] as $key) {
            $invalid[] = [array_replace($config, [$key => 'forbidden']), $row];
        }
        foreach ($invalid as [$candidate, $identity]) {
            try {
                \NexoraDatabaseIdentity::verify($candidate, $identity);
                $this->fail('Protected or ambiguous instance accepted');
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
