<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudBilling;
use App\Domains\Reporting\PaymentWorkbook;
use App\Http\Controllers\Controller;
use App\Models\CloudBillingDocument;
use App\Models\CloudBillingEntry;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class CloudBillingController extends Controller
{
    private function common(): array
    {
        return ['operation_id' => ['required', 'uuid'], 'confirmed' => ['required', 'accepted'], 'tenant_id' => ['prohibited'], 'observations' => ['present', 'nullable', 'string', 'max:1000']];
    }

    public function issue(Request $r, string $company, CloudBilling $billing)
    {
        $data = $r->validate($this->common() + ['source_event_id' => ['required', 'integer', 'min:1'], 'expected_currency' => ['required', 'in:COP,USD,EUR'], 'expected_amount' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?\z/'], 'concept' => ['required', 'string', 'min:3', 'max:200'], 'due_on' => ['required', 'date_format:Y-m-d'], 'amount' => ['prohibited'], 'issued_on' => ['prohibited']]);

        return response()->json(['data' => $billing->issue(Auth::guard('cloud')->user(), (int) $company, $data)], 201);
    }

    public function entry(Request $r, string $company, string $document, CloudBilling $billing)
    {
        $data = $r->validate($this->common() + ['kind' => ['required', 'in:payment,credit,payment_reversal,credit_reversal'], 'revision' => ['required', 'integer', 'min:1'], 'expected_due' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?\z/'], 'currency' => ['required', 'in:COP,USD,EUR'], 'amount' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?\z/'], 'reason' => ['required', 'string', 'min:3', 'max:500'], 'method' => ['sometimes', 'in:cash,transfer,card,other'], 'reference' => ['sometimes', 'nullable', 'string', 'max:120'], 'occurred_on' => ['sometimes', 'date_format:Y-m-d'], 'target_entry_id' => ['sometimes', 'integer', 'min:1']]);

        return response()->json(['data' => $billing->entry(Auth::guard('cloud')->user(), (int) $company, (int) $document, $data)], 201);
    }

    public function index(Request $r, string $company, CloudBilling $billing)
    {
        $f = $r->validate(['page' => ['sometimes', 'integer', 'min:1'], 'state' => ['sometimes', 'in:all,pending,paid,overdue'], 'from' => ['sometimes', 'date_format:Y-m-d'], 'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return DB::transaction(function () use ($company, $billing, $f) {
            Tenant::findOrFail($company);
            $rows = $this->documents((int) $company, $f, $billing);
            $page = (int) ($f['page'] ?? 1);

            return JsonResource::collection(new LengthAwarePaginator(array_slice($rows, ($page - 1) * 20, 20), count($rows), 20, $page))->response()->header('Cache-Control', 'no-store, private');
        });
    }

    private function documents(int $company, array $f, CloudBilling $billing): array
    {
        $docs = CloudBillingDocument::where('tenant_id', $company)->when($f['from'] ?? null, fn ($q, $v) => $q->where('issued_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('issued_on', '<=', $v))->latest('id')->limit(5001)->get();
        abort_if($docs->count() > 5000, 422, 'Acota el filtro: maximo 5000 documentos.');
        $entries = CloudBillingEntry::where('tenant_id', $company)->whereIn('document_id', $docs->modelKeys())->orderBy('revision')->limit(50001)->get();
        abort_if($entries->count() > 50000, 422, 'Acota el filtro: maximo 50000 movimientos.');
        $groups = $entries->groupBy('document_id');
        $rows = [];
        foreach ($docs as $doc) {
            $state = $billing->snapshot($doc, $groups->get($doc->id, collect()));
            $filter = $f['state'] ?? 'all';
            if ($filter === 'pending' && bccomp($state['due'], '0', 2) === 0 || $filter === 'paid' && bccomp($state['due'], '0', 2) > 0 || $filter === 'overdue' && ! $state['overdue']) {
                continue;
            }
            $rows[] = [...$doc->toArray(), 'code' => 'NC-'.str_pad((string) $doc->id, 6, '0', STR_PAD_LEFT), 'balance' => $state];
        }

        return $rows;
    }

    public function show(Request $r, string $company, string $document, CloudBilling $billing)
    {
        $f = $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DB::transaction(function () use ($company, $document, $billing) {
            $doc = CloudBillingDocument::where('tenant_id', (int) $company)->findOrFail($document);
            $entries = CloudBillingEntry::where('tenant_id', (int) $company)->where('document_id', $doc->id)->latest('revision')->paginate(20);
            $entries->through(fn ($entry) => [...$entry->toArray(), 'reversible_amount' => in_array($entry->kind, ['payment', 'credit'], true) ? $billing->remaining($entry) : '0.00']);

            return response()->json(['data' => [...$doc->toArray(), 'balance' => $billing->snapshot($doc), 'entries' => $entries]])->header('Cache-Control', 'no-store, private');
        });
    }

    public function report(Request $r, string $company, CloudBilling $billing, PaymentWorkbook $workbook)
    {
        $f = $r->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'basis' => ['required', 'in:documents,payments'], 'state' => ['sometimes', 'in:all,pending,paid,overdue']]);
        abort_if(CarbonImmutable::parse($f['from'])->diffInDays(CarbonImmutable::parse($f['to'])) > 365, 422, 'Maximo 366 dias por informe.');

        return DB::transaction(function () use ($company, $billing, $workbook, $f) {
            $tenant = Tenant::findOrFail($company);
            $summary = [];
            $rows = [];
            $add = function (string $currency, string $key, string $amount) use (&$summary, $f) {
                $summary[$currency] ??= ['currency' => $currency, ...array_fill_keys($f['basis'] === 'documents' ? ['billed', 'paid', 'credited', 'due'] : ['paid'], '0.00')];
                $summary[$currency][$key] = bcadd($summary[$currency][$key], $amount, 2);
            };
            if ($f['basis'] === 'documents') {
                $columns = ['Documento interno', 'Emision', 'Vencimiento', 'Concepto', 'Moneda', 'Documentado', 'Cobrado neto actual', 'Ajustado actual', 'Pendiente actual', 'Estado actual'];
                foreach ($this->documents((int) $company, $f, $billing) as $doc) {
                    $s = $doc['balance'];
                    foreach (['billed' => $doc['amount'], 'paid' => $s['paid'], 'credited' => $s['credited'], 'due' => $s['due']] as $k => $v) {
                        $add($doc['currency'], $k, $v);
                    }$rows[] = [$doc['code'], $doc['issued_on'], $doc['due_on'], $doc['concept'], $doc['currency'], $doc['amount'], $s['paid'], $s['credited'], $s['due'], $s['status']];
                }
                $notes = 'Documentos por fecha de emision; saldos y movimientos acumulados actuales. Documentos comerciales internos, sin validez DIAN. Los ajustes no representan dinero recibido.';
            } else {
                $columns = ['Movimiento', 'Documento interno', 'Fecha declarada', 'Tipo', 'Moneda', 'Importe firmado', 'Metodo declarado', 'Referencia declarada', 'Responsable Cloud'];
                $entries = CloudBillingEntry::where('tenant_id', (int) $company)->whereIn('kind', ['payment', 'payment_reversal'])->whereBetween('occurred_on', [$f['from'], $f['to']])->orderBy('id')->limit(50001)->get();
                abort_if($entries->count() > 50000, 422, 'Acota el filtro de movimientos.');
                $documents = CloudBillingDocument::where('tenant_id', (int) $company)->whereIn('id', $entries->pluck('document_id')->unique())->get()->keyBy('id');
                foreach ($entries as $entry) {
                    $doc = $documents[$entry->document_id];
                    $amount = $entry->kind === 'payment' ? $entry->amount : bcsub('0', $entry->amount, 2);
                    $add($doc->currency, 'paid', $amount);
                    $rows[] = [(string) $entry->id, 'NC-'.str_pad((string) $doc->id, 6, '0', STR_PAD_LEFT), $entry->occurred_on, $entry->kind, $doc->currency, $amount, $entry->method ?? 'Reversion de pago', $entry->reference ?? '', (string) $entry->created_by];
                }
                $notes = 'Pagos y reversiones por fecha declarada; registro manual del operador, sin confirmacion bancaria. Importes firmados, monedas separadas. No son ventas de restaurantes.';
            }
            $summary = array_values($summary);
            $all = [['Nexora Cloud - Documento comercial interno'], [$tenant->name], ['Desde', $f['from'], 'Hasta', $f['to']], [$notes]];
            foreach ($summary as $s) {
                $all[] = ['Resumen', $s['currency'], $s['billed'] ?? 'No aplica', $s['paid'], $s['credited'] ?? 'No aplica', $s['due'] ?? 'No aplica'];
            }
            $all[] = $columns;
            array_push($all, ...$rows);

            return response()->json(['company_name' => $tenant->name, 'from' => $f['from'], 'to' => $f['to'], 'basis' => $f['basis'], 'columns' => $columns, 'rows' => $rows, 'summary' => $summary, 'notes' => $notes, 'generated_at' => now()->toISOString(), 'file_name' => 'nexora-cloud-'.$f['basis'].'-'.$f['from'].'-'.$f['to'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($all, 'Pagos')])->header('Cache-Control', 'no-store, private');
        });
    }
}
