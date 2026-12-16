<?php

namespace App\Domains\Cloud;

use App\Models\CloudAuditLog;
use App\Models\CloudBillingDocument;
use App\Models\CloudBillingEntry;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudUser;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CloudBilling
{
    public const PERMISSIONS = ['issue' => 'cloud.billing.issue', 'payment' => 'cloud.billing.payments', 'credit' => 'cloud.billing.adjust', 'payment_reversal' => 'cloud.billing.adjust', 'credit_reversal' => 'cloud.billing.adjust'];

    public function snapshot(CloudBillingDocument $document, $entries = null): array
    {
        $entries ??= CloudBillingEntry::where('tenant_id', $document->tenant_id)->where('document_id', $document->id)->orderBy('revision')->limit(50001)->get();
        abort_if($entries->count() > 50000, 422, 'Acota la consulta financiera.');
        $paid = '0.00';
        $credit = '0.00';
        $revision = 1;
        foreach ($entries as $entry) {
            $revision = max($revision, $entry->revision);
            match ($entry->kind) {
                'payment' => $paid = bcadd($paid, $entry->amount, 2),
                'payment_reversal' => $paid = bcsub($paid, $entry->amount, 2),
                'credit' => $credit = bcadd($credit, $entry->amount, 2),
                'credit_reversal' => $credit = bcsub($credit, $entry->amount, 2),
                default => throw new \LogicException('Movimiento SaaS desconocido.'),
            };
        }
        $due = bcsub(bcsub($document->amount, $credit, 2), $paid, 2);
        abort_if(bccomp($paid, '0', 2) < 0 || bccomp($credit, '0', 2) < 0 || bccomp($due, '0', 2) < 0, 409, 'El documento requiere revision financiera.');

        return ['revision' => $revision, 'paid' => $paid, 'credited' => $credit, 'due' => $due, 'status' => bccomp($due, '0', 2) === 0 ? (bccomp($credit, '0', 2) > 0 ? 'settled' : 'paid') : (bccomp($paid, '0', 2) > 0 ? 'partial' : 'pending'), 'overdue' => bccomp($due, '0', 2) > 0 && $document->due_on < CarbonImmutable::now($document->timezone)->toDateString()];
    }

    public function issue(CloudUser $actor, int $company, array $data): array
    {
        return $this->mutate($actor, $company, 'issue', $data, function () use ($actor, $company, $data) {
            $period = CloudSubscriptionEvent::where('tenant_id', $company)->lockForUpdate()->findOrFail($data['source_event_id']);
            abort_unless($period->schema_version === 1 && $period->currency === $data['expected_currency'] && bccomp($period->amount, self::money($data['expected_amount']), 2) === 0, 409, 'Las condiciones contractuales no coinciden.');
            abort_if(CloudBillingDocument::where('tenant_id', $company)->where('source_event_id', $period->id)->exists(), 409, 'Este periodo ya tiene un documento comercial.');
            $today = CarbonImmutable::now($period->timezone)->toDateString();
            abort_unless($data['due_on'] >= $today, 422, 'El vencimiento no puede preceder la emision.');
            $document = CloudBillingDocument::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $company, 'source_event_id' => $period->id, 'company_name' => $period->company_name, 'concept' => $data['concept'], 'currency' => $period->currency, 'amount' => $period->amount, 'timezone' => $period->timezone, 'issued_on' => $today, 'due_on' => $data['due_on'], 'period_from' => $period->starts_at, 'period_to' => $period->ends_at, 'contract_snapshot' => ['subscription_id' => $period->cloud_subscription_id, 'plan_id' => $period->cloud_plan_id, 'plan_version_id' => $period->cloud_plan_version_id, 'revision' => $period->revision, 'cycle' => $period->cycle, 'amount' => $period->amount, 'currency' => $period->currency], 'observations' => $data['observations'], 'created_by' => $actor->id, 'created_at' => now()]);

            return ['id' => $document->id];
        });
    }

    public function entry(CloudUser $actor, int $company, int $id, array $data): array
    {
        $kind = $data['kind'];

        return $this->mutate($actor, $company, $kind, [...$data, 'document_id' => $id], function () use ($actor, $company, $id, $data, $kind) {
            $document = CloudBillingDocument::where('tenant_id', $company)->lockForUpdate()->findOrFail($id);
            $state = $this->snapshot($document);
            abort_unless($state['revision'] === (int) $data['revision'] && bccomp($state['due'], $data['expected_due'], 2) === 0 && $document->currency === $data['currency'], 409, 'El documento o su saldo cambiaron.');
            $amount = self::money($data['amount']);
            abort_unless(bccomp($amount, '0', 2) > 0, 422, 'El importe debe ser positivo.');
            $target = null;
            $method = null;
            $reference = null;
            if (in_array($kind, ['payment', 'credit'], true)) {
                abort_unless(bccomp($amount, $state['due'], 2) <= 0, 422, 'El importe supera el saldo pendiente.');
                abort_if(isset($data['target_entry_id']), 422, 'La operacion no admite un movimiento de origen.');
                if ($kind === 'payment') {
                    abort_unless(isset($data['method']), 422, 'Selecciona el metodo de pago.');
                    $method = $data['method'];
                    $reference = trim($data['reference'] ?? '') ?: null;
                    abort_unless($method === 'cash' || $reference !== null, 422, 'Indica la referencia declarada del pago.');
                } else {
                    abort_if(isset($data['method']) || isset($data['reference']), 422, 'Un ajuste no registra dinero recibido.');
                }
            } else {
                abort_unless(isset($data['target_entry_id']), 422, 'Selecciona el movimiento original.');
                $target = CloudBillingEntry::where('tenant_id', $company)->where('document_id', $id)->findOrFail($data['target_entry_id']);
                abort_unless($kind === $target->kind.'_reversal', 422, 'La reversion no corresponde al movimiento original.');
                abort_unless(bccomp($amount, $this->remaining($target), 2) <= 0, 422, 'La reversion supera el remanente original.');
                abort_if(isset($data['method']) || isset($data['reference']), 422, 'La reversion conserva el movimiento original.');
            }
            abort_if($kind !== 'payment' && isset($data['occurred_on']), 422, 'Ajustes y reversiones se registran con la fecha actual.');
            $today = CarbonImmutable::now($document->timezone)->toDateString();
            $date = $kind === 'payment' ? ($data['occurred_on'] ?? $today) : $today;
            abort_unless($date >= $document->issued_on && $date <= $today, 422, 'La fecha debe estar entre la emision y hoy.');
            $entry = CloudBillingEntry::create(['tenant_id' => $company, 'document_id' => $id, 'target_entry_id' => $target?->id, 'revision' => $state['revision'] + 1, 'kind' => $kind, 'amount' => $amount, 'method' => $method, 'reference' => $reference, 'occurred_on' => $date, 'reason' => $data['reason'], 'observations' => $data['observations'], 'created_by' => $actor->id, 'created_at' => now()]);

            return ['id' => $id, 'entry_id' => $entry->id];
        });
    }

    public function remaining(CloudBillingEntry $entry): string
    {
        $rows = CloudBillingEntry::where('tenant_id', $entry->tenant_id)->where('document_id', $entry->document_id)->where('target_entry_id', $entry->id)->limit(50001)->get();
        abort_if($rows->count() > 50000, 422, 'El historial requiere una consulta acotada.');
        $reversed = '0.00';
        foreach ($rows as $row) {
            $reversed = bcadd($reversed, $row->amount, 2);
        }
        $remaining = bcsub($entry->amount, $reversed, 2);
        abort_if(bccomp($remaining, '0', 2) < 0, 409, 'El movimiento requiere revision.');

        return $remaining;
    }

    private static function money(string $amount): string
    {
        abort_unless(preg_match('/\A(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?\z/', $amount), 422, 'Indica un importe decimal exacto con hasta dos decimales.');

        return bcadd($amount, '0', 2);
    }

    private function mutate(CloudUser $actor, int $company, string $action, array $data, callable $apply): array
    {
        abort_unless(filter_var($data['confirmed'] ?? false, FILTER_VALIDATE_BOOLEAN), 422, 'Confirma la operacion comercial.');
        $permission = self::PERMISSIONS[$action] ?? throw new \LogicException('Operacion SaaS desconocida.');
        $uuid = $data['operation_id'];
        $hash = hash_hmac('sha256', json_encode([$company, $action, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($actor, $company, $permission, $uuid, $hash, $action, $apply) {
            $fresh = CloudUser::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->is_active && $fresh->auth_version === $actor->auth_version, 401);
            abort_unless($fresh->canAccess($permission), 403);
            Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.billing.'.$action)->where('context->operation_id', $uuid)->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $hash), 409, 'La operacion ya fue usada con otros datos.');

                return $receipt->context['result'];
            }
            $result = $apply();
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.billing.'.$action, 'context' => ['tenant_id' => $company, 'operation_id' => $uuid, 'fingerprint' => $hash, 'result' => $result], 'created_at' => now()]);

            return $result;
        });
    }
}
