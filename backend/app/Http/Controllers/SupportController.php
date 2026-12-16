<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\SupportAttachments;
use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Models\Branch;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\SupportAttachment;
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
use Illuminate\Support\Str;

final class SupportController extends Controller
{
    private const STATES = ['open', 'review', 'in_progress', 'waiting', 'resolved', 'closed'];

    public function index(Request $r)
    {
        return $this->listing($r, false);
    }

    public function cloudIndex(Request $r)
    {
        return $this->listing($r, true);
    }

    public function notices(Request $r)
    {
        return $this->feed($r, false);
    }

    public function cloudNotices(Request $r)
    {
        return $this->feed($r, true);
    }

    public function read(Request $r, string $ticket)
    {
        return $this->acknowledge($r, (int) $ticket, false);
    }

    public function cloudRead(Request $r, string $ticket)
    {
        return $this->acknowledge($r, (int) $ticket, true);
    }

    private function feed(Request $r, bool $cloud)
    {
        $actor = $this->authorize($cloud);
        abort_unless(Schema::hasTable('support_reads'), 503, 'Los avisos de soporte estan pendientes de activacion.');
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DB::transaction(function () use ($actor, $cloud) {
            $actorColumn = $cloud ? 'cloud_user_id' : 'user_id';
            $incomingColumn = $cloud ? 'user_id' : 'cloud_user_id';
            $heads = DB::table('support_events')->whereNotNull($incomingColumn)->selectRaw('tenant_id, ticket_id, MAX(id) as event_id')->groupBy('tenant_id', 'ticket_id');
            $q = $this->scope($actor, $cloud)->joinSub($heads, 'head', fn ($j) => $j->on('head.tenant_id', '=', 'support_tickets.tenant_id')->on('head.ticket_id', '=', 'support_tickets.id'))
                ->join('support_events as notice', 'notice.id', '=', 'head.event_id')
                ->leftJoin('support_reads as seen', fn ($j) => $j->on('seen.tenant_id', '=', 'support_tickets.tenant_id')->on('seen.ticket_id', '=', 'support_tickets.id')->where('seen.'.$actorColumn, $actor->id))
                ->where(fn ($q) => $q->whereNull('seen.last_event_id')->orWhereColumn('notice.id', '>', 'seen.last_event_id'))
                ->select(['support_tickets.id as ticket_id', 'notice.id as event_id', 'notice.kind', 'notice.status as event_status', 'support_tickets.status as current_status', 'notice.created_at'])
                ->orderByDesc('notice.id');

            return response()->json($q->paginate(20))->header('Cache-Control', 'private, no-store');
        });
    }

