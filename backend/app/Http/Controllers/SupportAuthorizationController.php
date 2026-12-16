<?php

namespace App\Http\Controllers;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\SupportAuthorization;
use App\Models\SupportEvent;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

final class SupportAuthorizationController extends Controller
{
    private function ready(): void
    {
        abort_unless(Schema::hasTable('support_authorizations'), 503, 'El diagnostico temporal esta pendiente de activacion.');
    }

    private function ticket(User|CloudUser $actor, int $id): SupportTicket
    {
        $ticket = SupportTicket::when($actor instanceof User, fn ($q) => $q->where('tenant_id', $actor->tenant_id))->findOrFail($id);
        if ($actor instanceof User) {
            abort_unless($actor->is_active && $actor->hasPermission('support.view') && $actor->canAccessBranch($ticket->branch_id), 403);
        } else {
            abort_unless($actor->canAccess('cloud.support.view'), 403);
        }

        return $ticket;
    }

    // Never changes TenantContext, authentication guards or restaurant permissions.
    private function effective(SupportAuthorization $grant, SupportTicket $ticket): bool
    {
        if ($grant->revoked_at || $grant->expires_at->lte(now()) || in_array($ticket->status, ['resolved', 'closed'], true) || (int) $ticket->assigned_to !== (int) $grant->cloud_user_id) {
            return false;
        }
        $technician = CloudUser::find($grant->cloud_user_id);
        $grantor = User::where('tenant_id', $ticket->tenant_id)->find($grant->granted_by);
        if (! $technician || ! $technician->canAccess('cloud.support.manage') || (int) $technician->auth_version !== (int) $grant->cloud_auth_version || ! $grantor || ! $grantor->is_active || (int) $grantor->mfa_version !== (int) $grant->grantor_mfa_version || ! $grantor->canAccessBranch($ticket->branch_id)) {
            return false;
        }
        $keys = DB::table('role_permission')->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')->where('role_permission.tenant_id', $ticket->tenant_id)->where('role_permission.role_id', $grantor->role_id)->whereIn('permissions.key', ['support.view', 'support.authorize'])->pluck('permissions.key');

        return $keys->unique()->count() === 2 && DB::table('branches')->where('tenant_id', $ticket->tenant_id)->where('id', $ticket->branch_id)->where('is_active', true)->exists();
    }

    public function index(Request $r, string $ticket)
    {
        return $this->listing((int) $ticket, false);
    }

    public function cloudIndex(Request $r, string $ticket)
    {
        return $this->listing((int) $ticket, true);
    }

    private function listing(int $id, bool $cloud)
    {
        $this->ready();
        $actor = $cloud ? Auth::guard('cloud')->user() : Auth::user();
        $ticket = $this->ticket($actor, $id);
        $grants = SupportAuthorization::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $id)->latest('id')->limit(20)->get();

