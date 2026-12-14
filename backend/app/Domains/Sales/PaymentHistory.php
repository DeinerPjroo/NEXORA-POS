<?php

namespace App\Domains\Sales;

use App\Domains\Catalog\CatalogSearch;
use App\Models\CashSession;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class PaymentHistory
{
    public function query(User $actor, array $data): Builder
    {
        if (! empty($data['cash_session_id'])) {
            Gate::authorize('cash.view');
            CashSession::findOrFail($data['cash_session_id']);
        }
        $query = Payment::with(['sale:id,tenant_id,branch_id,branch_name,receipt_number,currency,status,revision', 'account:id,tenant_id,label', 'refunds:id,tenant_id,payment_id,amount', 'latestReview'])
            ->when($data['cash_session_id'] ?? null, fn ($q, $id) => $q->where('cash_session_id', $id))
            ->when($data['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id))
            ->when($data['method_kind'] ?? null, fn ($q, $kind) => $q->where('method_kind', $kind))
            ->when($data['reference'] ?? null, fn ($q, $value) => $q->whereRaw("reference LIKE ? ESCAPE '!'", [CatalogSearch::pattern($value)]));
        if ($actor->hasPermission('payments.evidence.view')) {
            $query->with('evidenceLink:id,tenant_id,payment_id,evidence_id');
        }
        if (! empty($data['review_status'])) {
            app(PaymentReviewState::class)->filter($query, $data['review_status']);
        }
        // Los timestamps SQL siguen la zona de aplicación existente, no asumir UTC.
        $timezone = $actor->tenant()->firstOrFail()->timezone;
        foreach (['from', 'to'] as $bound) {
            if (! empty($data[$bound])) {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $data[$bound], $timezone);
                $date = ($bound === 'to' ? $date->addDay() : $date)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s');
                $query->where('created_at', $bound === 'to' ? '<' : '>=', $date);
            }
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    public function page(User $actor, array $data): array
    {
        $timezone = $actor->tenant()->firstOrFail()->timezone;
        $page = $this->query($actor, $data)->paginate($data['per_page'] ?? 20);

        return ['page' => $page, 'summary' => $this->summarize($page->getCollection()), 'timezone' => $timezone];
    }

    public function summarize(Collection $payments): array
    {
        $summary = [];
        foreach ($payments as $payment) {
            $currency = $payment->sale->currency;
            $summary[$currency] ??= ['currency' => $currency, 'count' => 0, 'applied_amount' => '0.0000', 'refunded_amount' => '0.0000', 'net_paid_amount' => '0.0000'];
            foreach (app(PaymentBalance::class)->amounts($payment) as $name => $amount) {
                $summary[$currency][$name] = bcadd($summary[$currency][$name], $amount, 4);
            }
            $summary[$currency]['count']++;
        }

        return array_values($summary);
    }
}
