<?php

namespace App\Domains\Sales;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Tenancy\BranchAccess;
use App\Domains\Tenancy\TenantContext;
use App\Models\PaymentCapture;
use App\Models\PaymentCaptureToken;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class CaptureQrService
{
    public function issue(User $actor, PaymentCapture $capture, array $data): array
    {
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        Gate::forUser($actor)->authorize('sales.collect');
        abort_unless($capture->created_by === $actor->id || $actor->hasPermission('payments.evidence.view'), 403);
        $base = CapturePublicUrl::base();
        $token = app(IdempotentOperation::class)->run($actor, 'payment.capture.qr.'.$capture->id, $data, PaymentCaptureToken::class, function () use ($actor, $capture) {
            $capture = PaymentCapture::lockForUpdate()->findOrFail($capture->id);
            abort_unless($capture->channel === 'qr' && $capture->status === 'awaiting' && now()->lt($capture->expires_at), 409, 'Esta captura ya termino o vencio.');
            abort_unless(in_array('capture_qr', $capture->commercial_context['allowed_payment_capabilities'] ?? [], true), 403);
            $this->assertAuthorizer($capture);
            PaymentCaptureToken::where('capture_id', $capture->id)->whereNull('revoked_at')->whereNull('consumed_at')->update(['revoked_at' => now()]);
            $secret = bin2hex(random_bytes(32));
            $token = PaymentCaptureToken::create(['capture_id' => $capture->id, 'branch_id' => $capture->branch_id, 'public_id' => (string) Str::uuid(), 'secret' => $secret, 'secret_hash' => hash('sha256', $secret), 'expires_at' => now()->addSeconds(max(60, min(900, (int) config('payments.qr_lifetime_seconds', 300))))->min($capture->expires_at)]);
            Audit::record('payment.capture.qr.issued', 'Se autorizo un QR temporal limitado a una fotografia.', $actor, ['capture_id' => $capture->id, 'token_id' => $token->id]);

            return $token;
        });
        abort_unless(! $token->revoked_at && ! $token->consumed_at && now()->lt($token->expires_at), 409, 'El QR ya vencio o se utilizo. Genera uno nuevo.');
        $url = $base.'/capturar/'.$token->public_id.'#'.$token->secret;
        $svg = (new Writer(new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd)))->writeString($url);

        return ['capture_id' => $capture->id, 'token_id' => $token->id, 'url' => $url, 'svg' => $svg, 'expires_at' => $token->expires_at->toISOString()];
    }

    public function revoke(User $actor, PaymentCapture $capture, array $data): PaymentCapture
    {
        Gate::forUser($actor)->authorize('payments.evidence.upload');
        abort_unless($capture->created_by === $actor->id || $actor->hasPermission('payments.evidence.view'), 403);

        return app(IdempotentOperation::class)->run($actor, 'payment.capture.qr.revoke.'.$capture->id, $data, PaymentCapture::class, function () use ($actor, $capture) {
            PaymentCaptureToken::where('capture_id', $capture->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            Audit::record('payment.capture.qr.revoked', 'Se revocaron los accesos QR de esta captura.', $actor, ['capture_id' => $capture->id]);

            return PaymentCapture::findOrFail($capture->id);
        });
    }

    // Public callers never obtain a business session or a current Auth user.
    public function publicOperation(string $selector, string $secret, callable $callback): mixed
    {
        $token = PaymentCaptureToken::withoutGlobalScopes()->where('public_id', $selector)->first();
        abort_unless($token && hash_equals($token->secret_hash, hash('sha256', $secret)), 404, 'El enlace no esta disponible.');

        return app(TenantContext::class)->run($token->tenant_id, function () use ($token, $callback) {
            $capture = PaymentCapture::withoutGlobalScopes()->where('tenant_id', $token->tenant_id)->findOrFail($token->capture_id);
            $actor = $this->assertAuthorizer($capture);

            return app(BranchAccess::class)->run($actor, function () use ($actor, $capture, $token, $callback) {
                abort_if($token->revoked_at, 409, 'El QR fue revocado. Solicita otro en caja.');
                abort_unless($token->consumed_at || (now()->lt($token->expires_at) && now()->lt($capture->expires_at) && $capture->status === 'awaiting'), 409, 'El QR vencio o la solicitud termino.');

                return $callback($actor, $capture, $token);
            });
        });
    }

    public function receive(User $actor, PaymentCapture $capture, PaymentCaptureToken $token, UploadedFile $file, array $data): array
    {
        if ($token->consumed_at) {
            abort_unless($token->upload_key === $data['idempotency_key'] && hash_equals($token->file_sha256, hash_file('sha256', $file->getRealPath())), 409, 'Este QR ya recibio una fotografia.');

            return ['status' => 'received']; // Exact retry acknowledges only; never exposes the image.
        }
        app(PaymentEvidenceService::class)->upload($actor, $capture, $file, $data, $token);

        return ['status' => 'received'];
    }

    public function assertAuthorizer(PaymentCapture $capture): User
    {
        return app(CaptureAuthorization::class)->user($capture->only('tenant_id', 'created_by', 'actor_mfa_version', 'branch_id', 'cash_session_id', 'currency', 'session_fingerprint'));
    }
}
