<?php

namespace App\Domains\Sales;

use App\Domains\Catalog\SanitizeProductImage;
use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentCapture;
use App\Models\PaymentCaptureDevice;
use App\Models\PaymentCaptureToken;
use App\Models\PaymentEvidence;
use App\Models\PaymentEvidenceLink;
use App\Models\PaymentInstrument;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PaymentEvidenceService
{
    public function start(User $actor, array $data): PaymentCapture
    {
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        Gate::forUser($actor)->authorize('sales.collect');

        return app(IdempotentOperation::class)->run($actor, 'payment.capture.start', $data, PaymentCapture::class, function ($data) use ($actor) {
            CloudPaymentCapabilities::assertChange($actor->tenant_id, 'evidence');
            CloudPaymentCapabilities::assertChange($actor->tenant_id, 'manual_electronic');
            $order = Order::lockForUpdate()->findOrFail($data['order_id']);
            $method = PaymentMethod::lockForUpdate()->findOrFail($data['payment_method_id']);
            abort_unless($order->status !== 'cancelled' && $order->revision === (int) $data['order_revision'], 409, 'El pedido cambio. Actualiza antes de adjuntar.');
            abort_unless($method->kind === 'non_cash' && $method->revision === (int) $data['method_revision'] && PaymentMethodPolicy::available($method, $actor, $order->branch_id, $order->channel), 409, 'El metodo no esta disponible.');
            abort_unless((PaymentMethodPolicy::effective($method)['evidence_requirement'] ?? 'off') !== 'off', 422, 'El metodo no utiliza comprobantes.');
            $channel = $data['capture_channel'] ?? 'operator';
            $policy = PaymentMethodPolicy::effective($method);
            abort_unless(match ($channel) {
                'qr' => $policy['evidence_qr'] ?? false, 'device' => $policy['evidence_device'] ?? false, default => $policy['evidence_upload'] ?? true
            }, 422, 'Esta forma de adjuntar esta desactivada.');
            if ($channel === 'qr') {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'capture_qr');
            }
            $device = null;
            if ($channel === 'device') {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'capture_devices');
                $device = PaymentCaptureDevice::lockForUpdate()->findOrFail($data['capture_device_id'] ?? 0);
                app(CaptureDeviceService::class)->authorize($device);
                abort_unless(($device->created_by === $actor->id || $actor->hasPermission('payments.evidence.view')) && $device->cash_session_id === (int) $data['cash_session_id'] && $device->branch_id === $order->branch_id && $device->currency === $order->currency, 403);
            }
            $contextSale = new Sale(['order_id' => $order->id, 'branch_id' => $order->branch_id, 'currency' => $order->currency]);
            $instrument = PaymentInstrumentSelection::resolve($method, $contextSale, $data);
            $cash = CashSession::lockForUpdate()->findOrFail($data['cash_session_id']);
            abort_unless($cash->status === 'open' && $cash->branch_id === $order->branch_id && $cash->currency === $order->currency, 409, 'Selecciona una caja abierta de la cuenta.');
            $amount = Money::normalize($data['amount']);
            abort_unless(bccomp($amount, '0', 4) > 0, 422, 'El importe debe ser positivo.');
            $sale = $order->sale()->with('payments', 'refunds')->first();
            if ($sale) {
                abort_unless(bccomp($amount, app(SaleBalance::class)->amounts($sale)['balance_due'], 4) <= 0, 409, 'El importe supera el saldo pendiente.');
            }
            $basis = CloudPaymentCapabilities::codes(CloudLicense::forCompany($actor->tenant_id));
            $license = CloudLicense::forCompany($actor->tenant_id);
            $capture = PaymentCapture::create([...($device ? ['capture_device_id' => $device->id] : []), 'channel' => $channel, 'public_id' => (string) Str::uuid(), 'branch_id' => $order->branch_id, 'order_id' => $order->id, 'order_revision' => $order->revision, 'cash_session_id' => $cash->id, 'payment_method_id' => $method->id, 'method_revision' => $method->revision, 'instrument_id' => $data['instrument_id'] ?? null, 'instrument_revision' => $data['instrument_revision'] ?? null, 'created_by' => $actor->id, 'actor_mfa_version' => $actor->mfa_version, 'session_fingerprint' => request()->hasSession() && config('session.driver') === 'database' ? hash_hmac('sha256', request()->session()->getId(), config('app.key')) : null, 'amount' => $amount, 'currency' => $order->currency, 'status' => 'awaiting', 'revision' => 1, 'commercial_context' => ['allowed_payment_capabilities' => $basis, 'storage_authorization' => ['mode' => $license['mode'], 'limit' => $license['terms']['limits']['payment_storage_mb'] ?? null]], 'expires_at' => now()->addSeconds(max(60, min(3600, (int) config('payments.capture_lifetime_seconds'))))]);
            Audit::record('payment.capture.started', 'Se preparo una solicitud de evidencia sin registrar ingresos.', $actor, ['capture_id' => $capture->id, 'order_id' => $order->id]);

            return $capture;
        });
    }

    public function upload(User $actor, PaymentCapture $capture, UploadedFile $file, array $data, ?PaymentCaptureToken $qr = null, ?PaymentCaptureDevice $device = null): PaymentEvidence
    {
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        $capture = PaymentCapture::findOrFail($capture->id);
        abort_unless($capture->created_by === $actor->id || $actor->hasPermission('payments.evidence.view'), 403);
        abort_if($qr && $device, 422);
        $source = $qr ? 'qr' : ($device ? 'device' : 'operator');
        $uploadKey = $data['idempotency_key'];
        if ($device) {
            $data['capture_device_id'] = $device->id;
        }
        if ($qr) {
            $data['capture_qr_id'] = $qr->id;
        }
        $data['file_sha256'] = hash_file('sha256', $file->getRealPath());
        $encoded = $this->image($file);
        $created = null;
        try {
            return app(IdempotentOperation::class)->run($actor, 'payment.capture.upload.'.$capture->id, $data, PaymentEvidence::class, function () use ($actor, $capture, $encoded, &$created, $qr, $device, $source, $uploadKey, $data) {
                $capture = PaymentCapture::lockForUpdate()->findOrFail($capture->id);
                abort_unless($capture->status === 'awaiting' && now()->lt($capture->expires_at), 409, 'La captura termino o vencio. Crea otra solicitud.');
                abort_unless($capture->channel === $source, 409, 'Utiliza el canal autorizado de la captura.');
                if ($qr) {
                    $qr = PaymentCaptureToken::lockForUpdate()->findOrFail($qr->id);
                    abort_unless($qr->capture_id === $capture->id && ! $qr->revoked_at && ! $qr->consumed_at && now()->lt($qr->expires_at), 409, 'El QR ya no esta disponible.');
                    app(CaptureQrService::class)->assertAuthorizer($capture);
                }
                if ($device) {
                    $device = PaymentCaptureDevice::lockForUpdate()->findOrFail($device->id);
                    app(CaptureDeviceService::class)->authorize($device);
                    abort_unless($capture->capture_device_id === $device->id && $capture->cash_session_id === $device->cash_session_id && $capture->branch_id === $device->branch_id, 403);
                }
                $owner = User::findOrFail($capture->created_by);
                abort_unless($owner->is_active && $owner->mfa_version === $capture->actor_mfa_version, 403, 'La autorizacion de captura fue revocada.');
                Gate::forUser($owner)->authorize('sales.collect');
                Gate::forUser($owner)->authorize('payments.evidence.upload');
                abort_unless($owner->canAccessBranch($capture->branch_id), 403);
                $order = Order::findOrFail($capture->order_id);
                $method = PaymentMethod::findOrFail($capture->payment_method_id);
                abort_unless($order->revision === $capture->order_revision && $order->status !== 'cancelled' && $method->is_active && $method->revision === $capture->method_revision && PaymentMethodPolicy::available($method, $owner, $order->branch_id, $order->channel), 409, 'La operacion cambio. Genera otra captura.');
                $cash = CashSession::findOrFail($capture->cash_session_id);
                abort_unless($cash->status === 'open', 409, 'La caja ya cerro.');
                $evidence = $this->store($actor, $capture->branch_id, $encoded, ['capture_id' => $capture->id, 'purpose' => 'payment', 'source' => $source, 'authorized_by' => $capture->created_by, 'uploaded_by' => $qr || $device ? null : $actor->id], $created, $capture->commercial_context['storage_authorization'] ?? null);
                if ($qr) {
                    $qr->consumed_at = now();
                    $qr->upload_key = $uploadKey;
                    $qr->file_sha256 = $data['file_sha256'];
                    $qr->evidence_id = $evidence->id;
                    $qr->save();
                }
                $capture->status = 'received';
                $capture->evidence_id = $evidence->id;
                $capture->revision++;
                $capture->save();
                Audit::record('payment.capture.received', 'Se recibio un comprobante privado sin registrar un pago.', $actor, ['capture_id' => $capture->id, 'evidence_id' => $evidence->id]);

                return $evidence;
            });
        } catch (\Throwable $error) {
            $this->removeUncommitted($created);
            throw $error;
        }
    }

    public function bankQr(User $actor, PaymentInstrument $instrument, UploadedFile $file, array $data): PaymentEvidence
    {
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        Gate::forUser($actor)->authorize('payments.instruments.manage');
        app(SavePaymentInstrument::class)->authorizeScope($actor, $instrument);
        $data['file_sha256'] = hash_file('sha256', $file->getRealPath());
        $encoded = $this->image($file);
        $created = null;
        try {
            return app(IdempotentOperation::class)->run($actor, 'payment.instrument.qr.'.$instrument->id, $data, PaymentEvidence::class, function ($data) use ($actor, $instrument, $encoded, &$created) {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'evidence');
                $instrument = PaymentInstrument::lockForUpdate()->findOrFail($instrument->id);
                abort_unless($instrument->kind === 'receiver' && $instrument->revision === (int) $data['revision'], 409, 'La cuenta cambio o no admite QR bancario.');
                $branch = Branch::findOrFail($data['branch_id']);
                abort_unless($actor->canAccessBranch($branch->id) && $instrument->permitsBranch($branch->id), 403);
                $evidence = $this->store($actor, $branch->id, $encoded, ['instrument_id' => $instrument->id, 'purpose' => 'bank_qr', 'source' => 'operator', 'authorized_by' => $actor->id, 'uploaded_by' => $actor->id], $created);
                $instrument->bank_qr_evidence_id = $evidence->id;
                $instrument->revision++;
                $instrument->save();
                Audit::record('payment.instrument.qr', 'Se adjunto un QR bancario privado proporcionado por el restaurante.', $actor, ['instrument_id' => $instrument->id, 'evidence_id' => $evidence->id]);

                return $evidence;
            });
        } catch (\Throwable $error) {
            $this->removeUncommitted($created);
            throw $error;
        }
    }

    public function compatible(User $actor, Sale $sale, PaymentMethod $method, array $line, array $session): ?PaymentEvidence
    {
        $required = (PaymentMethodPolicy::effective($method)['evidence_requirement'] ?? 'off') === 'required';
        if (! isset($line['evidence_id'])) {
            abort_if($required, 422, 'Este metodo exige comprobante.');

            return null;
        }
        abort_unless($actor->hasPermission('payments.evidence.upload') || $actor->hasPermission('payments.evidence.view'), 403);
        $evidence = PaymentEvidence::findOrFail($line['evidence_id']);
        abort_unless($evidence->purpose === 'payment' && $evidence->capture_id !== null, 422, 'La evidencia no corresponde a un pago.');
        $capture = PaymentCapture::lockForUpdate()->findOrFail($evidence->capture_id);
        $order = Order::findOrFail($sale->order_id);
        abort_unless($capture->status === 'received' && $capture->evidence_id === $evidence->id && $capture->order_id === $sale->order_id && $capture->order_revision === $order->revision && $capture->payment_method_id === $method->id && $capture->method_revision === $method->revision && $capture->cash_session_id === (int) ($session['cash_session_id'] ?? 0) && $capture->currency === $sale->currency && $capture->instrument_id === (isset($line['instrument_id']) ? (int) $line['instrument_id'] : null) && $capture->instrument_revision === (isset($line['instrument_revision']) ? (int) $line['instrument_revision'] : null) && bccomp($capture->amount, $line['amount'], 4) === 0, 409, 'El comprobante pertenece a otra operacion o su contexto cambio.');
        abort_unless(in_array('evidence', $capture->commercial_context['allowed_payment_capabilities'] ?? [], true), 403);
        $this->verifiedBytes($evidence);
        abort_unless($capture->created_by === $actor->id || $actor->hasPermission('payments.evidence.view'), 403);
        abort_if(PaymentEvidenceLink::where('evidence_id', $evidence->id)->exists(), 409, 'El comprobante ya esta aplicado.');

        return $evidence;
    }

    public function verifiedBytes(PaymentEvidence $evidence): string
    {
        $disk = Storage::disk('payment_evidence');
        abort_unless($disk->exists($evidence->stored_path), 409, 'El comprobante no esta disponible.');
        $bytes = $disk->get($evidence->stored_path);
        abort_unless(strlen($bytes) === $evidence->byte_size && hash_equals($evidence->sha256, hash('sha256', $bytes)), 409, 'No se pudo verificar la integridad del comprobante.');

        return $bytes;
    }

    public function link(User $actor, Payment $payment, PaymentEvidence $evidence): void
    {
        PaymentEvidenceLink::create(['evidence_id' => $evidence->id, 'payment_id' => $payment->id, 'actor_id' => $actor->id, 'created_at' => now()]);
        $capture = PaymentCapture::findOrFail($evidence->capture_id);
        $capture->status = 'applied';
        $capture->revision++;
        $capture->save();
        Audit::record('payment.evidence.applied', 'Se asocio evidencia privada al pago sin duplicar importes.', $actor, ['capture_id' => $capture->id, 'evidence_id' => $evidence->id, 'payment_id' => $payment->id]);
    }

    public function image(UploadedFile $file): array
    {
        $mime = $file->getMimeType();
        $info = @getimagesize($file->getRealPath());
        $max = max(128, min(10240, (int) config('payments.evidence_max_kb'))) * 1024;
        if (! $file->isValid() || $file->getSize() > $max || ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) || ! $info || (int) config('payments.evidence_max_pixels') < $info[0] * $info[1] || ($info['mime'] ?? null) !== $mime) {
            throw ValidationException::withMessages(['image' => 'Usa una imagen JPEG, PNG o WebP valida, dentro del tamano permitido.']);
        }
        $encoded = app(SanitizeProductImage::class)->encode($file, (int) config('payments.evidence_max_edge'));
        $size = getimagesizefromstring($encoded['bytes']);

        return [...$encoded, 'width' => $size[0], 'height' => $size[1]];
    }

    private function store(User $actor, int $branch, array $image, array $fields, ?string &$created, ?array $authorization = null): PaymentEvidence
    {
        $license = $authorization ?? CloudLicense::forCompany($actor->tenant_id);
        $bytes = strlen($image['bytes']);
        if ($license['mode'] !== 'legacy') {
            $limit = $authorization !== null ? ($authorization['limit'] ?? ['configured' => false]) : ($license['terms']['limits']['payment_storage_mb'] ?? ['configured' => false]);
            abort_unless($limit['configured'], 409, 'El cupo de almacenamiento no esta definido.');
            $used = (int) DB::table('payment_evidence')->where('tenant_id', $actor->tenant_id)->sum('byte_size');
            abort_if(! $limit['unlimited'] && $used + $bytes > $limit['limit'] * 1048576, 409, 'El cupo de comprobantes esta completo.');
        }
        $path = $actor->tenant_id.'/'.Str::uuid().'.'.$image['extension'];
        abort_if(Storage::disk('payment_evidence')->exists($path), 409);
        Storage::disk('payment_evidence')->put($path, $image['bytes']);
        $created = $path;

        return PaymentEvidence::create([...$fields, 'branch_id' => $branch, 'stored_path' => $path, 'mime' => $image['mime'], 'byte_size' => $bytes, 'width' => $image['width'], 'height' => $image['height'], 'sha256' => hash('sha256', $image['bytes']), 'created_at' => now()]);
    }

    private function removeUncommitted(?string $path): void
    {
        if (! $path) {
            return;
        }try {
            if (! PaymentEvidence::where('stored_path', $path)->exists()) {
                Storage::disk('payment_evidence')->delete($path);
            }
        } catch (\Throwable) {/* Preserve unknown files for authorized reconciliation; never delete possibly committed evidence. */
        }
    }
}