        return response()->json(['data' => $grants->map(fn ($grant) => ['id' => $grant->id, 'scope' => $grant->scope, 'reason' => $grant->reason, 'cloud_user_id' => $grant->cloud_user_id, 'created_at' => $grant->created_at, 'expires_at' => $grant->expires_at, 'revoked_at' => $grant->revoked_at, 'effective' => $this->effective($grant, $ticket)])])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $r, string $ticket)
    {
        $this->ready();
        Gate::authorize('support.authorize');
        $actor = Auth::user();
        $id = (int) $ticket;
        $data = $r->validate(['idempotency_key' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'kind' => ['required', 'in:grant,revoke'], 'minutes' => ['required_if:kind,grant', 'prohibited_unless:kind,grant', 'integer', 'in:15,30,60'], 'grant_id' => ['required_if:kind,revoke', 'prohibited_unless:kind,revoke', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:5', 'max:250'], 'scope' => ['prohibited'], 'tenant_id' => ['prohibited'], 'cloud_user_id' => ['prohibited']]);
        $grant = DB::transaction(function () use ($actor, $id, $data) {
            Tenant::whereKey($actor->tenant_id)->lockForUpdate()->firstOrFail();
            $fresh = User::where('tenant_id', $actor->tenant_id)->findOrFail($actor->id);
            abort_unless($fresh->is_active && $fresh->mfa_version === $actor->mfa_version && $fresh->hasPermission('support.authorize'), 403);
            $ticket = $this->ticket($fresh, $id);

            return app(IdempotentOperation::class)->run($fresh, 'support.authorization', [...$data, 'ticket_id' => $id], SupportAuthorization::class, function () use ($fresh, $ticket, $data) {
                abort_unless($ticket->revision === $data['revision'], 409, 'La solicitud cambio. Actualiza antes de continuar.');
                if ($data['kind'] === 'grant') {
                    abort_if(in_array($ticket->status, ['resolved', 'closed'], true), 422, 'Reabre la solicitud antes de autorizar.');
                    $technician = CloudUser::find($ticket->assigned_to);
                    abort_unless($technician && $technician->canAccess('cloud.support.manage'), 422, 'Un tecnico activo debe tomar la solicitud primero.');
                    abort_unless(DB::table('branches')->where('tenant_id', $ticket->tenant_id)->where('id', $ticket->branch_id)->where('is_active', true)->exists(), 403);
                    abort_if(SupportAuthorization::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $ticket->id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists(), 409, 'Revoca la autorizacion anterior antes de crear otra.');
                    $grant = SupportAuthorization::create(['tenant_id' => $ticket->tenant_id, 'ticket_id' => $ticket->id, 'granted_by' => $fresh->id, 'cloud_user_id' => $technician->id, 'cloud_auth_version' => (int) $technician->auth_version, 'grantor_mfa_version' => (int) $fresh->mfa_version, 'scope' => 'technical_summary', 'reason' => $data['reason'], 'expires_at' => now()->addMinutes($data['minutes'])]);
                } else {
                    $grant = SupportAuthorization::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $ticket->id)->findOrFail($data['grant_id']);
                    abort_if($grant->revoked_at, 409, 'La autorizacion ya fue revocada.');
                    $grant->update(['revoked_at' => now(), 'revoked_by' => $fresh->id]);
                }
                $ticket->increment('revision');
                SupportEvent::create(['tenant_id' => $ticket->tenant_id, 'ticket_id' => $ticket->id, 'revision' => $ticket->revision, 'kind' => 'authorization', 'body' => ($data['kind'] === 'grant' ? 'Diagnostico tecnico autorizado temporalmente. ' : 'Autorizacion revocada. ').$data['reason'], 'status' => $ticket->status, 'user_id' => $fresh->id, 'created_at' => now()]);
                Audit::record('support.authorization.'.$data['kind'], 'Cambio de autorizacion tecnica temporal.', $fresh, ['ticket_id' => $ticket->id, 'authorization_id' => $grant->id, 'cloud_user_id' => $grant->cloud_user_id, 'scope' => $grant->scope, 'expires_at' => $grant->expires_at->toIso8601String()]);

                return $grant;
            });
        });

        return response()->json(['data' => ['id' => $grant->id, 'ticket_id' => $grant->ticket_id]], 201)->header('Cache-Control', 'private, no-store');
    }

    public function diagnostics(Request $r, string $ticket, string $authorization)
    {
        $this->ready();
        $actor = Auth::guard('cloud')->user();
        abort_unless($actor && $actor->canAccess('cloud.support.manage'), 403);

        return DB::transaction(function () use ($actor, $ticket, $authorization) {
            $fresh = CloudUser::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->canAccess('cloud.support.manage') && $fresh->auth_version === $actor->auth_version, 403);
            $record = SupportTicket::findOrFail((int) $ticket);
            Tenant::whereKey($record->tenant_id)->lockForUpdate()->firstOrFail();
            $record->refresh();
            $grant = SupportAuthorization::where('tenant_id', $record->tenant_id)->where('ticket_id', $record->id)->findOrFail((int) $authorization);
            abort_unless((int) $grant->cloud_user_id === $fresh->id && $grant->scope === 'technical_summary' && $this->effective($grant, $record), 403, 'La autorizacion no esta vigente para tu cuenta.');
            $counts = [];
            foreach (['dining_rooms', 'dining_tables', 'kitchen_stations'] as $table) {
                $counts[$table] = DB::table($table)->where('tenant_id', $record->tenant_id)->where('branch_id', $record->branch_id)->count();
            }
            CloudAuditLog::create(['cloud_user_id' => $fresh->id, 'action' => 'cloud.support.diagnostics.read', 'context' => ['tenant_id' => $record->tenant_id, 'ticket_id' => $record->id, 'authorization_id' => $grant->id, 'scope' => $grant->scope], 'created_at' => now()]);

            return response()->json(['data' => ['scope' => $grant->scope, 'branch_id' => $record->branch_id, 'counts' => $counts, 'checked_at' => now(), 'expires_at' => $grant->expires_at]])->header('Cache-Control', 'private, no-store');
        });
    }
}
