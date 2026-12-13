<?php

use App\Http\Controllers\CaptureQrController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Independent, narrowly scoped token authorization; no employee cookie or Cloud guard.
Route::prefix('v1/capture-public')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->group(function () {
    Route::post('{selector}/status', [CaptureQrController::class, 'status'])->whereUuid('selector')->middleware('throttle:120,1');
    Route::post('{selector}/evidence', [CaptureQrController::class, 'upload'])->whereUuid('selector')->middleware('throttle:20,1');
});
