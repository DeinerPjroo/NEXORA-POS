<?php

namespace App\Http\Controllers;

use App\Domains\Identity\Audit;
use App\Domains\Operations\BackupArchive;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Domains\Sales\PaymentEvidenceService;
use App\Models\Branch;
use App\Models\PaymentCapture;
use App\Models\PaymentEvidence;
use App\Models\PaymentInstrument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PaymentEvidenceController extends Controller
{
    public function export(Request $request, BackupArchive $archive, PaymentEvidenceService $service)
    {
        Gate::authorize('payments.evidence.view');
        Gate::authorize('payments.reports.view');
        Gate::authorize('payments.reports.export');
        $data = $request->validate(['evidence_ids' => ['required', 'array', 'min:1', 'max:20'], 'evidence_ids.*' => ['required', 'integer', 'min:1', 'distinct'], 'password' => ['required', 'string', 'min:32', 'max:256'], 'reason' => ['required', 'string', 'min:3', 'max:500'], 'tenant_id' => ['prohibited'], 'branch_id' => ['prohibited']]);
        $evidence = PaymentEvidence::whereIn('id', $data['evidence_ids'])->orderBy('id')->get();
        abort_unless($evidence->count() === count($data['evidence_ids']), 404);
        abort_if($evidence->sum('byte_size') > 25 * 1024 * 1024, 422, 'La seleccion supera 25 MiB. Exporta menos comprobantes.');
        $files = [];
        foreach ($evidence as $entry) {
            $extension = match ($entry->mime) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => abort(409)
            };
            $files['payment-evidence/'.$entry->id.'.'.$extension] = $service->verifiedBytes($entry);
        }
        $bytes = $archive->evidenceBytes($files, $data['password']);
        Audit::record('payment.evidence.export_prepared', 'Se preparo una copia cifrada; no confirma descarga ni elimina originales.', $request->user(), ['evidence_ids' => $evidence->modelKeys(), 'reason' => $data['reason'], 'count' => $evidence->count()]);

        return response()->json(['data' => ['file_name' => 'nexora-comprobantes.zip', 'archive_base64' => base64_encode($bytes), 'sha256' => hash('sha256', $bytes), 'count' => $evidence->count(), 'retention' => 'preserved_no_automatic_deletion']])->header('Cache-Control', 'private, no-store');
    }

    public function start(Request $request, PaymentEvidenceService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'order_id' => ['required', 'integer', 'min:1'], 'order_revision' => ['required', 'integer', 'min:1'], 'cash_session_id' => ['required', 'integer', 'min:1'], 'payment_method_id' => ['required', 'integer', 'min:1'], 'method_revision' => ['required', 'integer', 'min:1'], 'amount' => ['required', ...Money::rules()], 'capture_device_id' => ['sometimes', 'nullable', 'integer', 'min:1'], 'capture_channel' => ['sometimes', Rule::in(['operator', 'qr', 'device'])], 'instrument_id' => ['sometimes', 'nullable', 'integer', 'min:1'], 'instrument_revision' => ['required_with:instrument_id', 'integer', 'min:1'], 'tenant_id' => ['prohibited']]);

        return response()->json(['data' => $this->capture($service->start($request->user(), $data))], 201);
    }

    public function show(Request $request, PaymentCapture $paymentCapture)
    {
        Gate::authorize('sales.collect');
        abort_unless($paymentCapture->created_by === $request->user()->id || $request->user()->hasPermission('payments.evidence.view'), 403);

        return ['data' => $this->capture($paymentCapture)];
    }

    public function upload(Request $request, PaymentCapture $paymentCapture, PaymentEvidenceService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'image' => ['required', 'file'], 'tenant_id' => ['prohibited']]);
        unset($data['image']);

        return response()->json(['data' => $this->evidence($service->upload($request->user(), $paymentCapture, $request->file('image'), $data))], 201);
    }

    public function bankUpload(Request $request, PaymentInstrument $paymentInstrument, PaymentEvidenceService $service)
    {
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'image' => ['required', 'file'], 'revision' => ['required', 'integer', 'min:1'], 'branch_id' => ['required', 'integer', 'min:1']]);
        unset($data['image']);

        return response()->json(['data' => $this->evidence($service->bankQr($request->user(), $paymentInstrument, $request->file('image'), $data))], 201);
    }

    public function image(Request $request, PaymentEvidence $paymentEvidence)
    {
        $ownPending = $paymentEvidence->capture_id && PaymentCapture::whereKey($paymentEvidence->capture_id)->where('created_by', $request->user()->id)->where('status', 'received')->exists() && $request->user()->hasPermission('payments.evidence.upload');
        abort_unless($ownPending || $request->user()->hasPermission('payments.evidence.view'), 403);

        return $this->file($request, $paymentEvidence);
    }

    public function bankImage(Request $request, PaymentInstrument $paymentInstrument)
    {
        $data = $request->validate(['branch_id' => ['required', 'integer', 'min:1']]);
        $branch = Branch::findOrFail($data['branch_id']);
        abort_unless($request->user()->canAccessBranch($branch->id) && $paymentInstrument->permitsBranch($branch->id), 403);
        abort_unless($request->user()->hasPermission('sales.collect') || $request->user()->hasPermission('payments.instruments.view'), 403);
        $evidence = PaymentEvidence::withoutGlobalScopes()->where('tenant_id', $request->user()->tenant_id)->where('instrument_id', $paymentInstrument->id)->where('purpose', 'bank_qr')->findOrFail($paymentInstrument->bank_qr_evidence_id);

        return $this->file($request, $evidence);
    }

    public function cancel(Request $request, PaymentCapture $paymentCapture)
    {
        Gate::authorize('payments.evidence.upload');
        abort_unless($paymentCapture->created_by === $request->user()->id || $request->user()->hasPermission('payments.evidence.view'), 403);
        $data = $request->validate(['idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:3', 'max:300']]);
        $capture = app(IdempotentOperation::class)->run($request->user(), 'payment.capture.cancel.'.$paymentCapture->id, $data, PaymentCapture::class, function ($data) use ($request, $paymentCapture) {
            $capture = PaymentCapture::lockForUpdate()->findOrFail($paymentCapture->id);
            abort_unless($capture->revision === (int) $data['revision'] && in_array($capture->status, ['awaiting', 'received'], true), 409);
            $capture->status = 'cancelled';
            $capture->revision++;
            $capture->save();
            Audit::record('payment.capture.cancelled', 'Se cancelo una solicitud sin borrar evidencia.', $request->user(), ['capture_id' => $capture->id, 'reason' => $data['reason']]);

            return $capture;
        });

        return ['data' => $this->capture($capture)];
    }

    private function file(Request $request, PaymentEvidence $evidence)
    {
        Audit::record('payment.evidence.viewed', 'Se consulto una imagen privada.', $request->user(), ['evidence_id' => $evidence->id]);

        return response(app(PaymentEvidenceService::class)->verifiedBytes($evidence), 200, ['Content-Type' => $evidence->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    private function capture(PaymentCapture $capture): array
    {
        return $capture->only('id', 'public_id', 'order_id', 'payment_method_id', 'cash_session_id', 'amount', 'currency', 'status', 'revision', 'evidence_id', 'expires_at');
    }

    private function evidence(PaymentEvidence $evidence): array
    {
        return [...$evidence->only('id', 'capture_id', 'purpose', 'mime', 'byte_size', 'width', 'height', 'created_at'), 'url' => '/api/v1/payment-evidence/'.$evidence->id];
    }
}
