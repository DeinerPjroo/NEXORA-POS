<?php

use App\Domains\Cloud\CommercialWebsite;
use App\Http\Controllers\CommercialPageController;
use App\Http\Controllers\PublicWebsiteController;
use App\Http\Middleware\CommercialPublicSafety;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/robots.txt', [PublicWebsiteController::class, 'robots'])->middleware(CommercialPublicSafety::class);
Route::get('/sitemap.xml', [PublicWebsiteController::class, 'sitemap'])->middleware(CommercialPublicSafety::class);

Route::get('/comercial', [CommercialPageController::class, 'page'])->middleware([CommercialPublicSafety::class, 'throttle:commercial-read']);
Route::get('/assets/{file}', [CommercialPageController::class, 'asset'])->where('file', '[a-zA-Z0-9_.-]+');
Route::get('/nexora.svg', fn () => response()->file(base_path('../frontend/public/nexora.svg')));
Route::get('/', function (Request $request) {
    if (app()->environment('production')) {
        return app(CommercialPageController::class)->page($request, app(CommercialWebsite::class));
    }

    return response()->json(['product' => 'Nexora POS', 'api' => '/api/v1', 'frontend' => config('nexora.frontend_url')]);
})->middleware(CommercialPublicSafety::class);

Route::get('/__nexora_backend', function () {
    abort_unless(app()->environment('local'), 404);

    return response()->json(['application' => 'nexora-pos', 'kind' => 'laravel-development',
        'workspace' => hash('sha256', strtolower(str_replace('\\', '/', realpath(base_path()))))])->header('Cache-Control', 'no-store');
});

Route::fallback(function (Request $request) {
    if (! app()->environment('production') || $request->is('api/*', 'assets/*') || $request->expectsJson()) {
        return response('', 404);
    }

    return app(CommercialPageController::class)->page($request, app(CommercialWebsite::class));
})->middleware(CommercialPublicSafety::class);