    private function acknowledge(Request $r, int $id, bool $cloud)
    {
        $actor = $this->authorize($cloud);
        abort_unless(Schema::hasTable('support_reads'), 503, 'Los avisos de soporte estan pendientes de activacion.');
        $data = $r->validate(['event_id' => ['required', 'integer', 'min:1'], 'tenant_id' => ['prohibited'], 'user_id' => ['prohibited'], 'cloud_user_id' => ['prohibited']]);

        return DB::transaction(function () use ($actor, $data, $id, $cloud) {
            if ($cloud) {
                $actor = CloudUser::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                abort_unless($actor->is_active && $actor->auth_version === Auth::guard('cloud')->user()->auth_version && $actor->canAccess('cloud.support.view'), 403);
                $tenant = SupportTicket::findOrFail($id)->tenant_id;
            } else {
                $tenant = $actor->tenant_id;
            }
            Tenant::whereKey($tenant)->lockForUpdate()->firstOrFail();
            if (! $cloud) {
                $fresh = User::where('tenant_id', $tenant)->findOrFail($actor->id);
                abort_unless($fresh->is_active && $fresh->mfa_version === $actor->mfa_version && $fresh->hasPermission('support.view'), 403);
                $actor = $fresh;
            }
            $ticket = $this->scope($actor, $cloud)->findOrFail($id);
            $event = SupportEvent::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $id)->whereNotNull($cloud ? 'user_id' : 'cloud_user_id')->findOrFail($data['event_id']);
            $column = $cloud ? 'cloud_user_id' : 'user_id';
            $q = DB::table('support_reads')->where('tenant_id', $ticket->tenant_id)->where('ticket_id', $id)->where($column, $actor->id);
            $seen = (clone $q)->lockForUpdate()->first();
            $last = (int) ($seen->last_event_id ?? 0);
            if ($event->id > $last) {
                if ($seen) {
                    $q->update(['last_event_id' => $event->id, 'updated_at' => now()]);
                } else {
                    DB::table('support_reads')->insert(['tenant_id' => $ticket->tenant_id, 'ticket_id' => $id, 'user_id' => $cloud ? null : $actor->id, 'cloud_user_id' => $cloud ? $actor->id : null, 'last_event_id' => $event->id, 'created_at' => now(), 'updated_at' => now()]);
                }
                $context = ['tenant_id' => $ticket->tenant_id, 'ticket_id' => $id, 'event_id' => $event->id];
                if ($cloud) {
                    CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.support.notice.read', 'context' => $context, 'created_at' => now()]);
                } else {
                    Audit::record('support.notice.read', 'Se marco un aviso de soporte como visto.', $actor, $context);
                }
                $last = $event->id;
            }

            return response()->json(['data' => ['ticket_id' => $id, 'last_event_id' => $last]])->header('Cache-Control', 'private, no-store');
        });
    }

    public function show(Request $r, string $ticket)
    {
        return $this->detail($r, (int) $ticket, false);
    }

    public function cloudShow(Request $r, string $ticket)
    {
        return $this->detail($r, (int) $ticket, true);
    }

    public function store(Request $r)
    {
        return $this->write($r, null, false);
    }

    public function update(Request $r, string $ticket)
    {
        return $this->write($r, (int) $ticket, false);
    }

    public function cloudUpdate(Request $r, string $ticket)
    {
        return $this->write($r, (int) $ticket, true);
    }

    public function attachment(Request $r, string $ticket, string $attachment)
    {
        return $this->download((int) $ticket, (int) $attachment, false);
    }

    public function cloudAttachment(Request $r, string $ticket, string $attachment)
    {
        return $this->download((int) $ticket, (int) $attachment, true);
    }

    private function download(int $id, int $attachmentId, bool $cloud)
    {
        $actor = $this->authorize($cloud);
        $ticket = $this->scope($actor, $cloud)->findOrFail($id);
        $attachment = SupportAttachment::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $id)->findOrFail($attachmentId);
        $bytes = app(SupportAttachments::class)->bytes($attachment);
        if ($cloud) {
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.support.attachment.download', 'context' => ['tenant_id' => $ticket->tenant_id, 'ticket_id' => $id, 'attachment_id' => $attachmentId], 'created_at' => now()]);
        } else {
            Audit::record('support.attachment.download', 'Descarga de imagen de soporte.', $actor, ['ticket_id' => $id, 'attachment_id' => $attachmentId]);
        }
        $extension = match ($attachment->mime) {
            'image/jpeg' => 'jpg','image/png' => 'png',default => 'webp'
        };

        return response($bytes)->header('Content-Type', $attachment->mime)->header('Content-Disposition', 'attachment; filename="NX-S'.$id.'-'.$attachmentId.'.'.$extension.'"')->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff')->header('Content-Security-Policy', "default-src 'none'; sandbox");
    }

    public function branches()
    {
        $actor = $this->authorize(false);

        return Branch::where('tenant_id', $actor->tenant_id)->where('is_active', true)->get(['id', 'name'])->filter(fn ($branch) => $actor->canAccessBranch($branch->id))->values();
    }

    private function authorize(bool $cloud, bool $write = false): User|CloudUser
    {
        if ($cloud) {
            $actor = Auth::guard('cloud')->user();
            abort_unless($actor && $actor->canAccess('cloud.support.view') && (! $write || $actor->canAccess('cloud.support.manage')), 403);
        } else {
            $actor = Auth::user();
            Gate::authorize('support.view');
            if ($write) {
                Gate::authorize('support.manage');
            }
        }

        return $actor;
    }

    private function scope(User|CloudUser $actor, bool $cloud)
    {
        $query = SupportTicket::query();
        if (! $cloud) {
            $query->where('support_tickets.tenant_id', $actor->tenant_id);
            if (! $actor->all_branches) {
                $query->whereIn('support_tickets.branch_id', DB::table('employee_branches')->where('tenant_id', $actor->tenant_id)->where('user_id', $actor->id)->select('branch_id'));
            }
        }

        return $query;
    }

    private function listing(Request $r, bool $cloud)
    {
        $actor = $this->authorize($cloud);
        $f = $r->validate(['status' => ['sometimes', 'in:'.implode(',', self::STATES)], 'q' => ['sometimes', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'], 'company' => [$cloud ? 'sometimes' : 'prohibited', 'integer', 'min:1']]);
        $q = $this->scope($actor, $cloud)->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->when($f['company'] ?? null, fn ($q, $id) => $q->where('tenant_id', $id));
        if (! empty($f['q'])) {
            $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $f['q']);
            $q->where(fn ($q) => $q->whereRaw("subject LIKE ? ESCAPE '!'", ['%'.$term.'%'])->orWhere('public_id', $f['q']));
        }

        return response()->json($q->latest('updated_at')->latest('id')->paginate(20))->header('Cache-Control', 'no-store, private');
    }

    private function detail(Request $r, int $id, bool $cloud)
    {
        $actor = $this->authorize($cloud);
        $r->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return DB::transaction(function () use ($actor, $id, $cloud) {
            $ticket = $this->scope($actor, $cloud)->findOrFail($id);
            // Only metadata and content deliberately submitted to support are shared.
            $ticket->setAttribute('company_name', Tenant::whereKey($ticket->tenant_id)->value('name'));
            $ticket->setAttribute('branch_name', DB::table('branches')->where('tenant_id', $ticket->tenant_id)->where('id', $ticket->branch_id)->value('name'));
            $ticket->setAttribute('requester_name', User::where('tenant_id', $ticket->tenant_id)->whereKey($ticket->requested_by)->value('name'));
            $ticket->setAttribute('assigned_name', $ticket->assigned_to ? CloudUser::whereKey($ticket->assigned_to)->value('name') : null);

            $events = SupportEvent::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $id)->latest('revision')->paginate(20);
            $attachments = SupportAttachment::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $id)->whereIn('event_id', $events->getCollection()->modelKeys())->get()->groupBy('event_id');
            $events->through(fn ($event) => [...$event->toArray(), 'attachments' => $attachments->get($event->id, collect())->values()]);

            return response()->json(['ticket' => $ticket, 'events' => $events])->header('Cache-Control', 'no-store, private');
        });
    }

    private function write(Request $r, ?int $id, bool $cloud)
    {
        $actor = $this->authorize($cloud, true);
        $rules = ['idempotency_key' => ['required', 'uuid'], 'tenant_id' => ['prohibited'], 'image' => ['sometimes', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/webp']];
        $rules += $id === null ? ['branch_id' => ['required', 'integer', 'min:1'], 'subject' => ['required', 'string', 'min:3', 'max:160'], 'category' => ['required', 'in:technical,payments,account,suggestion,other'], 'priority' => ['required', 'in:low,normal,high,urgent'], 'body' => ['required', 'string', 'min:3', 'max:5000']] : ['revision' => ['required', 'integer', 'min:1'], 'kind' => ['required', $cloud ? 'in:reply,state,assign' : 'in:reply,reopen'], 'body' => ['required', 'string', 'min:3', 'max:5000'], 'status' => ['sometimes', 'in:'.implode(',', self::STATES)]];
        $data = $r->validate($rules);
        if ($id !== null) {
            $data['revision'] = (int) $data['revision'];
        }
        $invalidateAuthorizations = false;
        if ($id === null) {
            $branch = Branch::where('tenant_id', $actor->tenant_id)->findOrFail($data['branch_id']);
            abort_unless($branch->is_active && $actor->canAccessBranch($branch->id), 403);
        }
        if ($id !== null) {
            $this->scope($actor, $cloud)->findOrFail($id);
        }
        $image = null;
        unset($data['image']);
        if ($r->hasFile('image')) {
            abort_unless($id === null || ($data['kind'] ?? null) === 'reply', 422, 'Adjunta imagenes al crear o responder una solicitud.');
            $data['image_sha256'] = hash_file('sha256', $r->file('image')->getRealPath());
            $image = app(SupportAttachments::class)->prepare($r->file('image'));
        }
        if ($cloud) {
            $event = DB::transaction(function () use ($actor, $id, $data, $image) {
                $fresh = CloudUser::whereKey($actor->id)->lockForUpdate()->firstOrFail();
                abort_unless($fresh->is_active && $fresh->auth_version === $actor->auth_version && $fresh->canAccess('cloud.support.manage'), 403);
                $ticket = SupportTicket::findOrFail($id);
                Tenant::whereKey($ticket->tenant_id)->lockForUpdate()->firstOrFail();
                $hash = hash_hmac('sha256', json_encode([$id, $data], JSON_THROW_ON_ERROR), config('app.key'));
                $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.support.write')->where('context->operation_id', $data['idempotency_key'])->first();
                if ($receipt) {
                    abort_unless(hash_equals($receipt->context['fingerprint'], $hash), 409, 'El identificador ya se uso con otros datos.');

                    return SupportEvent::where('tenant_id', $ticket->tenant_id)->findOrFail($receipt->context['event_id']);
                }
                $event = $this->apply($fresh, $id, $data, true, $image);
                CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.support.write', 'context' => ['tenant_id' => $event->tenant_id, 'ticket_id' => $id, 'event_id' => $event->id, 'operation_id' => $data['idempotency_key'], 'fingerprint' => $hash], 'created_at' => now()]);

                return $event;
            });
        } else {
            $event = app(IdempotentOperation::class)->run($actor, 'support.'.($id === null ? 'create' : 'write'), [...$data, 'ticket_id' => $id], SupportEvent::class, function () use ($actor, $id, $data, $image) {
                $fresh = User::where('tenant_id', $actor->tenant_id)->findOrFail($actor->id);
                abort_unless($fresh->hasPermission('support.view') && $fresh->hasPermission('support.manage'), 403);
                $event = $this->apply($fresh, $id, $data, false, $image);
                Audit::record('support.'.$event->kind, 'Operacion en solicitud de soporte.', $fresh, ['ticket_id' => $event->ticket_id, 'revision' => $event->revision]);

                return $event;
            });
        }

        return response()->json(['data' => ['ticket_id' => $event->ticket_id, 'event_id' => $event->id]], 201);
    }

    private function apply(User|CloudUser $actor, ?int $id, array $data, bool $cloud, ?array $image = null): SupportEvent
    {
        $invalidateAuthorizations = false;
        if ($id === null) {
            $branch = Branch::where('tenant_id', $actor->tenant_id)->findOrFail($data['branch_id']);
            abort_unless($branch->is_active && $actor->canAccessBranch($branch->id), 403);
            $ticket = SupportTicket::create(['tenant_id' => $actor->tenant_id, 'branch_id' => $branch->id, 'requested_by' => $actor->id, 'public_id' => (string) Str::uuid(), 'subject' => $data['subject'], 'category' => $data['category'], 'priority' => $data['priority'], 'status' => 'open', 'revision' => 1]);
            $kind = 'opened';
        } else {
            $ticket = $this->scope($actor, $cloud)->lockForUpdate()->findOrFail($id);
            abort_unless($ticket->revision === $data['revision'], 409, 'La solicitud cambio. Actualiza antes de continuar.');
            $kind = $data['kind'];
            if ($kind === 'reply') {
                abort_if(in_array($ticket->status, ['resolved', 'closed'], true), 422, 'Reabre la solicitud antes de responder.');
                if ($cloud && ! $ticket->first_response_at) {
                    $ticket->first_response_at = now();
                }
            } elseif ($kind === 'assign') {
                $invalidateAuthorizations = (int) $ticket->assigned_to !== $actor->id;
                $ticket->assigned_to = $actor->id;
            } else {
                $next = $kind === 'reopen' ? 'open' : ($data['status'] ?? null);
                abort_unless(in_array($next, self::STATES, true) && $next !== $ticket->status, 422, 'Selecciona un estado diferente.');
                if ($kind === 'reopen' || in_array($ticket->status, ['resolved', 'closed'], true)) {
                    abort_unless(in_array($ticket->status, ['resolved', 'closed'], true) && in_array($next, ['open', 'closed'], true), 422, 'Reabre antes de cambiar el estado.');
                }
                $invalidateAuthorizations = in_array($next, ['resolved', 'closed'], true);
                $ticket->status = $next;
                $ticket->resolved_at = $next === 'resolved' ? now() : ($next === 'closed' ? $ticket->resolved_at : null);
                $ticket->closed_at = $next === 'closed' ? now() : null;
            }
            $ticket->revision++;
            $ticket->save();
        }

        if ($invalidateAuthorizations && Schema::hasTable('support_authorizations')) {
            $revoked = SupportAuthorization::where('tenant_id', $ticket->tenant_id)->where('ticket_id', $ticket->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            if ($revoked) {
                $data['body'] .= ' Las autorizaciones tecnicas anteriores quedaron revocadas.';
            }
        }

        $event = SupportEvent::create(['tenant_id' => $ticket->tenant_id, 'ticket_id' => $ticket->id, 'revision' => $ticket->revision, 'kind' => $kind, 'body' => $data['body'], 'status' => $ticket->status, 'user_id' => $cloud ? null : $actor->id, 'cloud_user_id' => $cloud ? $actor->id : null, 'created_at' => now()]);
        if ($image !== null) {
            app(SupportAttachments::class)->store($event, $image);
        }

        return $event;
    }
}
