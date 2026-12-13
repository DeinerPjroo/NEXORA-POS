<?php

namespace App\Http\Controllers;

use App\Domains\Sales\CaptureDeviceRealtime;
use App\Domains\Sales\CaptureDeviceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

final class CaptureDeviceRealtimeController extends Controller
{
    public function show(Request $request, CaptureDeviceService $service)
    {
        $config = $service->withDevice($request->cookie(CaptureDeviceController::COOKIE), fn ($actor, $device) => CaptureDeviceRealtime::configuration($device));

        return response()->json($config)->header('Cache-Control', 'private, no-store');
    }

    public function authorize(Request $request, CaptureDeviceService $service)
    {
        $data = $request->validate(['socket_id' => ['required', 'string', 'regex:/^\\d+\\.\\d+$/', 'max:100'], 'channel_name' => ['required', 'string', 'max:150']]);
        $result = $service->withDevice($request->cookie(CaptureDeviceController::COOKIE), function ($actor, $device) use ($data) {
            $config = CaptureDeviceRealtime::configuration($device);
            abort_unless($config['enabled'], 503);
            abort_unless(hash_equals('private-'.$config['channel'], $data['channel_name']), 403);

            return Broadcast::connection('reverb')->getPusher()->authorizeChannel($data['channel_name'], $data['socket_id']);
        });

        return response()->json(json_decode($result, true, 512, JSON_THROW_ON_ERROR))->header('Cache-Control', 'private, no-store');
    }
}
