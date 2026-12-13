<?php

namespace App\Http\Controllers;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Sales\CaptureDeviceService;
use App\Models\PaymentCaptureDevice;
use App\Models\PaymentCapturePairing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;

final class CaptureDeviceController extends Controller
{
    public const COOKIE = 'nexora_capture_device';

    public const COOKIE_PATH = '/api/v1/capture-public/device';

    public function index(Request $request, CaptureDeviceService $service)
    {
        $data = $request->validate(['cash_session_id' => ['required', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json($service->devices($request->user(), $data['cash_session_id'], $data['page'] ?? 1))->header('Cache-Control', 'private, no-store');
    }

    public function pairing(Request $request, CaptureDeviceService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'cash_session_id' => ['required', 'integer', 'min:1'], 'lease_minutes' => ['required', 'integer', 'min:15', 'max:1440']]);

        return response()->json(['data' => $service->pairing($request->user(), $data)], 201)->header('Cache-Control', 'private, no-store');
    }

    public function revoke(Request $request, PaymentCaptureDevice $captureDevice, CaptureDeviceService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $service->revoke($request->user(), $captureDevice, $data);

        return response()->json(['data' => ['status' => 'revoked']])->header('Cache-Control', 'private, no-store');
    }

    public function pairingStatus(Request $request, PaymentCapturePairing $capturePairing)
    {
        $this->ownsPairing($request, $capturePairing);

        return response()->json(['data' => $this->pairingData($capturePairing)])->header('Cache-Control', 'private, no-store');
    }

    public function cancelPairing(Request $request, PaymentCapturePairing $capturePairing)
    {
        $this->ownsPairing($request, $capturePairing);
        $data = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $pairing = app(IdempotentOperation::class)->run($request->user(), 'payment.capture.device.pairing.revoke.'.$capturePairing->id, $data, PaymentCapturePairing::class, function () use ($request, $capturePairing) {
            $pairing = PaymentCapturePairing::lockForUpdate()->findOrFail($capturePairing->id);
            if (! $pairing->consumed_at && ! $pairing->revoked_at) {
                $pairing->revoked_at = now();
                $pairing->save();
                Audit::record('payment.capture.device.pairing.revoked', 'Se revoco un QR de vinculacion sin alterar telefonos ya vinculados.', $request->user(), ['pairing_id' => $pairing->id]);
            }

            return $pairing;
        });

        return response()->json(['data' => $this->pairingData($pairing)])->header('Cache-Control', 'private, no-store');
    }

    private function ownsPairing(Request $request, PaymentCapturePairing $pairing): void
    {
        Gate::forUser($request->user())->authorize('sales.collect');
        Gate::forUser($request->user())->authorize('payments.evidence.upload');
        abort_unless($pairing->created_by === $request->user()->id || $request->user()->hasPermission('payments.evidence.view'), 403);
    }

    private function pairingData(PaymentCapturePairing $pairing): array
    {
        return ['paired' => $pairing->consumed_at !== null, 'revoked' => $pairing->revoked_at !== null, 'expires_at' => $pairing->expires_at, 'device' => $pairing->device_id ? PaymentCaptureDevice::findOrFail($pairing->device_id)->only('id', 'name', 'cash_session_id', 'expires_at') : null];
    }

    public function pair(Request $request, string $selector, CaptureDeviceService $service)
    {
        $data = $request->validate(['secret' => ['required', 'string', 'size:64', 'regex:/\A[a-f0-9]+\z/'], 'idempotency_key' => ['required', 'uuid'], 'name' => ['required', 'string', 'min:2', 'max:60']]);
        $result = $service->pair($selector, $data['secret'], ['idempotency_key' => $data['idempotency_key'], 'name' => $data['name']]);
        $minutes = max(1, intdiv($result['device']->expires_at->getTimestamp() - now()->getTimestamp() + 59, 60));
        $cookie = cookie(self::COOKIE, Crypt::encryptString($result['credential']), $minutes, self::COOKIE_PATH, null, ! app()->environment('local', 'testing') || $request->isSecure(), true, false, 'strict');

        return response()->json(['data' => $result['device']->only('name', 'expires_at')], 201)->header('Cache-Control', 'private, no-store')->withCookie($cookie);
    }

    public function queue(Request $request, CaptureDeviceService $service)
    {
        $data = $request->validate(['after' => ['sometimes', 'integer', 'min:0']]);
        $result = $service->withDevice($request->cookie(self::COOKIE), fn ($actor, $device) => $service->queue($actor, $device, (int) ($data['after'] ?? 0)));

        return response()->json(['data' => $result])->header('Cache-Control', 'private, no-store');
    }

    public function upload(Request $request, string $publicId, CaptureDeviceService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'image' => ['required', 'file']]);
        $service->withDevice($request->cookie(self::COOKIE), fn ($actor, $device) => $service->receive($actor, $device, $publicId, $request->file('image'), ['idempotency_key' => $data['idempotency_key']]));

        return response()->json(['data' => ['status' => 'received']],201)->header('Cache-Control','private, no-store');
    }
}
