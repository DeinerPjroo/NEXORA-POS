<?php

namespace App\Http\Controllers;

use App\Domains\Sales\CaptureQrService;
use App\Models\PaymentCapture;
use Illuminate\Http\Request;

final class CaptureQrController extends Controller
{
    public function issue(Request $request, PaymentCapture $paymentCapture, CaptureQrService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid']]);

        return response()->json(['data' => $service->issue($request->user(), $paymentCapture, $data)], 201)->header('Cache-Control', 'private, no-store');
    }

    public function revoke(Request $request, PaymentCapture $paymentCapture, CaptureQrService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $service->revoke($request->user(), $paymentCapture, $data);

        return response()->json(['data' => ['status' => 'revoked']])->header('Cache-Control', 'private, no-store');
    }

    public function status(Request $request, string $selector, CaptureQrService $service)
    {
        $data = $request->validate(['secret' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]+\z/']]);
        $result = $service->publicOperation($selector, $data['secret'], fn ($actor, $capture, $token) => ['status' => $token->consumed_at ? 'received' : 'awaiting', 'expires_at' => $token->expires_at->toISOString()]);

        return response()->json(['data' => $result])->header('Cache-Control', 'private, no-store');
    }

    public function upload(Request $request, string $selector, CaptureQrService $service)
    {
        $data = $request->validate(['secret' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]+\z/'], 'idempotency_key' => ['required', 'uuid'], 'image' => ['required', 'file']]);
        $result = $service->publicOperation($selector, $data['secret'], fn ($actor, $capture, $token) => $service->receive($actor, $capture, $token, $request->file('image'), ['idempotency_key' => $data['idempotency_key']]));

        return response()->json(['data' => $result], 201)->header('Cache-Control', 'private, no-store');
    }
}
