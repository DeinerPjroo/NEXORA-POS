<?php

namespace App\Domains\Sales;

use App\Models\Branch;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class PaymentMethodPolicy
{
    public static function effective(PaymentMethod $method): array
    {
        return ($method->configuration ?? ['schema_version' => 1, 'icon' => $method->kind === 'cash' ? 'banknote' : 'wallet', 'color' => 'ocean', 'sort_order' => 0, 'branch_ids' => null, 'channels' => ['dine_in', 'takeaway', 'delivery'], 'allow_partial' => true, 'allow_mixed' => true, 'require_reference' => $method->kind !== 'cash', 'usage_permission' => null, 'instrument_requirement' => 'off', 'instrument_kind' => null, 'evidence_requirement' => 'off', 'evidence_upload' => true, 'evidence_qr' => false, 'evidence_device' => false]) + ['verification_requirement' => 'off', 'verification_separate_approver' => false];
    }

    public static function validate(User $actor, array $config, string $kind): array
    {
        $config += ['verification_requirement' => 'off', 'verification_separate_approver' => false, 'evidence_requirement' => 'off', 'evidence_upload' => true, 'evidence_qr' => false, 'evidence_device' => false, 'instrument_requirement' => 'off', 'instrument_kind' => null];
        if ($config['instrument_requirement'] !== 'off' && ($kind === 'cash' || ! in_array($config['instrument_kind'], ['receiver', 'card_terminal'], true))) {
            throw ValidationException::withMessages(['configuration.instrument_kind' => 'Elige un instrumento electronico compatible.']);
        }
        if ($config['instrument_requirement'] === 'off') {
            $config['instrument_kind'] = null;
        }
        if ($config['evidence_requirement'] !== 'off' && ($kind === 'cash' || ! filter_var($config['evidence_upload'], FILTER_VALIDATE_BOOLEAN) && ! filter_var($config['evidence_qr'], FILTER_VALIDATE_BOOLEAN) && ! filter_var($config['evidence_device'], FILTER_VALIDATE_BOOLEAN))) {
            throw ValidationException::withMessages(['configuration.evidence_requirement' => 'El comprobante requiere un metodo electronico y una carga habilitada.']);
        }
        if ($kind === 'cash' && ($config['verification_requirement'] !== 'off' || $config['verification_separate_approver'])) {
            throw ValidationException::withMessages(['configuration.verification_requirement' => 'La verificacion previa corresponde a metodos electronicos.']);
        }
        $config['schema_version'] = 1;
        $config['sort_order'] = (int) $config['sort_order'];
        foreach (['allow_partial', 'allow_mixed', 'require_reference', 'evidence_upload', 'evidence_qr', 'evidence_device', 'verification_separate_approver'] as $key) {
            $config[$key] = filter_var($config[$key], FILTER_VALIDATE_BOOLEAN);
        }
        if ($config['branch_ids'] !== null) {
            $config['branch_ids'] = array_map('intval', $config['branch_ids']);
        }
        abort_if($config['branch_ids'] === null && ! $actor->all_branches, 403, 'Selecciona sucursales autorizadas de forma explicita.');
        if ($kind === 'cash' && $config['require_reference']) {
            throw ValidationException::withMessages(['configuration.require_reference' => 'El efectivo no exige referencia electronica.']);
        }
        foreach ($config['branch_ids'] ?? [] as $id) {
            $branch = Branch::findOrFail($id);
            abort_unless($actor->canAccessBranch($branch->id), 403, 'Sucursal no autorizada.');
        }

        return $config;
    }

    public static function available(PaymentMethod $method, User $actor, int $branch, string $channel): bool
    {
        $c = self::effective($method);

        return $method->is_active && ($c['schema_version'] ?? null) === 1 && (($c['branch_ids'] ?? null) === null || in_array($branch, $c['branch_ids'], true)) && in_array($channel, $c['channels'], true) && (($c['usage_permission'] ?? null) === null || $actor->hasPermission($c['usage_permission']));
    }

    public static function assertPayment(User $actor, PaymentMethod $method, Sale $sale, array $lines, string $sum, string $balance): array
    {
        $channel = Order::findOrFail($sale->order_id)->channel;
        abort_unless(self::available($method, $actor, $sale->branch_id, $channel), 409, 'El metodo no esta disponible en esta sucursal, canal o permiso.');
        $c = self::effective($method);
        if (! $c['allow_partial'] && bccomp($sum, $balance, 4) !== 0) {
            throw ValidationException::withMessages(['payments' => 'Este metodo requiere completar el saldo en el mismo envio.']);
        }
        $ids = $sale->payments->pluck('payment_method_id')->map(fn ($id) => (int) $id)->all();
        foreach ($lines as $line) {
            $ids[] = isset($line['payment_method_id']) ? (int) $line['payment_method_id'] : (int) PaymentMethod::where('code', 'cash')->value('id');
        }
        if (! $c['allow_mixed'] && count(array_unique($ids)) > 1) {
            throw ValidationException::withMessages(['payments' => 'Este metodo no admite combinarse con otros metodos en la cuenta.']);
        }
        // Existing methods also constrain later additions of a different method.
        foreach ($sale->payments as $previous) {
            $snapshot = $previous->method_configuration;
            if ($snapshot && ! $snapshot['allow_mixed'] && count(array_unique($ids)) > 1) {
                throw ValidationException::withMessages(['payments' => 'Un pago anterior de esta cuenta no admite mezcla de metodos.']);
            }
        }

        return $c;
    }
}
