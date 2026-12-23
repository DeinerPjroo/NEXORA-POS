<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudMultiFactor;
use App\Rules\PasswordByteLength;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class CloudMfaController
{
    public function state(CloudMultiFactor $s)
    {
        return response()->json($s->state(Auth::guard('cloud')->user()))->header('Cache-Control', 'no-store');
    }

    public function change(Request $r, CloudMultiFactor $s, string $action)
    {
        abort_unless(in_array($action, ['begin', 'enable', 'renew', 'disable'], true), 404);
        $d = $r->validate(['current_password' => ['required', 'string', 'max:72', new PasswordByteLength], 'revision' => 'required|integer|min:1', 'pending_id' => ($action === 'enable' ? 'required' : 'sometimes').'|uuid', 'credential' => ($action === 'begin' ? 'sometimes' : 'required').'|string|max:80', 'method' => 'sometimes|in:totp,recovery']);
        try {
            return response()->json($s->change($r, $action, $d))->header('Cache-Control', 'no-store');
        } catch (ValidationException $e) {
            $s->audit(Auth::guard('cloud')->user(), 'change_rejected');
            throw $e;
        }
    }
}
