<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudBilling;
use App\Http\Controllers\Controller;
use App\Models\CloudBillingDocument;
use App\Models\CloudBillingEntry;
use App\Models\CloudSubscriptionEvent;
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
            $daily = [];
            $addDay = function (string $currency, string $date, string $key, string $amount) use (&$daily) {
                $daily[$currency][$date] ??= ['day' => $date, 'billed' => '0.00', 'received' => '0.00', 'reversed' => '0.00', 'net_received' => '0.00'];
                $daily[$currency][$date][$key] = bcadd($daily[$currency][$date][$key], $amount, 2);
            };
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
                    $addDay($currency, $doc->issued_on, 'billed', $doc->amount);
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
                        $addDay($currency, $entry->occurred_on, 'received', $entry->amount);
                    }
                    if ($entry->kind === 'payment_reversal') {
                        $row['reversed'] = bcadd($row['reversed'], $entry->amount, 2);
                        $addDay($currency, $entry->occurred_on, 'reversed', $entry->amount);
                    }
                }
                $row['net_received'] = bcsub($row['received'], $row['reversed'], 2);
                unset($row);
            }
            ksort($rows);
            $evolution = [];
            foreach (array_keys($rows) as $currency) {
                $days = [];
                for ($date = CarbonImmutable::parse($f['from']); $date->toDateString() <= $f['to']; $date = $date->addDay()) {
                    $day = $date->toDateString();
                    $value = $daily[$currency][$day] ?? ['day' => $day, 'billed' => '0.00', 'received' => '0.00', 'reversed' => '0.00', 'net_received' => '0.00'];
                    $value['net_received'] = bcsub($value['received'], $value['reversed'], 2);
                    $days[] = $value;
                }
                $evolution[] = ['currency' => $currency, 'days' => $days];
            }

            // Current contractual coverage survives a stopped renewal or restricted access.
            // It is a contractual run rate, never a forecast of renewals or cash received.
            $periods = CloudSubscriptionEvent::where('starts_at', '<=', now())->where('ends_at', '>', now())->orderByDesc('revision')->orderByDesc('id')->limit(50001)->get();
            abort_if($periods->count() > 50000, 422, 'El volumen contractual requiere una consulta acotada.');
            $contracts = [];
            $excluded = 0;
            foreach ($periods->unique('cloud_subscription_id') as $period) {
                if ($period->schema_version !== 1 || ! in_array($period->cycle, ['monthly', 'annual'], true)) {
                    $excluded++;

                    continue;
                }
                $currency = $period->currency;
                $contracts[$currency] ??= ['currency' => $currency, 'monthly' => '0.00', 'annual' => '0.00', 'contracts' => 0];
                $contracts[$currency][$period->cycle] = bcadd($contracts[$currency][$period->cycle], $period->amount, 2);
                $contracts[$currency]['contracts']++;
            }
            ksort($contracts);
            foreach ($contracts as &$contract) {
                $monthly = bcadd($contract['monthly'], bcdiv($contract['annual'], '12', 8), 8);
                $contract['mrr'] = bcadd($monthly, '0.005', 2);
                $contract['arr'] = bcadd(bcmul($contract['monthly'], '12', 2), $contract['annual'], 2);
                unset($contract['monthly'], $contract['annual']);
            }
            unset($contract);

            return response()->json(['from' => $f['from'], 'to' => $f['to'], 'generated_at' => now()->toISOString(), 'currencies' => array_values($rows), 'contractual' => array_values($contracts), 'excluded_current_periods' => $excluded, 'evolution' => $evolution])->header('Cache-Control', 'no-store, private');
        });
    }
}
