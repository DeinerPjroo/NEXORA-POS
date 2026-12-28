<?php

use App\Domains\Cloud\OfflineCommercialSandbox;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require_once __DIR__.'/lab-diagnostics.php';
B4HttpDiagnostic::install();

try {
    // Private single-request transport for the Cloud side of the registered B4
    // exchange. No public entrypoint, actor injection or operational tenant context.
    if (PHP_SAPI !== 'cli') {
        exit(1);
    }
    B4HttpDiagnostic::stage('config');
    $config = json_decode(file_get_contents($argv[1] ?? ''), true, 32, JSON_THROW_ON_ERROR);
    if (($config['role'] ?? '') !== 'b4-cloud-exchange' || ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $config['environment']['DB_DATABASE'] ?? '')) {
        exit(1);
    }
    foreach ($config['environment'] as $name => $value) {
        putenv($name.'='.$value);
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
    if (getenv('APP_ENV') !== 'testing' || getenv('DB_PORT') !== '3322' || getenv('NEXORA_OFFLINE_FINANCIAL_TEST') || getenv('NEXORA_LOCAL_COMMERCIAL_ROOT')) {
        exit(1);
    }
    B4HttpDiagnostic::stage('supervision');
    require_once __DIR__.'/../scripts/lib/B4Supervision.php';
    B4Supervision::assertRunning('cloud-http-php');
    B4HttpDiagnostic::stage('bootstrap');
    require $config['backend'].'/vendor/autoload.php';
    $app = require $config['backend'].'/bootstrap/app.php';
    $app->useStoragePath($config['storage']);
    $kernel = $app->make(Kernel::class);
    B4HttpDiagnostic::stage('input');
    $input = json_decode(stream_get_contents(STDIN, 1500000), true, 32, JSON_THROW_ON_ERROR);
    if (! preg_match('~\A/api/v1/cloud/[a-zA-Z0-9/?&=._%:-]+\z~', $input['url'] ?? '') || ! in_array($input['method'] ?? '', ['GET', 'POST', 'PATCH', 'PUT', 'DELETE', 'HEAD', 'OPTIONS'], true)) {
        exit(1);
    }
    $headers = $input['headers'];
    if (($headers['host'] ?? '') !== $config['host']) {
        exit(1);
    }
    $server = ['HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1', 'SERVER_PORT' => $config['port']];
    foreach ($headers as $key => $value) {
        if (! is_string($value) || preg_match('/[\r\n]/', $value)) {
            exit(1);
        }
        $name = strtoupper(str_replace('-', '_', $key));
        $server[in_array($name, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $name : 'HTTP_'.$name] = $value;
    }
    $cookies = [];
    foreach (explode(';', $headers['cookie'] ?? '') as $part) {
        $pair = explode('=', trim($part), 2);
        if (count($pair) === 2) {
            $cookies[$pair[0]] = rawurldecode($pair[1]);
        }
    }
    $body = base64_decode($input['body'], true);
    if ($body === false || strlen($body) > 1048576) {
        exit(1);
    }
    $request = Request::create('https://'.$config['host'].$input['url'], $input['method'], [], $cookies, [], $server, $body);
    $app->instance('request', $request);
    B4HttpDiagnostic::stage('kernel_bootstrap');
    $kernel->bootstrap();
    $handler = $app->make(ExceptionHandler::class);
    if ($handler instanceof Handler) {
        $handler->reportable(static function (Throwable $e): void {
            B4HttpDiagnostic::exception($e);
        });
        $handler->renderable(static function (Throwable $e, $request) {
            B4HttpDiagnostic::exception($e);

            return null;
        });
    }
    B4HttpDiagnostic::stage('sandbox');
    OfflineCommercialSandbox::guard();
    $manifest = NexoraEvaluationDatabaseIdentity::runManifest(DB::getDatabaseName(), true);
    if ($manifest['filter'] !== 'CloudCommercialExchangeTest') {
        exit(1);
    }
    B4HttpDiagnostic::stage('kernel_handle');
    $response = $kernel->handle($request);
    B4HttpDiagnostic::response($response->getStatusCode());
    $h = $response->headers->all();
    unset($h['connection'], $h['transfer-encoding'], $h['content-length']);
    $h['set-cookie'] = array_map('strval', $response->headers->getCookies());
    echo json_encode(['status' => $response->getStatusCode(), 'headers' => $h, 'body' => base64_encode($response->getContent())], JSON_THROW_ON_ERROR);
    B4HttpDiagnostic::stage('terminate');
    $kernel->terminate($request, $response);

} catch (Throwable $e) {
    B4HttpDiagnostic::exception($e);
    exit(1);
}
