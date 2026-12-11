<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Cloud\CompanyAccess;
use App\Domains\Identity\RegisterCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterCompanyRequest;
use App\Models\Branch;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CloudCompanyController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['operation_id' => ['required', 'uuid'], 'confirmed' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:500']]);
        $data = $request->only(['company_name', 'business_type', 'branch_name', 'name', 'email', 'password', 'password_confirmation', 'currency', 'timezone', 'locale', 'tenant_id', 'role_id', 'reason', 'confirmed']);
        $data['email'] = strtolower(trim((string) ($data['email'] ?? '')));
        $fingerprint = hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.companies.manage'), 403);
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.company.created')->where('context->operation_id', $request->input('operation_id'))->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'La operacion ya existe con otros datos.');

                return response()->json(['data' => ['id' => $receipt->context['tenant_id']]], 201);
            }
            $rules = (new RegisterCompanyRequest)->rules();
            $validated = Validator::make($data, $rules)->validate();
            $owner = app(RegisterCompany::class)->execute($validated);
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.company.created', 'context' => ['operation_id' => $request->input('operation_id'), 'fingerprint' => $fingerprint, 'tenant_id' => $owner->tenant_id, 'owner_id' => $owner->id, 'reason' => $data['reason']], 'created_at' => now()]);

            return response()->json(['data' => ['id' => $owner->tenant_id]], 201);
        });
    }

    private function metadataRevision(Tenant $company): string
    {
        return hash_hmac('sha256', json_encode([$company->id, $company->name, $company->business_type, $company->currency, $company->timezone, $company->status], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function update(Request $request, string $company)
    {
        $data = $request->validate([
            'operation_id' => ['required', 'uuid'], 'expected_revision' => ['required', 'string', 'size:64'],
            'name' => ['required', 'string', 'max:120'],
            'business_type' => (new RegisterCompanyRequest)->rules()['business_type'],
            'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'],
            'status' => ['prohibited'], 'currency' => ['prohibited'], 'timezone' => ['prohibited'],
            'tenant_id' => ['prohibited'], 'owner_id' => ['prohibited'],
        ]);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.companies.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.company.updated')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'La operacion ya existe con otros datos.');

                return ['data' => ['id' => $tenant->id]];
            }
            abort_unless(hash_equals($this->metadataRevision($tenant), $data['expected_revision']), 409, 'La empresa cambio. Cierra el formulario y actualiza el detalle antes de editar.');
            $before = ['name' => $tenant->name, 'business_type' => $tenant->business_type];
            $tenant->update(['name' => $data['name'], 'business_type' => $data['business_type']]);
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.company.updated', 'context' => ['operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'tenant_id' => $tenant->id, 'reason' => $data['reason'], 'before' => $before, 'after' => ['name' => $tenant->name, 'business_type' => $tenant->business_type]], 'created_at' => now()]);

            return ['data' => ['id' => $tenant->id]];
        });
    }

    public function history(Request $request, string $company)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        Tenant::findOrFail($company);
        // Only known company mutations; never return arbitrary audit context or credentials.
        $events = CloudAuditLog::whereIn('action', ['cloud.company.created', 'cloud.company.updated', 'cloud.company.access', 'cloud.company.profile', 'cloud.branch.saved', 'cloud.branch.state'])
            ->where('context->tenant_id', (int) $company)->latest('id')->paginate(20);
        $actors = CloudUser::whereIn('id', $events->getCollection()->pluck('cloud_user_id')->filter()->unique())->pluck('name', 'id');
        $events->setCollection($events->getCollection()->map(function ($event) use ($actors) {
            $context = $event->context;
            $fields = fn ($value) => collect(is_array($value) ? $value : [])->only(['name', 'business_type', 'state', 'code', 'phone', 'is_active', ...CloudCompanyProfileController::FIELDS])->all();

            return ['id' => $event->id, 'action' => $event->action, 'created_at' => $event->created_at->toISOString(),
                'branch_id' => $context['branch_id'] ?? null, 'actor_id' => $event->cloud_user_id, 'actor_name_current' => $actors[$event->cloud_user_id] ?? null,
                'reason' => $context['reason'] ?? null, 'before' => $fields($context['before'] ?? []), 'after' => $fields($context['after'] ?? [])];
        }));

        return JsonResource::collection($events);
    }

    public function access(Request $request, string $company)
    {
        $data = $request->validate(['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'], 'state' => ['required', 'in:enabled,suspended'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted']]);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.companies.access'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.company.access')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return ['data' => $receipt->context['after']];
            }
            $current = CompanyAccess::state($tenant->id);
            abort_unless($current['revision'] === (int) $data['revision'], 409, 'El acceso cambio. Actualiza el detalle.');
            abort_if($current['state'] === $data['state'], 422, 'La empresa ya tiene ese acceso.');
            if ($data['state'] === 'suspended') {
                CompanyAccess::assertQuiescent($tenant->id);
            }
            $after = ['state' => $data['state'], 'revision' => $current['revision'] + 1];
            DB::table('cloud_company_access')->updateOrInsert(['tenant_id' => $tenant->id], [...$after, 'cloud_user_id' => $actor->id, 'updated_at' => now()]);
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.company.access', 'context' => ['tenant_id' => $tenant->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'reason' => $data['reason'], 'before' => $current, 'after' => $after], 'created_at' => now()]);

            return ['data' => $after];
        });
    }

    private function owners(array $ids)
    {
        // Explicit platform metadata scope; never serialize user credentials or tenant operations.
        $owners = User::whereIn('tenant_id', $ids)->whereHas('role', fn ($q) => $q->withoutGlobalScopes()->where('is_owner', true))->orderBy('id')->limit(1001)->get(['id', 'tenant_id', 'name', 'email', 'is_active']);
        abort_if($owners->count() > 1000, 422, 'Demasiados propietarios para esta consulta. Filtra por empresa.');

        return $owners->groupBy('tenant_id');
    }

    private function dto(Tenant $company, $owners, int $branches): array
    {
        return ['revision' => $this->metadataRevision($company), 'id' => $company->id, 'public_id' => $company->public_id, 'name' => $company->name, 'business_type' => $company->business_type, 'currency' => $company->currency, 'timezone' => $company->timezone, 'status' => $company->status, 'created_at' => $company->created_at->toISOString(), 'branches_count' => $branches, 'owners' => $owners->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_active' => (bool) $u->is_active])->values()->all()];
    }

    private function audit(string $action, array $context): void
    {
        CloudAuditLog::create(['cloud_user_id' => Auth::guard('cloud')->id(), 'action' => $action, 'context' => $context, 'created_at' => now()]);
    }

    public function index(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['sometimes', 'in:all,active,other'], 'page' => ['sometimes', 'integer', 'min:1']]);

        return DB::transaction(function () use ($data) {
            $companies = Tenant::when($data['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->whereRaw("name LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])->orWhereRaw("public_id LIKE ? ESCAPE '!'", [CatalogSearch::pattern($s)])))->when(($data['status'] ?? 'all') === 'active', fn ($q) => $q->where('status', 'active'))->when(($data['status'] ?? 'all') === 'other', fn ($q) => $q->where('status', '!=', 'active'))->latest('id')->paginate(20, ['id', 'public_id', 'name', 'business_type', 'currency', 'timezone', 'status', 'created_at']);
            $ids = $companies->getCollection()->modelKeys();
            $owners = $this->owners($ids);
            $branches = Branch::withoutGlobalScopes()->whereIn('tenant_id', $ids)->select('tenant_id')->selectRaw('COUNT(*) AS total')->groupBy('tenant_id')->pluck('total', 'tenant_id');
            $rows = $companies->getCollection()->map(fn ($c) => $this->dto($c, $owners->get($c->id, collect()), (int) ($branches[$c->id] ?? 0)))->all();
            $this->audit('cloud.companies.viewed', ['filters' => $data, 'count' => $companies->total()]);

            return ['data' => $rows, 'meta' => ['current_page' => $companies->currentPage(), 'last_page' => $companies->lastPage(), 'per_page' => 20, 'total' => $companies->total(), 'from' => $companies->firstItem(), 'to' => $companies->lastItem()]];
        });
    }

    public function show(Request $request, string $company)
    {
        return DB::transaction(function () use ($company) {
            $tenant = Tenant::findOrFail($company);
            $branches = Branch::withoutGlobalScopes()->where('tenant_id', $tenant->id)->orderBy('id')->limit(2001)->get(['id', 'tenant_id', 'name', 'code', 'address', 'city', 'phone', 'is_active']);
            abort_if($branches->count() > 2000, 422, 'Mas de 2000 sucursales; reduce la consulta antes de abrir el detalle.');
            $owners = $this->owners([$tenant->id]);
            $this->audit('cloud.company.viewed', ['tenant_id' => $tenant->id]);

            return ['data' => [...$this->dto($tenant, $owners->get($tenant->id, collect()), $branches->count()), 'profile' => CloudCompanyProfileController::profile($tenant->id), 'commercial_access' => CompanyAccess::state($tenant->id), 'branches' => $branches->map(fn ($b) => CloudBranchController::dto($b))->all()]];
        });
    }
}
