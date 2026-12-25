<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudOfflineAdministration;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

final class CloudOfflineController extends Controller
{
    public function keyAction(Request $request, string $action, CloudOfflineAdministration $admin)
    {
        return response()->json(['data' => $admin->execute($request, 'key.'.$action, null, $request->all())]);
    }

    public function action(Request $request, string $company, string $action, CloudOfflineAdministration $admin)
    {
        return response()->json(['data' => $admin->execute($request, $action, (int) $company, $request->all())]);
    }

    public function keys(Request $request, CloudOfflineAdministration $admin)
    {
        return response()->json(['data' => $admin->inspect($request)])->header('Cache-Control', 'no-store, private');
    }

    public function index(Request $request, string $company, CloudOfflineAdministration $admin)
    {
        return response()->json(['data' => $admin->inspect($request, (int) $company)])->header('Cache-Control', 'no-store, private');
    }

    public function history(Request $request, string $company, string $installation, CloudOfflineAdministration $admin)
    {
        return response()->json(['data' => $admin->inspect($request, (int) $company, $installation)])->header('Cache-Control', 'no-store, private');
    }

    public function manifest(Request $request, string $company, string $installation, string $revision, CloudOfflineAdministration $admin)
    {
        return response()->json(['data' => $admin->manifest($request, (int) $company, $installation, (int) $revision)])->header('Cache-Control', 'no-store, private');
    }
}
