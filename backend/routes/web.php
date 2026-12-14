<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json(['product' => 'Nexora POS', 'api' => '/api/v1', 'frontend' => config('nexora.frontend_url')]);
});

Route::get('/__nexora_backend', function () {
    abort_unless(app()->environment('local'), 404);

    return response()->json(['application' => 'nexora-pos', 'kind' => 'laravel-development',
        'workspace' => hash('sha256', strtolower(str_replace('\\', '/', realpath(base_path()))))])->header('Cache-Control', 'no-store');
});
