<?php

namespace App\Domains\Cloud;

use App\Domains\Sales\SaleBalance;
use App\Domains\Tenancy\TenantContext;
use App\Models\CourierCollection;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

final class CompanyAccess
{
    public static function state(int $tenant): array
    {
        $row = DB::table('cloud_company_access')->where('tenant_id', $tenant)->first();

        return ['state' => $row?->state ?? 'enabled', 'revision' => $row?->revision ?? 0];
    }

    public static function assertWritable(int $tenant): void
    {
        abort_unless(self::state($tenant)['state'] === 'enabled', 403, 'Empresa suspendida comercialmente: solo consulta. Solicita reactivacion para registrar operaciones.');
    }

    // Called under the same Tenant lock used by operational commands. Never returns private counts or money to Cloud.
    public static function assertQuiescent(int $tenant): void
    {
        foreach ([['cash_sessions', 'closed_at'], ['dining_sessions', 'closed_at']] as [$table, $column]) {
            abort_if(DB::table($table)->where('tenant_id', $tenant)->whereNull($column)->exists(), 409, 'La empresa tiene operaciones abiertas. Deben finalizarse antes de suspender.');
        }
        foreach ([['orders', ['delivered', 'cancelled']], ['kitchen_tickets', ['delivered', 'cancelled']], ['order_deliveries', ['delivered', 'cancelled', 'failed', 'returned']]] as [$table, $final]) {
            abort_if(DB::table($table)->where('tenant_id', $tenant)->whereNotIn('status', $final)->exists(), 409, 'La empresa tiene pedidos, comandas o entregas sin finalizar.');
        }
        abort_if(DB::table('employee_attendance_opens')->where('tenant_id', $tenant)->exists(), 409, 'Hay asistencias sin cerrar.');
        abort_if(DB::table('courier_cash_accounts')->where('tenant_id', $tenant)->where('balance', '!=', '0')->exists(), 409, 'Hay fondos de cambio pendientes de devolver.');
        abort_if(DB::table('orders')->where('tenant_id', $tenant)->where('status', '!=', 'cancelled')->whereNotExists(function ($q) use ($tenant) {
            $q->selectRaw('1')->from('sales')->where('sales.tenant_id', $tenant)->whereColumn('sales.order_id', 'orders.id');
        })->exists(), 409, 'Hay pedidos sin resolver su cuenta.');
        app(TenantContext::class)->run($tenant, function () {
            abort_if(Sale::count() > 5000 || CourierCollection::count() > 5000, 422, 'La verificacion de suspension requiere un proceso ampliado por volumen. No se aplico ningun cambio.');
            Sale::with(['payments', 'refunds'])->chunkById(200, function ($sales) {
                foreach ($sales as $sale) {
                    abort_if(bccomp(app(SaleBalance::class)->amounts($sale)['balance_due'], '0', 4) > 0, 409, 'Hay cuentas con saldo pendiente.');
                }
            });
            CourierCollection::with(['payment', 'settlements', 'custodyRefunds'])->chunkById(200, function ($collections) {
                foreach ($collections as $collection) {
                    abort_if(bccomp($collection->pending(), '0', 4) !== 0, 409, 'Hay efectivo de repartidores pendiente de resolver.');
                }
            });
        });
    }
}
