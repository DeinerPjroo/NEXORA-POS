<?php

use Illuminate\Support\Str;

// Private CLI-only protocol. No HTTP endpoint, production hook or SQL bypass.
final class B4DdlClient
{
    private int $sequence = 0;

    private function __construct(private array $context, private array $descriptor, private string $directory) {}

    private static function frame(array $payload, string $key): array
    {
        $bytes = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return ['payload' => base64_encode($bytes), 'mac' => hash_hmac('sha256', $bytes, $key)];
    }

    private static function decode(array $frame, string $key): array
    {
        $bytes = base64_decode($frame['payload'] ?? '', true);
        if ($bytes === false || strlen($bytes) > 18000 || ! hash_equals(hash_hmac('sha256', $bytes, $key), $frame['mac'] ?? '')) {
            throw new RuntimeException('DDL frame authentication rejected');
        }

        return json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
    }

    private static function write(string $file, array $value): void
    {
        $tmp = $file.'.'.bin2hex(random_bytes(8)).'.pending';
        if (file_put_contents($tmp, json_encode($value, JSON_THROW_ON_ERROR), LOCK_EX) === false || ! rename($tmp, $file)) {
            throw new RuntimeException('DDL channel persistence failed');
        }
    }

    public static function assertAuthorized(array $c, string $kind): void
    {
        if (PHP_SAPI !== 'cli' || ! in_array($c['authorization'] ?? '', ['94845ae7-integral10', '0878cfbd-integral10', 'fa3ebd0b-integral10', 'cb9db8bf-integral10', '7b2e09e8-integral10', 'bd11b12e-integral10', '2c8c6a75-integral10', '275db048-integral10', '83547469-integral10', 'f74bee37-integral10', 'acceptance-86ca028-integral10'], true) || ! in_array($kind, ['provider', 'migrator'], true)) {
            throw new LogicException('Coordinated DDL not authorized');
        }
        require_once __DIR__.'/B4InfrastructureTime.php';
        B4InfrastructureTime::profile($c);
        if (($c['authorization'] ?? '')==='f74bee37-integral10' && (($c['kind'] ?? '')!=='integrated'||($c['approval'] ?? '')!=='f74bee37'||($c['task_budget_lease'] ?? '')!=='integration-f74bee37'||($c['historical_floor']??0)!==4504125440||($c['maximum_additional']??0)!==461373440||($c['cumulative_maximum']??0)!==5368709120||($c['coordination_version']??0)!==11)) throw new LogicException('DDL authorization scope rejected');
        if (($c['authorization'] ?? '')==='83547469-integral10' && (($c['kind'] ?? '')!=='integrated'||($c['approval'] ?? '')!=='83547469'||($c['task_budget_lease'] ?? '')!=='integration-83547469'||($c['historical_floor']??0)!==3604447232||($c['maximum_additional']??0)!==419430400||($c['cumulative_maximum']??0)!==4026531840||($c['coordination_version']??0)!==10)) throw new LogicException('DDL authorization scope rejected');
        if (($c['authorization'] ?? '')==='275db048-integral10' && (($c['kind'] ?? '')!=='integrated'||($c['approval'] ?? '')!=='275db048'||($c['task_budget_lease'] ?? '')!=='integration-final')) throw new LogicException('DDL authorization scope rejected');
    }

    public static function issue(array $c, string $kind, string $slot, string $database): string
    {
        self::assertAuthorized($c,$kind);
        $control = json_decode(file_get_contents($c['run_root'].'/ddl/control.private.json'), true, 32, JSON_THROW_ON_ERROR);
        if ($control['context_id'] !== $c['id'] || ! hash_equals($control['context_sha'], (string) getenv('NEXORA_B4_SUPERVISION_SHA256'))) {
            throw new RuntimeException('DDL control context changed');
        }
        $id = (string) Str::uuid();
        $dir = $c['run_root'].'/ddl/channels/'.$id;
        mkdir($dir, 0700);
        mkdir($dir.'/requests');
        mkdir($dir.'/responses');
        $units = array_filter($control['source_map'], static fn ($name) => $kind === 'provider' ? str_starts_with($name, 'provider:') : ($name === 'repository:install' || str_starts_with($name, 'migration:')), ARRAY_FILTER_USE_KEY);
        $cfg = ['version' => 1, 'id' => $id, 'context_id' => $c['id'], 'context_sha' => $control['context_sha'], 'kind' => $kind, 'slot' => $slot, 'database' => $database, 'binary' => PHP_BINARY, 'units' => $units, 'secret' => bin2hex(random_bytes(32))];
        self::write($dir.'/descriptor.private.json', self::frame($cfg, $control['secret']));

        return $dir;
    }

