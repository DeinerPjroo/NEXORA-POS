<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CommercialWebsite;
use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\CloudWebsite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CommercialWebsiteController extends Controller
{
    public function show(CommercialWebsite $site)
    {
        abort_unless(Schema::hasTable('cloud_websites'), 503, 'Sitio comercial pendiente de activacion.');
        $row = CloudWebsite::find(1);

        return response()->json(['data' => ['revision' => $row?->revision ?? 0, 'draft' => $row?->draft ?? $site->defaults(), 'defaults' => $site->defaults(), 'published_at' => $row?->published_at]])->header('Cache-Control', 'private, no-store');
    }

    public function history(Request $r)
    {
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $rows = CloudAuditLog::where('action', 'cloud.website.command')->latest('id')->paginate(20);
        $rows->through(fn ($row) => ['revision' => $row->context['revision'], 'kind' => $row->context['kind'], 'reason' => $row->context['reason'], 'created_at' => $row->created_at]);

        return response()->json($rows)->header('Cache-Control', 'private, no-store');
    }

    public function preview(Request $r, CommercialWebsite $site)
    {
        $r->validate(['revision' => ['sometimes', 'integer', 'min:1']]);
        $config = CloudWebsite::find(1)?->draft ?? $site->defaults();
        if ($r->filled('revision')) {
            $version = CloudAuditLog::where('action', 'cloud.website.command')->where('context->revision', (int) $r->input('revision'))->firstOrFail();
            $config = $version->context['snapshot'];
        }

        return response()->json(['config' => $config, 'plans' => $site->plans($config), 'policy_hash' => $site->policy($config), 'preview' => true])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $r, CommercialWebsite $site)
    {
        abort_unless(Schema::hasTable('cloud_websites'), 503);
        $data = $r->validate(['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'], 'kind' => ['required', 'in:save,publish'], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'confirmed' => ['required', 'accepted'], 'config' => ['required_if:kind,save', 'prohibited_unless:kind,save', 'array']]);
        $actor = Auth::guard('cloud')->user();
        if ($data['kind'] === 'save') {
            array_walk_recursive($data['config'], function (&$value) {
                if ($value === null) {
                    $value = '';
                }
            });
            $data['config']['featured_plan'] = ($data['config']['featured_plan'] ?? null) ?: null;
            $data['config'] = $site->validate($data['config']);
        }
        $hash = hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));
        $result = DB::transaction(function () use ($actor, $data, $hash, $site) {
            $fresh = CloudUser::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->auth_version === $actor->auth_version && $fresh->canAccess('cloud.website.edit') && ($data['kind'] !== 'publish' || $fresh->canAccess('cloud.website.publish')), 403);
            $receipt = CloudAuditLog::where('cloud_user_id', $fresh->id)->where('action', 'cloud.website.command')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['hash'], $hash), 409, 'La operacion ya tiene otros datos.');

                return $receipt->context['revision'];
            }
            CloudWebsite::insertOrIgnore(['id' => 1, 'revision' => 0, 'draft' => json_encode($site->defaults()), 'created_at' => now(), 'updated_at' => now()]);
            $root = CloudWebsite::whereKey(1)->lockForUpdate()->firstOrFail();
            abort_unless($root->revision === $data['revision'], 409, 'El borrador cambio. Actualiza antes de continuar.');
            if ($data['kind'] === 'save') {
                $root->draft = $data['config'];
            } else {
                $root->published = $site->validate($root->draft);
                $root->published_at = now();
                $root->published_revision = $root->revision + 1;
            }
            $root->revision++;
            $root->save();
            CloudAuditLog::create(['cloud_user_id' => $fresh->id, 'action' => 'cloud.website.command', 'context' => ['operation_id' => $data['operation_id'], 'hash' => $hash, 'revision' => $root->revision, 'kind' => $data['kind'], 'reason' => $data['reason'], 'snapshot' => $root->draft], 'created_at' => now()]);

            return $root->revision;
        }, 3);

        return response()->json(['data' => ['revision' => $result]])->header('Cache-Control', 'private, no-store');
    }
}
