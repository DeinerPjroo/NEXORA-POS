<?php

use App\Http\Controllers\CaptureDeviceController;
use App\Http\Controllers\CaptureQrController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Independent, narrowly scoped token authorization; no employee cookie or Cloud guard.
Route::prefix('v1/capture-public')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->group(function () {
    Route::post('pair/{selector}', [CaptureDeviceController::class, 'pair'])->whereUuid('selector')->middleware('throttle:20,1');
    Route::get('device/realtime', [\App\Http\Controllers\CaptureDeviceRealtimeController::class, 'show'])->middleware('throttle:120,1');
    Route::post('device/broadcast-auth', [\App\Http\Controllers\CaptureDeviceRealtimeController::class, 'authorize'])->middleware('throttle:120,1');
    Route::get('device/queue', [CaptureDeviceController::class, 'queue'])->middleware('throttle:600,1');
    Route::post('device/requests/{publicId}/evidence', [CaptureDeviceController::class, 'upload'])->whereUuid('publicId')->middleware('throttle:30,1');
    Route::post('{selector}/status', [CaptureQrController::class, 'status'])->whereUuid('selector')->middleware('throttle:120,1');
    Route::post('{selector}/evidence', [CaptureQrController::class, 'upload'])->whereUuid('selector')->middleware('throttle:20,1');
});
