<?php

namespace App\Domains\Cloud;

use App\Domains\Development\HistoricalSimulation;
use App\Domains\Sales\CaptureDeviceService;
use App\Models\Order;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

final class CloudPaymentCapabilities
{
    public const AVAILABLE = ['verification' => 'Verificacion previa de pagos', 'capture_devices' => 'Telefonos vinculados a Nexora Capture', 'capture_qr' => 'Nexora Capture mediante QR temporal', 'evidence' => 'Comprobantes digitales privados', 'manual_electronic' => 'Pagos electronicos manuales', 'partial_mixed' => 'Pagos parciales y mixtos', 'receivers' => 'Cuentas receptoras', 'card_terminals' => 'Datafonos registrados'];

    public const LEGACY = ['manual_electronic', 'partial_mixed', 'receivers', 'card_terminals'];

    public const LIMITS = ['payment_capture_device' => 'Telefonos Capture vigentes', 'payment_storage_mb' => 'Almacenamiento de comprobantes (MiB)', 'payment_receiver' => 'Cuentas receptoras activas', 'payment_terminal' => 'Datafonos activos'];

    public static function fromConditions(array $conditions): array
    {
        $codes = $conditions['payment_capabilities'] ?? self::LEGACY;
        if (! is_array($codes)) {
            return [];
        }
        $out = [];
        foreach ($codes as $code) {
            if (! is_string($code)) {
                continue;
            }
            $out[] = ['code' => $code, 'label' => $conditions['payment_capability_labels'][$code] ?? self::AVAILABLE[$code] ?? $code, 'available_in_application' => isset(self::AVAILABLE[$code]), 'legacy_compatibility' => ! array_key_exists('payment_capabilities', $conditions)];
        }

        return $out;
    }

    public static function codes(array $license): array
    {
        if ($license['mode'] === 'legacy') {
            return array_keys(self::AVAILABLE);
        }
        if (! in_array($license['coverage_state'], ['active', 'trial', 'grace'], true) || ! $license['terms'] || ! in_array('cash', array_column($license['terms']['modules'], 'code'), true)) {
            return [];
        }

        return array_values(array_map(fn ($entry) => $entry['code'], array_filter($license['terms']['payment_capabilities'] ?? [], fn ($entry) => $entry['available_in_application'] && isset(self::AVAILABLE[$entry['code']]))));
    }

    public static function assertChange(int $tenant, string $capability): void
    {
        self::assertAllowed(self::codes(CloudLicense::forCompany($tenant)), $capability);
    }

    public static function assertAllowed(array $codes, string $capability): void
    {
        if (! isset(self::AVAILABLE[$capability])) {
            throw new \LogicException('Capacidad de pago desconocida.');
        }
        if (HistoricalSimulation::metadata() !== null) {
            $codes = array_intersect($codes, self::codes(CloudLicense::forCompany(1)));
        }
        abort_unless(in_array($capability, $codes, true), 403, 'La licencia no autoriza nuevos usos de '.self::AVAILABLE[$capability].'.');
    }

    public static function forOrder(Order $order, ?Sale $sale = null): array
    {
        $context = $order->commercial_context;
        $frozen = $context === null || (($context['schema_version'] ?? null) === 1 && ! array_key_exists('allowed_payment_capabilities', $context)) ? self::LEGACY : ($context['allowed_payment_capabilities'] ?? []);

        if (! is_array($frozen) || ! CommercialServiceContext::permits($context, 'cash')) {
            $frozen = [];
        }
        $sale ??= $order->sale()->with('payments')->first();
        foreach ($sale?->payments ?? [] as $payment) {
            $prior = $payment->method_configuration['commercial_capabilities'] ?? self::LEGACY;
            $frozen = [...$frozen, ...(is_array($prior) ? $prior : [])];
        }

        return array_values(array_unique([...array_intersect(is_array($frozen) ? $frozen : [], array_keys(self::AVAILABLE)), ...self::codes(CloudLicense::forCompany($order->tenant_id))]));
    }

    public static function assertInstrumentCapacity(int $tenant, string $kind): void
    {
        $license = CloudLicense::forCompany($tenant);
        $cap = $kind === 'receiver' ? 'receivers' : 'card_terminals';
        self::assertAllowed(self::codes($license), $cap);
        if ($license['mode'] === 'legacy') {
            return;
        }
        $key = $kind === 'receiver' ? 'payment_receiver' : 'payment_terminal';
        $limit = $license['terms']['limits'][$key] ?? ['configured' => false];
        abort_unless($limit['configured'], 409, 'El cupo de instrumentos no esta definido en la licencia.');
        if ($limit['unlimited']) {
            return;
        }
        $used = DB::table('payment_instruments')->where('tenant_id', $tenant)->where('kind', $kind)->where('is_active', true)->count();
        abort_if($used >= $limit['limit'], 409, 'Se alcanzo el cupo de instrumentos activos.');
    }

    public static function usage(int $tenant): array
    {
        $bytes = (int) DB::table('payment_evidence')->where('tenant_id', $tenant)->sum('byte_size');

        return ['payment_capture_device' => CaptureDeviceService::activeCount($tenant), 'payment_storage_mb' => intdiv($bytes + 1048575, 1048576), 'payment_storage_bytes' => $bytes, 'payment_receiver' => DB::table('payment_instruments')->where('tenant_id', $tenant)->where('kind', 'receiver')->where('is_active', true)->count(), 'payment_terminal' => DB::table('payment_instruments')->where('tenant_id', $tenant)->where('kind', 'card_terminal')->where('is_active', true)->count()];
    }
}