    public static function connect(string $directory, PDO $pdo): self
    {
        $c = B4Attempt10::assertRunning('ddl-client');
        $parent = $c['run_root'].'/ddl/channels/';
        if (! str_starts_with(str_replace('\\', '/', $directory), str_replace('\\', '/', $parent)) || is_link($directory) || realpath($directory) === false) {
            throw new RuntimeException('DDL channel path rejected');
        }
        $control = json_decode(file_get_contents($c['run_root'].'/ddl/control.private.json'), true, 32, JSON_THROW_ON_ERROR);
        $cfg = self::decode(json_decode(file_get_contents($directory.'/descriptor.private.json'), true, 32, JSON_THROW_ON_ERROR), $control['secret']);
        if ($cfg['context_id'] !== $c['id'] || $cfg['context_sha'] !== getenv('NEXORA_B4_SUPERVISION_SHA256') || $cfg['binary'] !== PHP_BINARY || basename($directory) !== $cfg['id']) {
            throw new RuntimeException('DDL worker identity rejected');
        }
        $client = new self($c, $cfg, $directory);
        $client->exchange('hello', ['sql_identity' => $pdo->query('SELECT @@port port,@@datadir datadir,@@innodb_force_recovery recovery,DATABASE() database_name,@@version version')->fetch(PDO::FETCH_ASSOC)], 'hello');

        return $client;
    }

    private function exchange(string $phase, array $extra, string $expected): void
    {
        $payload = ['context_id' => $this->context['id'], 'context_sha' => $this->descriptor['context_sha'], 'worker_id' => $this->descriptor['id'], 'pid' => getmypid(), 'binary' => PHP_BINARY, 'seq' => ++$this->sequence, 'phase' => $phase, ...$extra];
        $frame = self::frame($payload, $this->descriptor['secret']);
        $digest = hash('sha256', base64_decode($frame['payload'], true));
        self::write($this->directory.'/requests/'.$this->sequence.'.json', $frame);
        $file = $this->directory.'/responses/'.$this->sequence.'.json';
        $until = hrtime(true) + 20000000000;
        while (! is_file($file)) {
            if (hrtime(true) >= $until) {
                throw new RuntimeException('DDL coordinator communication deadline');
            }
            usleep(10000);
            clearstatcache(true, $file);
        }
        $response = self::decode(json_decode(file_get_contents($file), true, 32, JSON_THROW_ON_ERROR), $this->descriptor['secret']);
        if ($response['context_id'] !== $this->context['id'] || $response['worker_id'] !== $this->descriptor['id'] || $response['seq'] !== $this->sequence || $response['pid'] !== getmypid() || ! hash_equals($digest, $response['request_sha256'])) {
            throw new RuntimeException('DDL acknowledgement identity rejected');
        }
        if ($response['action'] !== $expected || ($expected === 'checkpoint' && $response['checkpoint_approved'] !== true)) {
            throw new RuntimeException('DDL coordinator stopped admission');
        }
    }

    public function before(string $unit): void
    {
        B4Attempt10::assertRunning('ddl-before');
        if (! isset($this->descriptor['units'][$unit])) {
            throw new RuntimeException('DDL source not admitted');
        }
        $this->exchange('before', ['unit' => $unit, 'source_sha256' => $this->descriptor['units'][$unit]], 'permit');
    }

    public function after(string $unit): void
    {
        $this->exchange('after', ['unit' => $unit, 'success' => true], 'checkpoint');
    }

    public function unit(string $name, callable $operation): mixed
    {
        $this->before($name);
        try {
            $result = $operation();
        } catch (Throwable $primary) {
            try {
                $this->exchange('after', ['unit' => $name, 'success' => false, 'error_code' => 'DDL_WORKER'], 'stop');
            } catch (Throwable) {
                // The original SQL failure remains primary.
            }
            throw $primary;
        }
        $this->after($name);

        return $result;
    }

    public function finish(): void
    {
        $this->exchange('finished', [], 'finished');
    }
}
