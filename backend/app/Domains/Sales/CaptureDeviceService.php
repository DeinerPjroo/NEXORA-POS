<?php

namespace App\Domains\Sales;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Cloud\CompanyAccess;
use App\Domains\Development\HistoricalSimulation;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Tenancy\BranchAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\CashSession;
use App\Models\PaymentCapture;
use App\Models\PaymentCaptureDevice;
use App\Models\PaymentCapturePairing;
use App\Models\Tenant;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class CaptureDeviceService
{
    public const CONTEXT = ['tenant_id', 'created_by', 'actor_mfa_version', 'branch_id', 'cash_session_id', 'currency', 'session_fingerprint'];

    public function pairing(User $actor, array $data): array
    {
        Gate::forUser($actor)->authorize('sales.collect');
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        $base = CapturePublicUrl::base();
        $pairing = app(IdempotentOperation::class)->run($actor, 'payment.capture.device.pairing', $data, PaymentCapturePairing::class, function ($data) use ($actor) {
            CloudPaymentCapabilities::assertChange($actor->tenant_id, 'capture_devices');
            CloudPaymentCapabilities::assertChange($actor->tenant_id, 'evidence');
            abort_unless(isset($data['lease_minutes']) && is_int($data['lease_minutes']) && $data['lease_minutes'] >= 15 && $data['lease_minutes'] <= 1440, 422, 'Elige una vigencia de seguridad entre15 y1440minutos.');
            $cash = CashSession::lockForUpdate()->findOrFail($data['cash_session_id']);
            abort_unless($cash->status === 'open' && $actor->canAccessBranch($cash->branch_id), 409, 'Selecciona una caja abierta autorizada.');
            $license = CloudLicense::forCompany($actor->tenant_id);
            $context = ['tenant_id' => $actor->tenant_id, 'created_by' => $actor->id, 'actor_mfa_version' => $actor->mfa_version, 'branch_id' => $cash->branch_id, 'cash_session_id' => $cash->id, 'currency' => $cash->currency, 'session_fingerprint' => request()->hasSession() && config('session.driver') === 'database' ? hash_hmac('sha256', request()->session()->getId(), config('app.key')) : null];
            app(CaptureAuthorization::class)->user($context);
            $authorization = ['mode' => $license['mode'], 'limit' => $license['terms']['limits']['payment_capture_device'] ?? null];
            $this->capacity($actor->tenant_id, $authorization);
            $secret = bin2hex(random_bytes(32));
            unset($context['tenant_id']);
            $pairing = PaymentCapturePairing::create([...$context, 'public_id' => (string) Str::uuid(), 'secret' => $secret, 'secret_hash' => hash('sha256', $secret), 'lease_minutes' => $data['lease_minutes'], 'commercial_context' => $authorization, 'expires_at' => now()->addSeconds(max(60, min(900, (int) config('payments.qr_lifetime_seconds'))))]);
            Audit::record('payment.capture.device.pairing', 'Se preparo un vinculo temporal de telefono para una caja.', $actor, ['pairing_id' => $pairing->id, 'cash_session_id' => $cash->id]);

            return $pairing;
        });
        abort_unless(! $pairing->revoked_at && ! $pairing->consumed_at && now()->lt($pairing->expires_at), 409, 'El vinculo ya termino. Genera otro.');
        $url = $base.'/vincular-captura/'.$pairing->public_id.'#'.$pairing->secret;

        return ['pairing_id' => $pairing->id, 'url' => $url, 'svg' => (new Writer(new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd)))->writeString($url), 'expires_at' => $pairing->expires_at->toISOString()];
    }

    public function pair(string $selector, string $secret, array $data): array
    {
        $pairing = PaymentCapturePairing::withoutGlobalScopes()->where('public_id', $selector)->first();
        abort_unless($pairing && hash_equals($pairing->secret_hash, hash('sha256', $secret)), 404, 'El vinculo no esta disponible.');

        return app(TenantContext::class)->run($pairing->tenant_id, function () use ($pairing, $data) {
            return DB::transaction(function () use ($pairing, $data) {
                Tenant::whereKey($pairing->tenant_id)->lockForUpdate()->firstOrFail();
                CompanyAccess::assertWritable($pairing->tenant_id);
                $pairing = PaymentCapturePairing::lockForUpdate()->findOrFail($pairing->id);
                $actor = app(CaptureAuthorization::class)->user($pairing->only(self::CONTEXT));

                return app(BranchAccess::class)->run($actor, function () use ($actor, $pairing, $data) {
                    abort_if($pairing->revoked_at, 409, 'El vinculo fue revocado.');
                    if ($pairing->consumed_at) {
                        abort_unless($pairing->pair_key === $data['idempotency_key'] && $pairing->device_name === $data['name'], 409, 'Este vinculo ya fue utilizado.');
                        $device = PaymentCaptureDevice::findOrFail($pairing->device_id);
                        $this->authorize($device);

                        return ['device' => $device, 'credential' => $device->public_id.'.'.$pairing->device_secret];
                    }
                    abort_unless(now()->lt($pairing->expires_at), 409, 'El QR de vinculacion vencio.');
                    $this->capacity($pairing->tenant_id, $pairing->commercial_context);
                    $secret = bin2hex(random_bytes(32));
                    $context = $pairing->only(self::CONTEXT);
                    unset($context['tenant_id']);
                    $device = PaymentCaptureDevice::create([...$context, 'public_id' => (string) Str::uuid(), 'secret_hash' => hash('sha256', $secret), 'name' => $data['name'], 'expires_at' => now()->addMinutes($pairing->lease_minutes)]);
                    $pairing->forceFill(['consumed_at' => now(), 'device_id' => $device->id, 'device_secret' => $secret, 'device_name' => $data['name'], 'pair_key' => $data['idempotency_key']])->save();
                    Audit::record('payment.capture.device.paired', 'Se vinculo un telefono solo para recibir solicitudes de fotografia.', $actor, ['device_id' => $device->id, 'cash_session_id' => $device->cash_session_id, 'name' => $device->name]);

                    return ['device' => $device, 'credential' => $device->public_id.'.'.$secret];
                });
            });
        });
    }

    public function withDevice(?string $cookie, callable $callback): mixed
    {
        try {
            $value = Crypt::decryptString($cookie ?? '');
        } catch (\Throwable) {
            abort(401, 'Vuelve a vincular este telefono.');
        }
        $parts = explode('.', $value, 2);
        abort_unless(count($parts) === 2, 401);
        $device = PaymentCaptureDevice::withoutGlobalScopes()->where('public_id', $parts[0])->first();
        abort_unless($device && hash_equals($device->secret_hash, hash('sha256', $parts[1])), 401, 'Vuelve a vincular este telefono.');

        return app(TenantContext::class)->run($device->tenant_id, function () use ($device, $callback) {
            $actor = $this->authorize($device);
            $rate = 'capture-device:'.$device->id;
            abort_if(RateLimiter::tooManyAttempts($rate, 120), 429);
            RateLimiter::hit($rate, 60);

            return app(BranchAccess::class)->run($actor, fn () => $callback($actor, $device));
        });
    }

    public function authorize(PaymentCaptureDevice $device): User
    {
        abort_unless(! $device->revoked_at && now()->lt($device->expires_at), 401, 'El vinculo de este telefono termino.');

        return app(CaptureAuthorization::class)->user($device->only(self::CONTEXT));
    }

    public function devices(User $actor, int $cashSessionId, int $page = 1): array
    {
        Gate::forUser($actor)->authorize('sales.collect');
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        CashSession::findOrFail($cashSessionId);
        $rows = PaymentCaptureDevice::where('cash_session_id', $cashSessionId)->when(! $actor->hasPermission('payments.evidence.view'), fn ($q) => $q->where('created_by', $actor->id))->latest('id')->paginate(20, ['*'], 'page', $page);
        $rows->through(function ($device) {
            $active = $this->isActive($device);

            return [...$device->only('id', 'public_id', 'name', 'cash_session_id', 'expires_at', 'revoked_at'), 'active' => $active];
        });

        return ['data' => $rows->items(), 'meta' => ['current_page' => $page, 'last_page' => $rows->lastPage(), 'total' => $rows->total(), 'per_page' => 20, 'from' => $rows->firstItem(), 'to' => $rows->lastItem()]];
    }

    public function revoke(User $actor, PaymentCaptureDevice $device, array $data): PaymentCaptureDevice
    {
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        abort_unless($device->created_by === $actor->id || $actor->hasPermission('payments.evidence.view'), 403);

        return app(IdempotentOperation::class)->run($actor, 'payment.capture.device.revoke.'.$device->id, $data, PaymentCaptureDevice::class, function () use ($actor, $device) {
            $device = PaymentCaptureDevice::lockForUpdate()->findOrFail($device->id);
            if (! $device->revoked_at) {
                $device->revoked_at = now();
                $device->save();
                Audit::record('payment.capture.device.revoked', 'Se revoco un telefono sin borrar comprobantes.', $actor, ['device_id' => $device->id]);
            }

            return $device;
        });
    }

    public function queue(User $actor, PaymentCaptureDevice $device, int $after = 0): array
    {
        $query = PaymentCapture::where('capture_device_id', $device->id)->where('status', 'awaiting')->where('expires_at', '>', now())->where('id', '>', $after)->orderBy('id');
        $rows = $query->limit(21)->get();
        $more = $rows->count() > 20;
        $rows = $rows->take(20);

        return ['device' => $device->only('name', 'expires_at'), 'requests' => $rows->map(fn ($capture) => $capture->only('public_id', 'amount', 'currency', 'created_at', 'expires_at'))->values(), 'next_cursor' => $more ? $rows->last()->id : null];
    }

    public function receive(User $actor, PaymentCaptureDevice $device, string $publicId, UploadedFile $file, array $data): void
    {
        $capture = PaymentCapture::where('public_id', $publicId)->where('capture_device_id', $device->id)->firstOrFail();
        $authorizer = app(CaptureAuthorization::class)->user($capture->only(self::CONTEXT));
        app(PaymentEvidenceService::class)->upload($authorizer, $capture, $file, $data, null, $device);
    }

    public static function activeCount(int $tenant): int
    {
        if (HistoricalSimulation::requiresCommercialClock()) {
            return HistoricalSimulation::commercial($tenant, fn () => self::activeCount($tenant));
        }

        return app(TenantContext::class)->run($tenant, function () use ($tenant) {
            $count = 0;
            foreach (PaymentCaptureDevice::withoutGlobalScopes()->where('tenant_id', $tenant)->whereNull('revoked_at')->where('expires_at', '>', now())->lazyById(100) as $device) {
                if (app(self::class)->isActive($device)) {
                    $count++;
                }
            }

            return $count;
        });
    }

    private function isActive(PaymentCaptureDevice $device): bool
    {
        try {
            $this->authorize($device);

            return true;
        } catch (AuthorizationException|ModelNotFoundException) {
            return false;
        } catch (HttpExceptionInterface $failure) {
            if ($failure->getStatusCode() === 423) {
                return true;
            }if (in_array($failure->getStatusCode(), [401, 403, 404, 409], true)) {
                return false;
            }throw $failure;
        }
    }

    private function capacity(int $tenant, array $authorization): void
    {
        if ($authorization['mode'] === 'legacy') {
            return;
        }
        $limit = $authorization['limit'] ?? ['configured' => false];
        abort_unless($limit['configured'], 409, 'El cupo de telefonos Capture no esta definido.');
        abort_if(! $limit['unlimited'] && self::activeCount($tenant) >= $limit['limit'], 409, 'Se alcanzo el cupo de telefonos Capture vigentes.');
    }
}
