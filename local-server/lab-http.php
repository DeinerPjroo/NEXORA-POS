<?php

use App\Domains\Identity\RuntimeCommercialGuard;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

// Invoked only by the private B4 adapter. The HTTP kernel still enforces every
// real cookie, CSRF, password, MFA, device link, permission and tenant boundary.
if (PHP_SAPI !== 'cli' || getenv('NEXORA_LAB_HTTP') !== '6-B4' || getenv('NEXORA_OFFLINE_FINANCIAL_TEST')) {
    exit(1);
}
require_once __DIR__.'/../scripts/lib/B4Supervision.php';
B4Supervision::assertRunning('local-http-php');
$root = realpath($argv[1] ?? '');
if (! $root || ! is_file($root.'/profile.private.json')) {
    exit(1);
}
require $root.'/backend/vendor/autoload.php';
$app = require $root.'/backend/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$input = json_decode(stream_get_contents(STDIN, 1500000), true, 32, JSON_THROW_ON_ERROR);
if (! in_array($input['method'] ?? '', ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], true)
    || ! preg_match('~\A/(?:api/|sanctum/|up(?:\?|$))~', $input['url'] ?? '')
    || preg_match('/[\x00-\x20\\\\]/', $input['url'])) {
    exit(1);
}
$headers = $input['headers'];
$profile = json_decode(file_get_contents($root.'/profile.private.json'), true, 32, JSON_THROW_ON_ERROR);
if (($headers['host'] ?? '') !== '127.0.0.1:'.$profile['network']['port']) {
    exit(1);
}
$server = ['HTTPS' => 'on', 'SERVER_PORT' => $profile['network']['port'], 'REMOTE_ADDR' => '127.0.0.1'];
foreach ($headers as $name => $value) {
    if (! is_string($value) || preg_match('/[\r\n]/', $value)) {
        exit(1);
    }
    $name = strtoupper(str_replace('-', '_', $name));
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
$request = Request::create('https://'.$headers['host'].$input['url'], $input['method'], [], $cookies, [], $server, $body);
$app->instance('request', $request);
$kernel->bootstrap();
RuntimeCommercialGuard::check();
$response = $kernel->handle($request);
$publicHeaders = $response->headers->all();
unset($publicHeaders['connection'], $publicHeaders['transfer-encoding'], $publicHeaders['content-length']);
$publicHeaders['set-cookie'] = array_map('strval', $response->headers->getCookies());
echo json_encode(['status' => $response->getStatusCode(), 'headers' => $publicHeaders, 'body' => base64_encode($response->getContent())], JSON_THROW_ON_ERROR);
$kernel->terminate($request, $response);
