<?php

namespace App\Domains\Reporting;

use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;

final class SaleReportScope
{
    public function build(User $actor, array $data): array
    {
        $company = $actor->tenant()->firstOrFail();
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from'], $company->timezone);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to'], $company->timezone);
        abort_unless($from->diffInDays($to) <= 365, 422, 'El reporte admite hasta 366 días.');
        $query = Sale::where('created_at', '>=', $from->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
            ->where('created_at', '<', $to->addDay()->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'))
            ->when($data['branch_id'] ?? null, fn ($q, $id) => $q->where('branch_id', $id))
            ->when($data['channel'] ?? null, fn ($q, $channel) => $q->whereHas('order', fn ($q) => $q->where('channel', $channel)));

        return [$company, $query];
    }
}
