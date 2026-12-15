<?php

namespace App\Domains\Development;

use App\Domains\Sales\SaleBalance;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\InventoryBalance;
use App\Models\InventoryLotBalance;
use App\Models\PaymentEvidence;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;

final class SimulationIntegrity
{
    public function ids(string $batch): array
    {
        $ids = [];
        foreach (AuditLog::where('action', 'simulation.resource')->where('metadata->simulation->batch', $batch)->select('metadata')->cursor() as $row) {
            $m = $row->metadata;
            $ids[$m['resource_table']][(int) $m['resource_id']] = true;
        }

        return array_map(fn ($set) => array_keys($set), $ids);
    }

    public function inspect(string $batch): array
    {
        $ids = $this->ids($batch);
        $counts = array_map('count', $ids);
        $totals = ['sales_total' => '0.0000', 'paid' => '0.0000', 'refunded' => '0.0000', 'net' => '0.0000', 'tips_documented' => '0.0000', 'tips_paid' => '0.0000', 'tips_refunded' => '0.0000'];
        $methods = [];
        foreach (Sale::whereIn('id', $ids['sales'] ?? [])->with('payments', 'refunds')->cursor() as $sale) {
            $balance = app(SaleBalance::class)->amounts($sale);
            if (bccomp($balance['balance_due'], '0', 4) < 0 || bccomp($balance['refunded_amount'], $balance['paid_amount'], 4) > 0) {
                throw new LogicException('Saldo financiero inconsistente en lote.');
            }
            foreach (['sales_total' => $sale->total, 'paid' => $balance['paid_amount'], 'refunded' => $balance['refunded_amount'], 'net' => $balance['net_paid_amount'], 'tips_documented' => $sale->tip_amount] as $k => $v) {
                $totals[$k] = bcadd($totals[$k], $v, 4);
            }
            foreach ($sale->payments as $p) {
                $methods[$p->method_name] = bcadd($methods[$p->method_name] ?? '0', $p->amount, 4);
                $totals['tips_paid'] = bcadd($totals['tips_paid'], $p->tip_allocation_amount ?? '0', 4);
            }
            foreach ($sale->refunds as $r) {
                $totals['tips_refunded'] = bcadd($totals['tips_refunded'], $r->tip_allocation_amount ?? '0', 4);
            }
        }
        foreach (CashSession::whereIn('id', $ids['cash_sessions'] ?? [])->get() as $cash) {
            $expected = $cash->opening_amount;
            foreach (CashMovement::where('cash_session_id', $cash->id)->get() as $m) {
                $expected = $m->type === 'income' ? bcadd($expected, $m->amount, 4) : bcsub($expected, $m->amount, 4);
            }if (bccomp($cash->expected_amount, $expected, 4) !== 0 || ($cash->status === 'closed' && bccomp($cash->difference, '0', 4) !== 0)) {
                throw new LogicException('Arqueo de lote inconsistente.');
            }
        }
        foreach (InventoryBalance::whereIn('inventory_item_id', $ids['inventory_items'] ?? [])->get() as $b) {
            $assigned = '0';
            foreach (InventoryLotBalance::where('branch_id', $b->branch_id)->where('inventory_item_id', $b->inventory_item_id)->get() as $lot) {
                if (bccomp($lot->quantity, '0', 4) < 0) {
                    throw new LogicException('Lote negativo.');
                }$assigned = bcadd($assigned, $lot->quantity, 4);
            }if (bccomp($b->quantity, '0', 4) < 0 || bccomp($assigned, $b->quantity, 4) > 0) {
                throw new LogicException('Existencia de lote inconsistente.');
            }
        }
        foreach (PaymentEvidence::whereIn('id', $ids['payment_evidence'] ?? [])->get() as $e) {
            $path = Storage::disk('payment_evidence')->path($e->stored_path);
            if (! is_file($path) || filesize($path) !== (int) $e->byte_size || ! hash_equals($e->sha256, hash_file('sha256', $path))) {
                throw new LogicException('Comprobante privado no integro.');
            }
        }
        $orphans = 0;
        $constraints = DB::select('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,ORDINAL_POSITION FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION', [DB::getDatabaseName()]);
        $groups = [];
        foreach ($constraints as $c) {
            $groups[$c->TABLE_NAME.'|'.$c->CONSTRAINT_NAME][] = $c;
        }
        foreach ($groups as $cols) {
            $c = $cols[0];
            $on = [];
            $notnull = [];
            foreach ($cols as $v) {
                $on[] = 'a.`'.$v->COLUMN_NAME.'`=b.`'.$v->REFERENCED_COLUMN_NAME.'`';
                $notnull[] = 'a.`'.$v->COLUMN_NAME.'` IS NOT NULL';
            }$orphans += (int) DB::selectOne('SELECT COUNT(*) AS n FROM `'.$c->TABLE_NAME.'` a LEFT JOIN `'.$c->REFERENCED_TABLE_NAME.'` b ON '.implode(' AND ', $on).' WHERE '.implode(' AND ', $notnull).' AND b.`'.$c->REFERENCED_COLUMN_NAME.'` IS NULL')->n;
        }
        if ($orphans) {
            throw new LogicException('Referencias huerfanas detectadas.');
        }

        return ['ok' => true, 'batch' => $batch, 'counts' => $counts, 'financial' => $totals, 'payments_by_method' => $methods, 'foreign_keys_checked' => count($groups), 'orphans' => $orphans, 'database_port' => (int) DB::connection()->getConfig('port'), 'generated_orders' => $counts['orders'] ?? 0];
    }
}
