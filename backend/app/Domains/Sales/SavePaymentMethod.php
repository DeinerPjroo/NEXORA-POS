<?php

namespace App\Domains\Sales;

use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SavePaymentMethod
{
    public function create(User $actor, array $data): PaymentMethod
    {
        Gate::authorize('sales.configure');

        return app(IdempotentOperation::class)->run($actor, 'payment-method.create', $data, PaymentMethod::class, function ($data) use ($actor) {
            if (isset($data['configuration'])) {
                $data['configuration'] = PaymentMethodPolicy::validate($actor, $data['configuration'], $data['kind']);
                if (($data['configuration']['evidence_requirement'] ?? 'off') !== 'off') {
                    CloudPaymentCapabilities::assertChange($actor->tenant_id, 'evidence');
                }
            }
            if (($data['configuration']['verification_requirement'] ?? 'off') !== 'off') {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'verification');
            }
            if ($data['configuration']['evidence_qr'] ?? false) {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'capture_qr');
            }
            if ($data['configuration']['evidence_device'] ?? false) {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'capture_devices');
            }
            $this->unique($data);
            $method = PaymentMethod::create($data);
            Audit::record('payment-method.created', 'Se creó un método de pago manual.', $actor, ['payment_method_id' => $method->id, 'kind' => $method->kind, 'configuration' => $this->snapshot($method->refresh())]);

            return $method->refresh();
        });
    }

    public function update(User $actor, PaymentMethod $method, array $data): PaymentMethod
    {
        Gate::authorize('sales.configure');

        $apply = function ($data) use ($actor, $method) {
            Tenant::whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();
            $method = PaymentMethod::whereKey($method->id)->lockForUpdate()->firstOrFail();
            abort_unless($method->revision === (int) $data['revision'], 409, 'El método cambió. Recarga antes de guardarlo.');
            abort_if($method->is_active && ! $data['is_active'] && ! PaymentMethod::where('id', '!=', $method->id)->where('is_active', true)->exists(), 422, 'Conserva al menos un metodo activo para nuevos cobros.');
            if (isset($data['configuration'])) {
                $data['configuration'] = PaymentMethodPolicy::validate($actor, $data['configuration'], $method->kind);
                if (($data['configuration']['evidence_requirement'] ?? 'off') !== 'off' && ($method->configuration['evidence_requirement'] ?? 'off') !== $data['configuration']['evidence_requirement']) {
                    CloudPaymentCapabilities::assertChange($actor->tenant_id, 'evidence');
                }
            }
            if (($data['configuration']['verification_requirement'] ?? 'off') !== 'off' && ($method->configuration['verification_requirement'] ?? 'off') !== $data['configuration']['verification_requirement']) {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'verification');
            }
            if (($data['configuration']['evidence_qr'] ?? false) && ! ($method->configuration['evidence_qr'] ?? false)) {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'capture_qr');
            }
            if (($data['configuration']['evidence_device'] ?? false) && ! ($method->configuration['evidence_device'] ?? false)) {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, 'capture_devices');
            }
            $before = $this->snapshot($method);
            $this->unique($data, $method->id);
            $method->fill($data);
            $method->revision++;
            $method->save();
            Audit::record('payment-method.updated', 'Se actualizó un método de pago.', $actor, ['payment_method_id' => $method->id, 'revision' => $method->revision, 'previous_configuration' => $before, 'configuration' => $this->snapshot($method)]);

            return $method;
        };
        if (isset($data['idempotency_key'])) {
            return app(IdempotentOperation::class)->run($actor, 'payment-method.update.'.$method->id, $data, PaymentMethod::class, $apply);
        }

        // Compatibility for existing clients: revision checks still prevent a repeated mutation.
        return DB::transaction(fn () => $apply($data));
    }

    private function snapshot(PaymentMethod $method): array
    {
        return $method->only('code', 'name', 'kind', 'is_active', 'is_system', 'revision', 'configuration');
    }

    private function unique(array $data, ?int $except = null): void
    {
        foreach (['name', 'code'] as $field) {
            if (isset($data[$field]) && PaymentMethod::where($field, $data[$field])->when($except, fn ($q) => $q->where('id', '!=', $except))->exists()) {
                throw ValidationException::withMessages([$field => 'Ya existe un método con este nombre o código.']);
            }
        }
    }
}
