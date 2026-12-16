<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudBilling;
use App\Http\Controllers\Controller;
use App\Models\CloudBillingDocument;
use App\Models\CloudBillingEntry;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CloudDashboardController extends Controller
{
    public function __invoke(Request $request, CloudBilling $billing)
    {
        $f = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        abort_if(CarbonImmutable::parse($f['from'])->diffInDays(CarbonImmutable::parse($f['to'])) > 366, 422, 'Consulta hasta 366 dias.');

        return DB::transaction(function () use ($f, $billing) {
            $docs = CloudBillingDocument::orderBy('id')->limit(5001)->get();
            abort_if($docs->count() > 5000, 422, 'El volumen requiere una consulta acotada por empresa.');
            $entries = CloudBillingEntry::orderBy('id')->limit(50001)->get();
            abort_if($entries->count() > 50000, 422, 'El volumen requiere una consulta acotada por empresa.');
            $groups = $entries->groupBy('document_id');
            $rows = [];
            foreach ($docs as $doc) {
                $currency = $doc->currency;
                $rows[$currency] ??= ['currency' => $currency, 'billed' => '0.00', 'received' => '0.00', 'reversed' => '0.00', 'net_received' => '0.00', 'outstanding' => '0.00', 'overdue' => '0.00', 'documents' => 0];
                $row = &$rows[$currency];
                $state = $billing->snapshot($doc, $groups->get($doc->id, collect()));
                $row['outstanding'] = bcadd($row['outstanding'], $state['due'], 2);
                if ($state['overdue']) {
                    $row['overdue'] = bcadd($row['overdue'], $state['due'], 2);
                }
                if ($doc->issued_on >= $f['from'] && $doc->issued_on <= $f['to']) {
                    $row['billed'] = bcadd($row['billed'], $doc->amount, 2);
                    $row['documents']++;
                }
                foreach ($groups->get($doc->id, collect()) as $entry) {
                    if ($entry->tenant_id !== $doc->tenant_id) {
                        abort(409, 'Historial inconsistente.');
                    }
                    if ($entry->occurred_on < $f['from'] || $entry->occurred_on > $f['to']) {
                        continue;
                    }
                    if ($entry->kind === 'payment') {
                        $row['received'] = bcadd($row['received'], $entry->amount, 2);
                    }
                    if ($entry->kind === 'payment_reversal') {
                        $row['reversed'] = bcadd($row['reversed'], $entry->amount, 2);
                    }
                }
                $row['net_received'] = bcsub($row['received'], $row['reversed'], 2);
                unset($row);
            }
            ksort($rows);

            return response()->json(['from' => $f['from'], 'to' => $f['to'], 'generated_at' => now()->toISOString(), 'currencies' => array_values($rows)])->header('Cache-Control', 'no-store, private');
        });
    }
}
