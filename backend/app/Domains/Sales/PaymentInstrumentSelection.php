<?php

namespace App\Domains\Sales;

use App\Models\PaymentInstrument;
use App\Models\PaymentMethod;
use App\Models\Sale;

final class PaymentInstrumentSelection
{
    public static function resolve(PaymentMethod $method, Sale $sale, array $line): ?PaymentInstrument
    {
        $c = PaymentMethodPolicy::effective($method);
        $mode = $c['instrument_requirement'] ?? 'off';
        if ($mode === 'off') {
            abort_if(isset($line['instrument_id']), 422, 'Este metodo no utiliza cuenta o datafono configurado.');

            return null;
        }
        if (! isset($line['instrument_id'])) {
            abort_if($mode === 'required', 422, 'Selecciona la cuenta receptora o datafono.');

            return null;
        }
        $instrument = PaymentInstrument::where('kind', $c['instrument_kind'])->lockForUpdate()->findOrFail($line['instrument_id']);
        abort_unless($instrument->is_active && $instrument->currency === $sale->currency && $instrument->permitsBranch($sale->branch_id), 409, 'El instrumento no esta disponible para esta sucursal o moneda.');
        abort_unless(isset($line['instrument_revision']) && $instrument->revision === (int) $line['instrument_revision'], 409, 'El instrumento cambio. Seleccionalo de nuevo.');
        if ($instrument->settlement_receiver_id) {
            $receiver = PaymentInstrument::where('kind', 'receiver')->lockForUpdate()->findOrFail($instrument->settlement_receiver_id);
            abort_unless($receiver->is_active && $receiver->currency === $sale->currency && $receiver->permitsBranch($sale->branch_id), 409, 'Revisa la cuenta de liquidacion del datafono.');
        }

        return $instrument;
    }

    public static function snapshot(?PaymentInstrument $instrument): ?array
    {
        if (! $instrument) {
            return null;
        }$snapshot = $instrument->summary();
        if ($instrument->settlement_receiver_id) {
            $receiver = PaymentInstrument::findOrFail($instrument->settlement_receiver_id);
            $snapshot['settlement_receiver'] = $receiver->summary();
        }

        return $snapshot;
    }
}
