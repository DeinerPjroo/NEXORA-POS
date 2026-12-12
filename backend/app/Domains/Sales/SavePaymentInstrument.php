<?php

namespace App\Domains\Sales;

use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\PaymentInstrument;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class SavePaymentInstrument
{
    public function execute(User $actor, ?PaymentInstrument $instrument, array $data): PaymentInstrument
    {
        Gate::authorize('payments.instruments.view');
        Gate::authorize('payments.instruments.manage');
        if ($instrument) {
            $this->authorizeScope($actor, $instrument);
        }

        $result = app(IdempotentOperation::class)->run($actor, 'payment.instrument.'.($instrument?->id ?? 'new'), $data, PaymentInstrument::class, function ($data) use ($actor, $instrument) {
            $old = $instrument ? PaymentInstrument::lockForUpdate()->findOrFail($instrument->id) : null;
            if ($old) {
                $this->authorizeScope($actor, $old);
                abort_unless($old->revision === (int) $data['revision'], 409, 'El instrumento cambio. Actualiza su informacion.');
            }
            if (! $old && PaymentInstrument::where('code', $data['code'])->exists()) {
                throw ValidationException::withMessages(['code' => 'El codigo ya esta registrado.']);
            }
            $kind = $old?->kind ?? $data['kind'];
            if (! $old || (! $old->is_active && $data['is_active'])) {
                CloudPaymentCapabilities::assertChange($actor->tenant_id, $kind === 'receiver' ? 'receivers' : 'card_terminals');
                if ($data['is_active']) {
                    CloudPaymentCapabilities::assertInstrumentCapacity($actor->tenant_id, $kind);
                }
            }
            $ids = $data['branch_ids'] === null ? null : array_map('intval', $data['branch_ids']);
            abort_if($ids === null && ! $actor->all_branches, 403, 'Selecciona sucursales autorizadas.');
            foreach ($ids ?? [] as $id) {
                $branch = Branch::findOrFail($id);
                abort_unless($actor->canAccessBranch($branch->id), 403);
            }
            abort_if($kind === 'card_terminal' && ($ids === null || count($ids) !== 1), 422, 'El datafono requiere una sucursal.');
            $details = $data['details'];
            if ($kind === 'receiver') {
                abort_unless(filled($details['institution'] ?? null) && filled($details['holder'] ?? null) && filled($details['identifier'] ?? null) && filled($details['account_type'] ?? null), 422, 'Completa entidad, titular, tipo e identificador de cuenta.');
                abort_if(isset($details['provider']) || isset($details['device_identifier']), 422, 'Los datos de datafono no corresponden a una cuenta.');
            } else {
                abort_unless(filled($details['provider'] ?? null) && filled($details['device_identifier'] ?? null), 422, 'Completa proveedor e identificador del datafono.');
                abort_if(isset($details['identifier']) || isset($details['holder']) || isset($details['institution']) || isset($details['account_type']), 422, 'Los datos de cuenta no corresponden a un datafono.');
            }
            $receiver = null;
            if (isset($data['settlement_receiver_id'])) {
                abort_unless($kind === 'card_terminal', 422);
                $receiver = PaymentInstrument::where('kind', 'receiver')->lockForUpdate()->findOrFail($data['settlement_receiver_id']);
                abort_unless($receiver->is_active && $receiver->currency === $data['currency'] && $receiver->permitsBranch($ids[0]), 409, 'La cuenta de liquidacion no esta disponible para ese datafono.');
            }
            $values = ['name' => $data['name'], 'currency' => $data['currency'], 'is_active' => $data['is_active'], 'branch_ids' => $ids, 'details' => $details, 'settlement_receiver_id' => $receiver?->id, 'revision' => ($old?->revision ?? 0) + 1];
            if ($old) {
                $old->fill($values)->save();
                $result = $old;
            } else {
                $result = PaymentInstrument::create([...$values, 'code' => $data['code'], 'kind' => $kind, 'created_by' => $actor->id]);
            }
            Audit::record('payment.instrument.saved', 'Se configuro un instrumento de pago manual.', $actor, ['instrument_id' => $result->id, 'configuration' => $result->summary()]);

            return $result;
        });
        $this->authorizeScope($actor, $result);

        return $result;
    }

    public function authorizeScope(User $actor, PaymentInstrument $instrument): void
    {
        abort_unless($actor->all_branches || ($instrument->branch_ids !== null && collect($instrument->branch_ids)->every(fn ($id) => $actor->canAccessBranch($id))), 403, 'El instrumento afecta sucursales no autorizadas.');
    }
}
