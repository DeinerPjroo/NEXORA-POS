<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\PaymentWorkbook;
use App\Http\Requests\ActivityReportRequest;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\OrderEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ActivityReportController extends Controller
{
    public function index(ActivityReportRequest $request, PaymentWorkbook $workbook)
    {
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics']);

        return DB::transaction(function () use ($request, $workbook) {
            $data = $request->validated();
            $company = $request->user()->tenant()->firstOrFail();
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $company->timezone);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $company->timezone);
            abort_unless($from->diffInDays($to) <= 365, 422, 'El reporte admite hasta 366 dias.');
            $start = $from->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
            $end = $to->addDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
            $expense = $request->routeIs('reports.expenses');
            [$columns, $details, $summary, $notes] = $expense ? $this->expenses($data, $start, $end, $company->timezone) : $this->cancellations($data, $start, $end, $company->timezone);
            $title = $expense ? 'Egresos de caja' : 'Cancelaciones de pedidos';
            $sheet = $expense ? 'Egresos' : 'Cancelaciones';
            $at = now()->toIso8601String();
            $rows = [[$company->name.' - '.$title], ['Desde', $data['from'], 'Hasta inclusive', $data['to'], 'Zona', $company->timezone], ['Consultado', $at], ['Sucursal', $data['branch_id'] ?? 'Todas las autorizadas', 'Canal', $data['channel'] ?? 'No aplica / todos'], [$notes], ['Registros del filtro completo', count($details)]];
            foreach ($summary as $group) {
                $rows[] = ['Egresos del filtro completo', $group['currency'], $group['expense_amount']];
            }
            $rows[] = $columns;
            foreach ($details as $line) {
                $rows[] = $line;
            }

            return ['company_name' => $company->name, 'count' => count($details), 'summary' => $summary, 'columns' => $columns, 'activity_rows' => $details, 'filters' => (object) array_intersect_key($data, array_flip(['branch_id', 'channel'])), 'from' => $data['from'], 'to' => $data['to'], 'timezone' => $company->timezone, 'generated_at' => $at, 'notes' => $notes, 'file_name' => 'nexora-'.($expense ? 'egresos' : 'cancelaciones').'-'.$data['from'].'-'.$data['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows, $sheet)];
        });
    }

    private function expenses(array $data, string $start, string $end, string $zone): array
    {
        $sessions = CashSession::when($data['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id));
        $movements = CashMovement::where('type', 'expense')->whereIn('cash_session_id', $sessions->select('id'))->where('created_at', '>=', $start)->where('created_at', '<', $end)->orderBy('created_at')->orderBy('id')->limit(5001)->get();
        abort_if($movements->count() > 5000, 422, 'El filtro supera 5000 egresos. Reduce el periodo o la sucursal.');
        $sessions = CashSession::whereIn('id', $movements->pluck('cash_session_id')->unique())->get(['id', 'branch_id', 'currency', 'cash_register_id'])->keyBy('id');
        $summary = [];
        $details = [];
        foreach ($movements as $movement) {
            $session = $sessions->get($movement->cash_session_id);
            abort_unless($session, 422, 'No se puede resolver la sesion autorizada del movimiento.');
            $summary[$session->currency] ??= ['currency' => $session->currency, 'expense_amount' => '0.0000'];
            $summary[$session->currency]['expense_amount'] = bcadd($summary[$session->currency]['expense_amount'], $movement->amount, 4);
            $details[] = [(string) $movement->id, $movement->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i:s P'), (string) $session->branch_id, (string) $session->cash_register_id, (string) $session->id, $session->currency, $movement->amount, $movement->reason, (string) $movement->actor_id];
        }

        return [['Movimiento ID', 'Fecha del egreso', 'Sucursal ID', 'Caja ID', 'Sesion ID', 'Moneda', 'Salida de efectivo', 'Motivo registrado', 'Actor ID'], $details, array_values($summary), 'Salidas de efectivo registradas por fecha de movimiento, incluso sesiones cerradas. Incluye egresos manuales, devoluciones y pagos a proveedores registrados en caja, sin inferir su origen a partir del texto del motivo. No equivale a gasto contable, costo, perdida, utilidad ni deuda. Excluye pagos no efectivos y dinero en custodia de repartidores. No sumar con reportes de compras/devoluciones como si fueran gastos adicionales. Monedas separadas; sin modificar caja.'];
    }

    private function cancellations(array $data, string $start, string $end, string $zone): array
    {
        $orders = Order::when($data['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id))->when($data['channel'] ?? null, fn ($q, $channel) => $q->where('channel', $channel));
        $events = OrderEvent::where('to_status', 'cancelled')->whereIn('order_id', $orders->select('id'))->where('created_at', '>=', $start)->where('created_at', '<', $end)->orderBy('created_at')->orderBy('id')->limit(5001)->get();
        abort_if($events->count() > 5000, 422, 'El filtro supera 5000 cancelaciones. Reduce el periodo o la sucursal.');
        $orders = Order::whereIn('id', $events->pluck('order_id')->unique())->get(['id', 'branch_id', 'channel'])->keyBy('id');
        $details = [];
        foreach ($events as $event) {
            $order = $orders->get($event->order_id);
            abort_unless($order, 422, 'No se puede resolver el pedido autorizado del evento.');
            $details[] = [(string) $event->id, (string) $order->id, $event->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i:s P'), (string) $order->branch_id, $order->channel, $event->from_status, $event->reason ?? 'Sin motivo registrado', (string) $event->actor_id];
        }

        return [['Evento ID', 'Pedido ID', 'Fecha de cancelacion', 'Sucursal ID', 'Canal', 'Estado anterior', 'Motivo registrado', 'Actor ID'], $details, [], 'Cancelaciones completas por fecha del evento real, no por fecha de creacion del pedido. No incluye retiros/correcciones de lineas, devoluciones de ventas ni estados cancelados sin evento historico. No calcula perdidas o dinero devuelto: esos importes no estan registrados en este evento. Actor por ID, sin datos de contacto.'];
    }
}
