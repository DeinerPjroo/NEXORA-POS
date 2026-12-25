<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

abstract class SqlConcurrencyTestCase extends TestCase
{
    use DatabaseTruncation { truncateDatabaseTables as private normalTruncateDatabaseTables; }

    protected function truncateDatabaseTables(): void
    {
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        if (\NexoraEvaluationDatabaseIdentity::enabled()) {
            $manifest = \NexoraEvaluationDatabaseIdentity::runManifest(DB::getDatabaseName(), true);
            if (($manifest['single_case'] ?? '') !== static::class.'::'.$this->name()) {
                throw new \LogicException('Concurrencia de evaluacion requiere un esquema nuevo por caso.');
            }
            \NexoraEvaluationDatabaseIdentity::inspect(DB::connection());

            return;
        }
        $this->normalTruncateDatabaseTables();
    }

    protected function beforeTruncatingDatabase(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->beforeApplicationDestroyed(function () {
                $name = DB::getDatabaseName();
                if (! preg_match('/^nexora_test_[a-f0-9]{16}$/D', $name) || getenv('NEXORA_ISOLATED_DATABASE') !== $name) {
                    throw new \LogicException('La limpieza exige el esquema SQL aislado.');
                }
                require_once base_path('../scripts/lib/NexoraDatabaseIdentity.php');
                \NexoraDatabaseIdentity::inspect(DB::connection(), true);
                $this->truncateTablesForAllConnections();
            });

            return;
        }
        RefreshDatabaseState::$migrated = false;
        $this->beforeApplicationDestroyed(fn () => RefreshDatabaseState::$migrated = false);
    }

    protected function requireSql(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Requiere conexiones SQL reales mediante scripts/test-mysql.php.');
        }
    }

    protected function race(array $inputs): array
    {
        $runtime = base_path('../.runtime');
        if (! is_dir($runtime)) {
            mkdir($runtime, 0700, true);
        }
        $barrier = realpath($runtime).DIRECTORY_SEPARATOR.'sql-race-'.bin2hex(random_bytes(8));
        mkdir($barrier, 0700);
        $workers = [];
        try {
            foreach ($inputs as $index => $input) {
                $command = getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') === '6-B4' ? [PHP_BINARY, '-d', 'extension=sodium'] : [PHP_BINARY];
                $worker = new Process([...$command, base_path('../scripts/test-sql-worker.php')], base_path(), ['NEXORA_SQL_TEST_WORKER' => '1',
                    'NEXORA_SQL_BARRIER' => $barrier, 'NEXORA_SQL_PARTICIPANT' => (string) $index]);
                $worker->setInput(json_encode($input, JSON_THROW_ON_ERROR))->setTimeout(30)->start();
                $workers[] = $worker;
            }
            $deadline = microtime(true) + 10;
            while (count(glob($barrier.DIRECTORY_SEPARATOR.'ready-*')) !== count($workers)) {
                if (microtime(true) >= $deadline) {
                    throw new \RuntimeException('Los procesos no llegaron a la barrera de prueba.');
                }
                usleep(10000);
            }
            file_put_contents($barrier.DIRECTORY_SEPARATOR.'go', '1');
            $results = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($workers as $worker) {
                if ($worker->isRunning()) {
                    $worker->stop();
                }
            }
            foreach (array_merge(array_map(fn ($index) => 'ready-'.$index, array_keys($inputs)), ['go']) as $file) {
                $path = $barrier.DIRECTORY_SEPARATOR.$file;
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($barrier);
        }
    }
}
