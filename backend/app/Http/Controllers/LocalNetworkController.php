<?php

namespace App\Http\Controllers;

use App\Domains\Identity\LocalNetwork;
use Illuminate\Http\Request;

final class LocalNetworkController
{
    public function index(Request $r, LocalNetwork $s)
    {
        return response()->json(['installation' => config('local_server.installation'), 'branch_id' => config('local_server.branch'), 'ca_fingerprint' => config('local_server.ca_fingerprint'), 'url' => config('local_server.public_url'), 'links' => $s->listing($r->user()), 'events' => $s->history($r->user())])->header('Cache-Control', 'no-store');
    }

    public function invite(Request $r, LocalNetwork $s)
    {
        return response()->json($s->invite($r->user(), $r->validate(['idempotency_key' => 'required|uuid', 'tenant_id' => 'prohibited', 'branch_id' => 'prohibited'])))->header('Cache-Control', 'no-store');
    }

    public function change(Request $r, LocalNetwork $s)
    {
        $v = $r->validate(['id' => 'required|uuid', 'revision' => 'required|integer|min:1', 'action' => 'required|in:approve,deny,revoke', 'idempotency_key' => 'required|uuid', 'tenant_id' => 'prohibited', 'branch_id' => 'prohibited']);
        $v = $s->change($r->user(), $v);

        return response()->json(['id' => $v->public_id, 'state' => $v->state, 'revision' => $v->revision]);
    }

    public function request(Request $r, LocalNetwork $s)
    {
        return response()->json($s->request($r->validate(['id' => 'required|uuid', 'installation' => 'required|uuid', 'secret' => 'required|regex:/\A[a-f0-9]{64}\z/', 'request_key' => 'required|uuid', 'device_uuid' => 'required|uuid', 'name' => 'required|string|max:80', 'tenant_id' => 'prohibited', 'branch_id' => 'prohibited'])))->header('Cache-Control', 'no-store');
    }

    private function claim(Request $r): array
    {
        return $r->validate(['id' => 'required|uuid', 'installation' => 'required|uuid', 'claim_secret' => 'required|regex:/\A[a-f0-9]{64}\z/', 'tenant_id' => 'prohibited', 'branch_id' => 'prohibited']);
    }

    public function status(Request $r, LocalNetwork $s)
    {
        return response()->json($s->status($this->claim($r)))->header('Cache-Control', 'no-store');
    }

    public function complete(Request $r, LocalNetwork $s)
    {
        $v = $s->complete($this->claim($r));

        return response()->json(['paired' => true, 'grants_business_access' => false])->withCookie(cookie(LocalNetwork::COOKIE, $v['credential'], 1440, '/', null, true, true, false, 'strict'));
    }

    public function whoami(Request $r, LocalNetwork $s)
    {
        $device = $s->device($r->cookie(LocalNetwork::COOKIE));
        abort_unless($device, 403);

        return response()->json(['paired' => true, 'authenticated' => true, 'installation' => config('local_server.installation'), 'device' => $device->device_uuid, 'grants_business_access' => false])->header('Cache-Control', 'no-store');
    }
}
