<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Identity\RegisterCompany;
use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\CloudLead;
use App\Models\CloudUser;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class CommercialLeadController extends Controller
{
    public function history(Request $r, string $lead)
    {
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        $row = CloudLead::findOrFail((int) $lead);
        $events = CloudAuditLog::where('action', 'cloud.leads.command')->where('context->lead_id', $row->id)->latest('id')->paginate(20);
        $actors = CloudUser::whereIn('id', $events->pluck('cloud_user_id'))->pluck('name', 'id');
        $events->through(fn ($event) => ['id' => $event->id, 'before' => $event->context['before'], 'after' => $event->context['after'], 'reason' => $event->context['reason'], 'created_at' => $event->created_at, 'actor' => ['id' => $event->cloud_user_id, 'name' => $actors[$event->cloud_user_id] ?? null]]);
        CloudAuditLog::create(['cloud_user_id' => Auth::guard('cloud')->id(), 'action' => 'cloud.leads.history.view', 'context' => ['lead_id' => $row->id, 'page' => $events->currentPage()], 'created_at' => now()]);

        return response()->json($events)->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $r)
    {
        $f = $r->validate(['page' => ['sometimes', 'integer', 'min:1'], 'status' => ['nullable', 'in:new,contacted,qualified,closed,lost,converted']]);
        CloudAuditLog::create(['cloud_user_id' => Auth::guard('cloud')->id(), 'action' => 'cloud.leads.view', 'context' => ['page' => (int) ($f['page'] ?? 1), 'status' => $f['status'] ?? null], 'created_at' => now()]);

        return response()->json(CloudLead::when($f['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->latest('id')->paginate(20))->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $r, string $lead)
    {
        $data = $r->validate(['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:5', 'max:500'], 'kind' => ['required', 'in:state,convert'], 'status' => ['required_if:kind,state', 'prohibited_unless:kind,state', 'in:contacted,qualified,closed,lost'], 'password' => ['required_if:kind,convert', 'prohibited_unless:kind,convert', 'string', 'min:12', 'max:128'], 'owner_email' => ['required_if:kind,convert', 'prohibited_unless:kind,convert', 'email', 'max:150'], 'confirmed' => ['required', 'accepted']]);
        $actor = Auth::guard('cloud')->user();
        $hash = hash_hmac('sha256', json_encode([...$data, 'lead_id' => (int) $lead], JSON_THROW_ON_ERROR), config('app.key'));
        $id = DB::transaction(function () use ($actor, $lead, $data, $hash) {
            $fresh = CloudUser::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->canAccess('cloud.leads.manage') && $fresh->auth_version === $actor->auth_version && ($data['kind'] !== 'convert' || $fresh->canAccess('cloud.companies.manage')), 403);
            $receipt = CloudAuditLog::where('cloud_user_id', $fresh->id)->where('action', 'cloud.leads.command')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['hash'], $hash), 409);

                return $receipt->context['lead_id'];
            }
            $row = CloudLead::whereKey((int) $lead)->lockForUpdate()->firstOrFail();
            abort_unless($row->revision === $data['revision'] && ! $row->converted_tenant_id, 409, 'El prospecto cambio o ya fue convertido.');
            $before = $row->status;
            if ($data['kind'] === 'convert') {
                abort_unless($row->status === 'qualified', 422, 'Califica el prospecto antes de crear la empresa.');
                abort_if(User::where('email', $data['owner_email'])->exists(), 422, 'Ese correo ya tiene una cuenta. No se modificara.');
                $contact = $row->contact;
                $owner = app(RegisterCompany::class)->execute(['company_name' => $contact['establishment'], 'business_type' => 'restaurant', 'branch_name' => 'Sede principal', 'name' => $contact['name'], 'email' => $data['owner_email'], 'password' => $data['password']]);
                $row->converted_tenant_id = $owner->tenant_id;
                $row->status = 'converted';
            } else {
                $row->status = $data['status'];
            }
            $row->revision++;
            $row->save();
            CloudAuditLog::create(['cloud_user_id' => $fresh->id, 'action' => 'cloud.leads.command', 'context' => ['operation_id' => $data['operation_id'], 'hash' => $hash, 'lead_id' => $row->id, 'before' => $before, 'after' => $row->status, 'tenant_id' => $row->converted_tenant_id, 'reason' => $data['reason']], 'created_at' => now()]);

            return $row->id;
        });

        return response()->json(['data' => ['id' => $id]])->header('Cache-Control', 'private, no-store');
    }
}
