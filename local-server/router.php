<?php

// PHP development server, private loopback only. Public site is served by supervisor.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/up' && ! str_starts_with($path, '/api/') && ! str_starts_with($path, '/sanctum/')) {
    http_response_code(404);
    exit;
}
require getcwd().'/public/index.php';
