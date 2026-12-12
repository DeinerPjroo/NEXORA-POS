<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Reporting\CommercialDashboard;
use App\Http\Requests\CommercialDashboardRequest;

final class CommercialDashboardController extends Controller
{
    public function show(CommercialDashboardRequest $request, CommercialDashboard $service)
    {
        CloudEntitlements::assertModules($request->user()->tenant_id, ['analytics']);

        return ['data' => $service->read($request->user(), $request->validated())];
    }
}
