<?php

namespace App\Domains\Identity;

use App\Domains\Cloud\OfflineOperationAccess;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Tenancy\TenantContext;
use App\Models\LocalNetworkLink;
use App\Models\Tenant;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

final class LocalNetwork
{
    public const COOKIE = 'NEXORA-LAN-DEVICE';

    // Private runtime console only; never an HTTP impersonation endpoint.
    public function console(User $owner, string $action, array $data): array
    {
        abort_unless(in_array($action, ['invite', 'approve'], true), 403);

        return $this->withConsoleOwner($owner, fn () => match ($action) {
            'invite' => $this->invite($owner, ['idempotency_key' => $data['operation_uuid']]),
            'approve' => $this->change($owner, ['id' => $data['device_uuid'], 'revision' => $data['revision'], 'action' => 'approve', 'idempotency_key' => $data['operation_uuid']])->only('public_id', 'state', 'revision'),
        });
    }

    private function withConsoleOwner(User $owner, callable $operation): mixed
    {
        app(LocalIdentity::class)->guard();
        abort_unless(PHP_SAPI === 'cli' && Str::isUuid(config('local_server.installation')) && $owner->role?->is_owner, 403);
        $this->actor($owner);
        $guard = Auth::guard();
        $previous = $guard->user();
        try {
            $guard->setUser($owner);

            return $operation();
        } finally {
            if ($previous) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }
        }
    }

    private function query()
    {
        return DB::table('local_network_links')->where('tenant_id', config('local_server.tenant'))->where('branch_id', config('local_server.branch'))->where('installation_uuid', config('local_server.installation'));
    }

    private function secret(string $kind, object $row): string
    {
        return hash_hmac('sha256', 'nexora-lan:v1:'.$kind.':'.$row->tenant_id.':'.$row->branch_id.':'.$row->installation_uuid.':'.$row->public_id.':'.($row->request_key ?? ''), config('app.key'));
    }

    private function actor(User $u): void
    {
        abort_unless($u->is_active && (int) $u->tenant_id === config('local_server.tenant') && $u->canAccessBranch(config('local_server.branch')), 404);
        Gate::forUser($u)->authorize('branches.manage');
    }

    private function issuer(object $r): bool
    {
        return app(TenantContext::class)->run($r->tenant_id, function () use ($r) {
            $u = User::where('tenant_id', $r->tenant_id)->find($r->created_by);

            return $u && $u->is_active && (int) $u->mfa_version === (int) $r->issuer_mfa_version && hash_equals($r->issuer_password_stamp, app(MultiFactor::class)->passwordStamp($u)) && $u->canAccessBranch($r->branch_id) && Gate::forUser($u)->allows('branches.manage');
        });
    }

    private function event(object $r, string $kind, ?User $u = null): void
    {
        DB::table('local_network_events')->insert(['tenant_id' => $r->tenant_id, 'link_id' => $r->id, 'kind' => $kind, 'actor_id' => $u?->id, 'created_at' => now()]);
        if ($u) {
            Audit::record('local.network.'.$kind, 'Se actualizo una vinculacion de transporte local.', $u, ['link_id' => $r->id, 'installation' => $r->installation_uuid]);
        }
    }

    private function lock(callable $fn)
    {
        return DB::transaction(function () use ($fn) {
            Tenant::whereKey(config('local_server.tenant'))->lockForUpdate()->firstOrFail();

            return $fn();
        });
    }

    public function invite(User $actor, array $data): array
    {
        $this->actor($actor);
        $link = app(IdempotentOperation::class)->run($actor, 'local.network.invite.'.config('local_server.installation'), $data, LocalNetworkLink::class, function () use ($actor) {
            $actor = User::where('tenant_id', $actor->tenant_id)->findOrFail($actor->id);
            $this->actor($actor);
            OfflineOperationAccess::deviceCapacity($actor);
            abort_if($this->query()->whereIn('state', ['issued', 'pending'])->where('invite_expires_at', '>', now())->count() >= 20, 429, 'Demasiadas solicitudes pendientes.');
            $r = new LocalNetworkLink(['branch_id' => config('local_server.branch'), 'installation_uuid' => config('local_server.installation'), 'public_id' => (string) Str::uuid(), 'created_by' => $actor->id, 'issuer_mfa_version' => $actor->mfa_version, 'issuer_password_stamp' => app(MultiFactor::class)->passwordStamp($actor), 'created_at' => now(), 'invite_expires_at' => now()->addMinutes(2)]);
            $r->tenant_id = $actor->tenant_id;
            $r->invite_hash = hash('sha256', $this->secret('invite', $r));
            $r->save();
            $this->event($r, 'issued', $actor);

            return $r->refresh();
        });
        abort_unless($link->installation_uuid === config('local_server.installation') && (int) $link->branch_id === config('local_server.branch'), 409);
        abort_unless($link->state === 'issued' && CarbonImmutable::parse($link->invite_expires_at)->isFuture(), 409, 'El codigo ya fue usado o vencio.');
        $url = rtrim(config('local_server.public_url'), '/').'/local-network/pair#'.http_build_query(['installation' => $link->installation_uuid, 'invite' => $link->public_id, 'secret' => $this->secret('invite', $link), 'ca' => config('local_server.ca_fingerprint')]);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd)))->writeString($url);

        return ['id' => $link->public_id, 'url' => $url, 'qr' => 'data:image/svg+xml;base64,'.base64_encode($svg), 'expires_at' => $link->invite_expires_at, 'ca_fingerprint' => config('local_server.ca_fingerprint')];
    }

    public function request(array $d): array
    {
        return $this->lock(function () use ($d) {
            $r = $this->query()->where('public_id', $d['id'])->lockForUpdate()->first();
            abort_unless($r && hash_equals($r->installation_uuid, $d['installation']) && hash_equals($r->invite_hash, hash('sha256', $d['secret'])) && $this->issuer($r), 404, 'Codigo no disponible.');
            $hash = hash('sha256', json_encode([$d['device_uuid'], $d['name']], JSON_THROW_ON_ERROR));
            if ($r->state !== 'issued') {
                abort_unless(in_array($r->state, ['pending', 'approved']) && $r->request_key === $d['request_key'] && hash_equals($r->request_hash, $hash) && CarbonImmutable::parse($r->claim_expires_at)->isFuture(), 409, 'El codigo ya fue utilizado.');
            } else {
                abort_unless(CarbonImmutable::parse($r->invite_expires_at)->isFuture(), 410, 'El codigo vencio.');
                abort_if($this->query()->where('device_uuid', $d['device_uuid'])->exists(), 409, 'Genera una nueva identidad de vinculacion.');
                $r->request_key = $d['request_key'];
                $r->device_uuid = $d['device_uuid'];
                $r->name = $d['name'];
                $r->state = 'pending';
                $r->request_hash = $hash;
                $r->claim_expires_at = now()->addMinutes(5)->toDateTimeString();
                $r->claim_hash = hash('sha256', $this->secret('claim', $r));
                $this->query()->where('id', $r->id)->update((array) $r);
                $this->event($r, 'requested');
            }

            return ['id' => $r->public_id, 'claim_secret' => $this->secret('claim', $r), 'verification' => strtoupper(substr(hash('sha256', $r->device_uuid), 0, 6)), 'expires_at' => CarbonImmutable::parse($r->claim_expires_at)->toISOString()];
        });
    }

    private function claim(array $d): object
    {
        $r = $this->query()->where('public_id', $d['id'])->first();
        abort_unless($r && hash_equals($r->installation_uuid, $d['installation']) && $r->claim_hash && hash_equals($r->claim_hash, hash('sha256', $d['claim_secret'])) && $this->issuer($r), 404);
        abort_unless(CarbonImmutable::parse($r->claim_expires_at)->isFuture(), 410, 'La solicitud vencio.');

        return $r;
    }

    public function status(array $d): array
    {
        $r = $this->claim($d);

        return ['state' => $r->state, 'verification' => strtoupper(substr(hash('sha256', $r->device_uuid), 0, 6))];
    }

    public function complete(array $d): array
    {
        return $this->lock(function () use ($d) {
            $r = $this->claim($d);
            abort_unless($r->state === 'approved', 409, 'La solicitud no esta aprobada o ya se retiro su credencial.');
            $credential = $r->public_id.'.'.$this->secret('device', $r);
            $expires = now()->addDay();
            $this->query()->where('id', $r->id)->update(['state' => 'claimed', 'device_hash' => hash('sha256', $credential), 'device_expires_at' => $expires]);
            $this->event($r, 'claimed');

            return ['credential' => $credential, 'expires_at' => $expires];
        });
    }

    public function change(User $actor, array $d): LocalNetworkLink
    {
        $this->actor($actor);

        return app(IdempotentOperation::class)->run($actor, 'local.network.change.'.config('local_server.installation'), $d, LocalNetworkLink::class, function ($d) use ($actor) {
            $actor = User::where('tenant_id', $actor->tenant_id)->findOrFail($actor->id);
            $this->actor($actor);
            $r = $this->query()->where('public_id', $d['id'])->lockForUpdate()->first();
            abort_unless($r && (int) $r->revision === $d['revision'], 409, 'La solicitud cambio. Actualiza.');
            if ($d['action'] === 'approve') {
                abort_unless($r->state === 'pending' && CarbonImmutable::parse($r->claim_expires_at)->isFuture() && $this->issuer($r), 409);
                $r->state = 'approved';
                $r->approved_by = $actor->id;
            } else {
                abort_unless(in_array($r->state, ['issued', 'pending', 'approved', 'claimed']), 409);
                $r->state = $d['action'] === 'deny' ? 'denied' : 'revoked';
            }
            $r->revision++;
            $this->query()->where('id', $r->id)->update((array) $r);
            $this->event($r, $r->state, $actor);

            return LocalNetworkLink::findOrFail($r->id);
        });
    }

    public function device(?string $credential): ?object
    {
        if (! is_string($credential) || ! preg_match('/\A([a-f0-9-]{36})\.[a-f0-9]{64}\z/', $credential, $m)) {
            return null;
        }
        $r = $this->query()->where('public_id', $m[1])->where('state', 'claimed')->first();
        if (! $r || ! $r->device_hash || ! hash_equals($r->device_hash, hash('sha256', $credential)) || ! $this->currentDevice($r)) {
            return null;
        }
        if (! $r->last_seen_at || CarbonImmutable::parse($r->last_seen_at)->lt(now()->subSeconds(30))) {
            $this->query()->where('id', $r->id)->where('state', 'claimed')->update(['last_seen_at' => now()]);
        }

        return $r;
    }

    public function currentDevice(object $r): bool
    {
        return $r->tenant_id === config('local_server.tenant') && (int) $r->branch_id === config('local_server.branch') && $r->installation_uuid === config('local_server.installation') && $r->state === 'claimed' && CarbonImmutable::parse($r->device_expires_at)->isFuture() && $this->issuer($r);
    }

    public function listing(User $actor): array
    {
        $this->actor($actor);

        return $this->query()->orderByDesc('id')->limit(100)->get(['public_id', 'device_uuid', 'name', 'state', 'revision', 'created_at', 'invite_expires_at', 'claim_expires_at', 'device_expires_at', 'last_seen_at'])->map(fn ($r) => [...(array) $r, ...collect(['created_at', 'invite_expires_at', 'claim_expires_at', 'device_expires_at', 'last_seen_at'])->mapWithKeys(fn ($k) => [$k => $r->$k ? CarbonImmutable::parse($r->$k)->toISOString() : null])->all(), 'verification' => $r->device_uuid ? strtoupper(substr(hash('sha256', $r->device_uuid), 0, 6)) : null])->all();
    }

    public function history(User $actor): array
    {
        $this->actor($actor);

        return DB::table('local_network_events as e')
            ->join('local_network_links as l', 'l.id', '=', 'e.link_id')
            ->where('e.tenant_id', $actor->tenant_id)
            ->where('l.tenant_id', $actor->tenant_id)
            ->where('l.branch_id', config('local_server.branch'))
            ->where('l.installation_uuid', config('local_server.installation'))
            ->orderByDesc('e.id')->limit(30)
            ->get(['e.kind', 'e.created_at', 'l.public_id'])
            ->map(fn ($e) => ['kind' => $e->kind, 'created_at' => CarbonImmutable::parse($e->created_at)->toISOString(), 'link' => $e->public_id])->all();
    }
}
