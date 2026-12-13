<?php

namespace App\Http\Controllers;

use App\Domains\Dining\DiningRealtime;
use App\Domains\Kitchen\KitchenRealtime;
use App\Domains\Sales\PaymentsRealtime;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;

final class KitchenRealtimeController extends Controller
{
    public function show(Request $request)
    {
        $dining = $request->routeIs('dining.realtime');
        $payments = $request->routeIs('payments.realtime');
        if ($payments) {
            abort_unless(PaymentsRealtime::allowed($request->user()), 403);
        } else {
            Gate::authorize($dining ? 'dining.view' : 'kitchen.view');
        }
        $data = $request->validate(['branch_id' => ['required', 'integer', 'min:1']]);
        $branch = Branch::whereKey($data['branch_id'])->where('is_active', true)->firstOrFail();
        $config = config('broadcasting.connections.reverb');
        if (config('broadcasting.default') !== 'reverb' || empty($config['key']) || empty($config['secret']) || empty($config['app_id']) || empty($config['options']['host'])) {
            return response()->json(['enabled' => false])->header('Cache-Control', 'no-store');
        }

        return response()->json(['enabled' => true, 'key' => $config['key'], 'host' => $config['options']['host'],
            'port' => (int) $config['options']['port'], 'scheme' => $config['options']['scheme'],
            'channel' => ($payments ? 'payments.' : ($dining ? 'dining.' : 'kitchen.')).$request->user()->tenant_id.'.'.$branch->id])->header('Cache-Control', 'no-store');
    }

    public function authorize(Request $request)
    {
        $channel = $request->input('channel_name');
        $dining = is_string($channel) && str_starts_with($channel, 'private-dining.');
        $payments = is_string($channel) && str_starts_with($channel, 'private-payments.');
        if ($payments) {
            abort_unless(PaymentsRealtime::allowed($request->user()), 403);
        } else {
            Gate::authorize($dining ? 'dining.view' : 'kitchen.view');
        }
        abort_unless(config('broadcasting.default') === 'reverb', 503);
        $request->validate(['socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/', 'max:100'],
            'channel_name' => ['required', 'string', 'regex:/^private-(?:kitchen|dining|payments)\.\d+\.\d+$/', 'max:150']]);

        $broadcaster = Broadcast::connection('reverb');
        $broadcaster->channel('kitchen.{tenant}.{branch}', fn ($user, $tenant, $branch) => KitchenRealtime::authorize($user, $tenant, $branch));

        $broadcaster->channel('dining.{tenant}.{branch}', fn ($user, $tenant, $branch) => DiningRealtime::authorize($user, $tenant, $branch));

        $broadcaster->channel('payments.{tenant}.{branch}', fn ($user, $tenant, $branch) => PaymentsRealtime::authorize($user, $tenant, $branch));

        return $broadcaster->auth($request);
    }
}
