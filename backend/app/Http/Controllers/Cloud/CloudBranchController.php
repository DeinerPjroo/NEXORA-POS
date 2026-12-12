<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cash\DefaultRegister;
use App\Domains\Cloud\CloudCapacity;
use App\Domains\Cloud\CompanyAccess;
use App\Domains\Tenancy\BranchLifecycle;
use App\Domains\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\BranchRequest;
use App\Models\Branch;
use App\Models\CloudAuditLog;
use App\Models\CloudUser;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class CloudBranchController extends Controller
{
    public static function dto(Branch $branch): array
    {
        $data = $branch->only(['id', 'tenant_id', 'name', 'code', 'address', 'city', 'phone', 'is_active']);

        return [...$data, 'revision' => hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'))];
    }

    public function store(Request $request, string $company)
    {
        return $this->save($request, $company, null);
    }

    public function update(Request $request, string $company, string $cloudBranch)
    {
        return $this->save($request, $company, $cloudBranch);
    }

    public function state(Request $request, string $company, string $cloudBranch)
    {
        $data = $request->validate(['operation_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'expected_revision' => ['required', 'string', 'size:64'], 'is_active' => ['required', 'boolean']]);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $cloudBranch, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $cloudBranch, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.branches.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();

            return app(TenantContext::class)->run($tenant->id, function () use ($tenant, $actor, $cloudBranch, $data, $fingerprint) {
                $branch = Branch::whereKey($cloudBranch)->firstOrFail();
                $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.branch.state')->where('context->operation_id', $data['operation_id'])->first();
                if ($receipt) {
                    abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                    return ['data' => ['id' => $branch->id]];
                }
                CompanyAccess::assertWritable($tenant->id);
                $before = self::dto($branch);
                abort_unless(hash_equals($before['revision'], $data['expected_revision']), 409, 'La sucursal cambio. Actualiza el detalle.');
                abort_if($branch->is_active === (bool) $data['is_active'], 422, 'La sucursal ya tiene ese estado.');
                BranchLifecycle::setActive($branch, (bool) $data['is_active']);
                CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.branch.state', 'context' => ['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'reason' => $data['reason'], 'before' => $before, 'after' => self::dto($branch->refresh())], 'created_at' => now()]);

                return ['data' => ['id' => $branch->id]];
            });
        });
    }

    private function save(Request $request, string $company, ?string $branchId)
    {
        $request->validate(['operation_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'expected_revision' => [$branchId ? 'required' : 'prohibited', 'string', 'size:64'], 'is_active' => ['prohibited'], 'tenant_id' => ['prohibited']]);
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->only(['name', 'code', 'address', 'city', 'phone', 'operation_id', 'reason', 'confirmed', 'expected_revision']);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $branchId, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $branchId, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.branches.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();

            return app(TenantContext::class)->run($tenant->id, function () use ($tenant, $actor, $data, $branchId, $fingerprint) {
                $branch = $branchId ? Branch::whereKey($branchId)->firstOrFail() : null;
                $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.branch.saved')->where('context->operation_id', $data['operation_id'])->first();
                if ($receipt) {
                    abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                    return response()->json(['data' => ['id' => $receipt->context['branch_id']]], $branchId ? 200 : 201);
                }
                CompanyAccess::assertWritable($tenant->id);
                $before = $branch ? self::dto($branch) : null;
                if ($branch) {
                    abort_unless(hash_equals($before['revision'], $data['expected_revision']), 409, 'La sucursal cambio. Actualiza el detalle.');
                }
                $rules = BranchRequest::branchRules($tenant->id, $branch?->id);
                unset($rules['is_active']);
                $values = Validator::make($data, $rules)->validate();
                if ($branch) {
                    $branch->update($values);
                } else {
                    CloudCapacity::assertBranchAvailable($tenant->id);
                    $branch = Branch::create($values);
                    DefaultRegister::create($branch);
                }
                CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.branch.saved', 'context' => ['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'reason' => $data['reason'], 'before' => $before, 'after' => self::dto($branch->refresh())], 'created_at' => now()]);

                return response()->json(['data' => ['id' => $branch->id]], $branchId ? 200 : 201);
            });
        });
    }
}
