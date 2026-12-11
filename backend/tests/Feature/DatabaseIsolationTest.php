<?php

namespace Tests\Feature;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

class DatabaseIsolationTest extends TestCase
{
    public function test_artisan_rejects_shared_server_before_sql(): void
    {
        config(['database.default' => 'mysql', 'database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => 3308, 'database.connections.mysql.database' => 'nexora_pos', 'database.connections.mysql.url' => null]);
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Servidor no autorizado');
        Event::dispatch(new CommandStarting('migrate', new ArrayInput([]), new NullOutput));
    }
}
