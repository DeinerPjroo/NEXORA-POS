<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();
        // SQL runner inherits the local .env; test origins must stay deterministic.
        config(['sanctum.stateful' => ['127.0.0.1:5173', 'localhost:5173', '127.0.0.1:5174', 'localhost:5174', '127.0.0.1:8001', 'localhost:8001']]);
        // Real transports are opt-in per test; never inherit the local Reverb service.
        config(['broadcasting.default' => 'null']);
        config(['filesystems.disks.payment_evidence.root' => storage_path('framework/testing/payment-evidence-'.(getenv('NEXORA_ISOLATED_DATABASE') ?: 'sqlite'))]);
        $driver = config('database.default');
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            require_once __DIR__.'/../../scripts/lib/NexoraDatabaseIdentity.php';
            \NexoraDatabaseIdentity::inspect(DB::connection(), true);
            $name = config('database.connections.'.$driver.'.database');
            if (! is_string($name) || ! preg_match('/^nexora_test_[a-f0-9]{16}$/D', $name) || getenv('NEXORA_ISOLATED_DATABASE') !== $name) {
                throw new \LogicException('Las pruebas SQL solo pueden ejecutarse mediante scripts/test-mysql.php en su base temporal.');
            }
        }

        return $app;
    }
}
