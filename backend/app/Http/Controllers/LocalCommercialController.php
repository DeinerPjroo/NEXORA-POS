<?php

namespace App\Http\Controllers;

use App\Domains\Identity\LocalCommercialView;
use App\Domains\Identity\OfflineRuntimeLicense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class LocalCommercialController extends Controller
{
    public function show(Request $request, OfflineRuntimeLicense $service)
    {
        Gate::authorize('branches.manage');
        // Read-only owner diagnostics remain available in quarantine. This never
        // authorizes a local session, business operation or supervisor command.
        $state = $service->operationalStatus($request->user());

        $branchName = DB::table('branches')->where('tenant_id', $request->user()->tenant_id)->where('id', config('local_server.branch'))->value('name');

        return response()->json(['data' => LocalCommercialView::project($state, $request->user()->tenant->name, config('local_server.branch'), config('local_server.installation'), $branchName)])->header('Cache-Control', 'no-store, private');
    }
}
