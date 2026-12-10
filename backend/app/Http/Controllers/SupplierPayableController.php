<?php

namespace App\Http\Controllers;

use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\SupplierPayableBalance;
use App\Domains\Reporting\PaymentWorkbook;
use App\Models\Branch;
use App\Models\SupplierPayable;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class SupplierPayableController extends Controller
{
    public function index(Request $r, SupplierPayableBalance $balances)
    {
        return $this->read($r, $balances);
    }

    private function read(Request $r, SupplierPayableBalance $balances, bool $all = false)
    {
        RecordSupplierPayment::authorizeRead();
        $data = $r->validate(['branch_id' => ['sometimes', 'integer', 'min:1'], 'state' => ['sometimes', Rule::in(['all', 'pending', 'unpaid', 'partial', 'paid', 'settled', 'overdue'])], 'search' => ['sometimes', 'nullable', 'string', 'max:100'], 'due_from' => ['sometimes', 'date_format:Y-m-d'], 'due_to' => ['sometimes', 'date_format:Y-m-d'], 'page' => ['sometimes', 'integer', 'min:1']]);
        if (isset($data['branch_id'])) {
            Branch::findOrFail($data['branch_id']);
        }
        abort_if(isset($data['due_from'], $data['due_to']) && $data['due_from'] > $data['due_to'], 422, 'El rango de vencimientos no es valido.');

        return DB::transaction(function () use ($data, $r, $balances, $all) {
            $now = CarbonImmutable::now('UTC');
            $documents = SupplierPayable::when(isset($data['branch_id']), fn ($q) => $q->where('branch_id', $data['branch_id']))->when(isset($data['due_from']), fn ($q) => $q->where('due_on', '>=', $data['due_from']))->when(isset($data['due_to']), fn ($q) => $q->where('due_on', '<=', $data['due_to']))->orderBy('due_on')->orderByDesc('id')->limit(5001)->get();
            abort_if($documents->count() > 5000, 422, 'La consulta supera 5000 documentos. Acota la sucursal o los vencimientos.');
            $search = mb_strtolower(trim($data['search'] ?? ''), 'UTF-8');
            $documents = $documents->filter(fn ($p) => $search === '' || str_contains(mb_strtolower($p->document_number.' '.$p->supplier_snapshot['name'].' '.$p->supplier_snapshot['code'], 'UTF-8'), $search))->values();
            $calculated = $balances->calculateMany($documents);
            $rows = $documents->map(function ($p) use ($calculated, $now) {
                $balance = $calculated[$p->id];

                return ['id' => $p->id, 'purchase_order_id' => $p->purchase_order_id, 'branch_id' => $p->branch_id, 'supplier_id' => $p->supplier_id, 'supplier' => ['name' => $p->supplier_snapshot['name'], 'code' => $p->supplier_snapshot['code']], 'document_number' => $p->document_number, 'document_date' => $p->document_date, 'due_on' => $p->due_on, 'timezone' => $p->timezone, 'currency' => $p->currency, 'amount' => $p->amount, 'balance' => $balance, 'is_overdue' => bccomp($balance['due'], '0', 4) > 0 && $p->due_on < $now->setTimezone($p->timezone)->format('Y-m-d')];
            })->filter(fn ($row) => match ($data['state'] ?? 'pending') {
                'all' => true,
                'pending' => ! in_array($row['balance']['status'], ['paid', 'settled'], true),
                'overdue' => $row['is_overdue'],
                default => $row['balance']['status'] === $data['state'],
            })->values();
            $summary = [];
            foreach ($rows as $row) {
                $currency = $row['currency'];
                $summary[$currency] ??= ['currency' => $currency, 'documents' => 0, 'overdue_documents' => 0, 'amount' => '0.0000', 'paid' => '0.0000', 'recovered' => '0.0000', 'net_paid' => '0.0000', 'credited' => '0.0000', 'due' => '0.0000'];
                $summary[$currency]['documents']++;
                $summary[$currency]['overdue_documents'] += (int) $row['is_overdue'];
                foreach (['amount' => $row['amount'], 'paid' => $row['balance']['paid'], 'recovered' => $row['balance']['recovered'], 'net_paid' => $row['balance']['net_paid'], 'credited' => $row['balance']['credited'], 'due' => $row['balance']['due']] as $key => $value) {
                    $summary[$currency][$key] = bcadd($summary[$currency][$key], $value, 4);
                }
            }
            ksort($summary);
            $page = (int) ($data['page'] ?? 1);
            $paginator = new LengthAwarePaginator($rows->forPage($page, 20)->values(), $rows->count(), 20, $page, ['path' => $r->url(), 'query' => $r->query()]);

            return ['data' => $all ? $rows->all() : $paginator->items(), 'meta' => ['current_page' => $page, 'last_page' => $paginator->lastPage(), 'per_page' => 20, 'total' => $rows->count(), 'from' => $paginator->firstItem(), 'to' => $paginator->lastItem()], 'summary' => array_values($summary), 'as_of' => $now->toIso8601String()];
        });
    }

    public function export(Request $r, SupplierPayableBalance $balances, PaymentWorkbook $workbook)
    {
        return DB::transaction(function () use ($r, $balances, $workbook) {
            $report = $this->read($r, $balances, true);
            $company = $r->user()->tenant()->firstOrFail();
            $columns = ['Documento', 'Proveedor historico (codigo)', 'Sucursal ID', 'Vence (zona original)', 'Estado actual', 'Moneda', 'Original', 'Notas de credito', 'Pagado bruto', 'Recuperado', 'Pago neto', 'Pendiente', 'Vencido'];
            $states = ['unpaid' => 'Sin abonos', 'partial' => 'Con abonos', 'paid' => 'Pagado', 'settled' => 'Saldado con ajuste'];
            $details = [];
            foreach ($report['data'] as $p) {
                $b = $p['balance'];
                $details[] = [$p['document_number'], $p['supplier']['name'].' ('.$p['supplier']['code'].')', (string) $p['branch_id'], $p['due_on'].' ('.$p['timezone'].')', $states[$b['status']], $p['currency'], $p['amount'], $b['credited'], $b['paid'], $b['recovered'], $b['net_paid'], $b['due'], $p['is_overdue'] ? 'Si' : 'No'];
            }
            $filters = $r->only('branch_id', 'state', 'search', 'due_from', 'due_to');
            $filters['state'] ??= 'pending';
            $from = $filters['due_from'] ?? 'Sin limite inferior';
            $to = $filters['due_to'] ?? 'Sin limite superior';
            $notes = 'Filtro por vencimiento del documento, no por fecha de pago o compra. Saldos/estados acumulados a la consulta; vencido solo con deuda positiva y segun fecha en la zona original de cada documento. Notas de credito reducen deuda, no significan devolucion de dinero. Recuperaciones de pagos no reabren deuda. Pagado bruto, recuperado y neto separados; no equivale a confirmacion bancaria. Totales por moneda de todas las paginas del filtro.';
            $rows = [[$company->name.' - Cuentas por pagar'], ['Consultado', $report['as_of'], 'Zona de consulta', $company->timezone], ['Vence desde', $from, 'Vence hasta (inclusive)', $to], ['Sucursal', $filters['branch_id'] ?? 'Todas las autorizadas', 'Estado', $filters['state'], 'Busqueda', $filters['search'] ?? ''], [$notes]];
            $labels = ['amount' => 'Original', 'credited' => 'Notas de credito', 'paid' => 'Pagado bruto', 'recovered' => 'Recuperado', 'net_paid' => 'Pago neto', 'due' => 'Pendiente'];
            foreach ($report['summary'] as $group) {
                $rows[] = ['Documentos', $group['currency'], $group['documents'], 'Vencidos', $group['overdue_documents']];
                foreach ($labels as $key => $label) {
                    $rows[] = ['Resumen', $group['currency'], $label, $group[$key]];
                }
            }
            $rows[] = $columns;
            foreach ($details as $line) {
                $rows[] = $line;
            }

            return ['company_name' => $company->name, 'count' => count($details), 'summary' => $report['summary'], 'columns' => $columns, 'payable_rows' => $details, 'filters' => (object) $filters, 'from' => $from, 'to' => $to, 'timezone' => $company->timezone, 'generated_at' => $report['as_of'], 'notes' => $notes, 'file_name' => 'nexora-cuentas-por-pagar-'.substr($report['as_of'], 0, 10).'.xlsx', 'spreadsheet_base64' => $workbook->encode($rows, 'Cuentas por pagar')];
        });
    }
}
