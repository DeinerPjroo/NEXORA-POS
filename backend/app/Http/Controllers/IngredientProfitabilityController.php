<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\IngredientProfitability;
use App\Domains\Reporting\IngredientProfitabilityExport;
use App\Domains\Reporting\ProfitabilityPeriodComparison;
use App\Http\Requests\IngredientProfitabilityRequest;

final class IngredientProfitabilityController extends Controller
{
    public function __invoke(IngredientProfitabilityRequest $r, IngredientProfitability $s)
    {
        CloudEntitlements::assertModules($r->user()->tenant_id, ['analytics', 'costs']);
        $data = $r->validated();
        $report = app(ProfitabilityPeriodComparison::class)->read($r->user(), $data, $s);

        return ($data['export'] ?? false) ? app(IngredientProfitabilityExport::class)->build($report) : $report;
    }
}
