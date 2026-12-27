<?php

use App\Http\Middleware\CloudRequestForgery;
use Illuminate\Config\Repository;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;

// Exact Cloud middleware, no kernel, SQL connection, business operation or
// security override. Fetch Metadata and token validation remain unchanged.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = realpath(__DIR__.'/..');
require $root.'/backend/vendor/autoload.php';
$app = new Application($root.'/backend');
$app->instance('env', 'testing');
$app->instance('config', new Repository(['session' => ['lifetime' => 30, 'domain' => null, 'secure' => true, 'same_site' => 'strict', 'partitioned' => false]]));
$middleware = new CloudRequestForgery($app, new Encrypter(random_bytes(32), 'AES-256-CBC'));
$cases = [
    ['name' => 'cross-site without token rejected', 'fetch' => 'cross-site', 'token' => false, 'expected' => 419],
    ['name' => 'non-browser without metadata or token rejected', 'fetch' => null, 'token' => false, 'expected' => 419],
    ['name' => 'same-origin browser metadata accepted', 'fetch' => 'same-origin', 'token' => false, 'expected' => 200],
    ['name' => 'valid session token accepted', 'fetch' => null, 'token' => true, 'expected' => 200],
];
$results = [];
foreach ($cases as $case) {
    $session = new Store('b4-csrf', new ArraySessionHandler(30));
    $session->start();
    $request = Request::create('https://127.0.0.1/api/v1/cloud/laboratory', 'POST');
    $request->setLaravelSession($session);
    if ($case['fetch'] !== null) {
        $request->headers->set('Sec-Fetch-Site', $case['fetch']);
    }
    if ($case['token']) {
        $request->headers->set('X-CSRF-TOKEN', $session->token());
    }
    try {
        $status = $middleware->handle($request, fn () => new Response('ok'))->getStatusCode();
    } catch (TokenMismatchException) {
        $status = 419;
    }
    if ($status !== $case['expected']) {
        throw new RuntimeException('CSRF invariant failed: '.$case['name']);
    }
    $results[] = ['case' => $case['name'], 'status' => $status, 'passed' => true];
}
$result = ['passed' => true, 'database_access' => false, 'production_middleware_modified' => false, 'cases' => $results];
file_put_contents($root.'/.runtime/b4-final-20261226/csrf-directed-result.json', json_encode($result, JSON_PRETTY_PRINT));
echo json_encode($result);
