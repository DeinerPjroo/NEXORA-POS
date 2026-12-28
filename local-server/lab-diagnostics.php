<?php

// Private laboratory diagnostics: never record messages, arguments, headers,
// cookies, credentials, SQL text or response/request bodies.
final class B4HttpDiagnostic
{
    private static int $start;

    private static string $stage = 'startup';

    public static function install(): void
    {
        self::$start = hrtime(true);
        set_exception_handler(static function (Throwable $e): void {
            self::exception($e);
            exit(1);
        });
        register_shutdown_function(static function (): void {
            $e = error_get_last();
            if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                self::emit(['event' => 'fatal', 'php_error_type' => $e['type']]);
            }
        });
        self::stage('startup');
    }

    public static function stage(string $stage): void
    {
        if (! in_array($stage, ['startup', 'config', 'supervision', 'bootstrap', 'input', 'kernel_bootstrap', 'sandbox', 'kernel_handle', 'response', 'terminate'], true)) {
            throw new LogicException('Invalid laboratory stage');
        }
        self::$stage = $stage;
        self::emit(['event' => 'stage']);
    }

    public static function exception(Throwable $e): void
    {
        $fields = ['event' => 'exception', 'exception_class' => get_class($e)];
        $code = (string) $e->getCode();
        if (preg_match('/\A[A-Z0-9_]{1,12}\z/', $code)) {
            $fields['exception_code'] = $code;
        }
        if ($e instanceof PDOException && isset($e->errorInfo[0]) && preg_match('/\A[A-Z0-9]{5}\z/', (string) $e->errorInfo[0])) {
            $fields['sqlstate'] = $e->errorInfo[0];
        }
        self::emit($fields);
    }

    public static function response(int $status): void
    {
        self::stage('response');
        self::emit(['event' => 'response', 'http_status' => $status]);
    }

    private static function emit(array $fields): void
    {
        fwrite(STDERR, 'NEXORA_B4_DIAG '.json_encode(['version' => 1, 'stage' => self::$stage, 'elapsed_ms' => (int) ((hrtime(true) - self::$start) / 1_000_000), ...$fields], JSON_THROW_ON_ERROR).PHP_EOL);
    }
}
