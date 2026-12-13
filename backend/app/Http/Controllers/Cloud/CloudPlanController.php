<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Catalog\CatalogSearch;
use App\Domains\Cloud\CloudModuleDependencies;
use App\Domains\Cloud\CloudModules;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Cloud\CloudPlanTerms;
use App\Domains\Operations\Money;
use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudUser;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class CloudPlanController extends Controller
{
    public function modules()
    {
        return ['data' => CloudModules::AVAILABLE, 'payment_capabilities' => CloudPaymentCapabilities::AVAILABLE, 'payment_limits' => CloudPaymentCapabilities::LIMITS];
    }

    public function index(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1'], 'state' => ['sometimes', Rule::in(['all', 'draft', 'active', 'inactive', 'archived'])]]);
        $query = DB::table('cloud_plans as p')->join('cloud_plan_versions as v', fn ($q) => $q->on('v.cloud_plan_id', '=', 'p.id')->on('v.revision', '=', 'p.revision'));
        if ($data['search'] ?? null) {
            $column = DB::connection()->getQueryGrammar()->wrap('v.conditions->name');
            $query->whereRaw($column." LIKE ? ESCAPE '!'", [CatalogSearch::pattern($data['search'])]);
        }
        if (($data['state'] ?? 'all') !== 'all') {
            $query->where('v.conditions->state', $data['state']);
        }
        $rows = $query->orderByDesc('p.id')->paginate(20, ['p.id', 'p.public_id', 'p.revision', 'v.id as version_id', 'v.conditions']);
        $rows->setCollection($rows->getCollection()->map(fn ($row) => [...(array) $row, 'conditions' => json_decode($row->conditions, true, 512, JSON_THROW_ON_ERROR)]));

        return JsonResource::collection($rows);
    }

    public function versions(Request $request, string $plan)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        CloudPlan::findOrFail($plan);

        return JsonResource::collection(CloudPlanVersion::where('cloud_plan_id', $plan)->latest('revision')->paginate(20));
    }

    public function store(Request $request)
    {
        return $this->save($request, null);
    }

    public function update(Request $request, string $plan)
    {
        return $this->save($request, $plan);
    }

    public function state(Request $request, string $plan)
    {
        $data = $request->validate(['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'state' => ['required', Rule::in(['active', 'inactive', 'archived'])], 'visible' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted']]);
        $fingerprint = hash_hmac('sha256', json_encode([$plan, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $plan, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.plans.publish'), 403);
            $root = CloudPlan::whereKey($plan)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.plan.state')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return ['data' => $receipt->context['result']];
            }
            abort_unless($root->revision === (int) $data['revision'], 409, 'El plan cambio. Actualiza antes de continuar.');
            $terms = CloudPlanVersion::where('cloud_plan_id', $root->id)->where('revision', $root->revision)->firstOrFail()->conditions;
            abort_if($terms['state'] === 'archived', 409, 'El plan esta archivado; su historia se conserva.');
            abort_if($data['visible'] && $data['state'] !== 'active', 422, 'Solo un plan activo puede marcarse visible.');
            abort_if($terms['state'] === 'draft' && $data['state'] === 'inactive', 422, 'Un borrador debe activarse o archivarse.');
            abort_if($terms['state'] === $data['state'] && $terms['visible'] === (bool) $data['visible'], 422, 'El plan ya tiene ese estado y visibilidad.');
            if ($data['state'] === 'active') {
                CloudModuleDependencies::validateNew($terms['modules']);
                CloudPlanTerms::assertReady($terms);
            }
            $terms['state'] = $data['state'];
            $terms['visible'] = (bool) $data['visible'];
            $root->revision++;
            $root->save();
            $version = CloudPlanVersion::create(['cloud_plan_id' => $root->id, 'revision' => $root->revision, 'schema_version' => 1, 'conditions' => $terms, 'created_by' => $actor->id, 'reason' => $data['reason'], 'created_at' => now()]);
            $result = ['id' => $root->id, 'revision' => $root->revision, 'version_id' => $version->id];
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.plan.state', 'context' => ['operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'reason' => $data['reason'], 'result' => $result], 'created_at' => now()]);

            return ['data' => $result];
        });
    }

    private function save(Request $request, ?string $plan)
    {
        $rules = ['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'],
            'name' => ['required', 'string', 'max:120'], 'description' => ['present', 'nullable', 'string', 'max:1000'], 'currency' => ['required', Rule::in(['COP', 'USD', 'EUR'])],
            'monthly_price' => ['present', 'nullable', ...Money::rules(), 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?$/D'],
            'annual_price' => ['present', 'nullable', ...Money::rules(), 'regex:/^(?:0|[1-9][0-9]{0,14})(?:\.[0-9]{1,2})?$/D'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:366'], 'branch_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000'], 'employee_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000'], 'terminal_limit' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000'],
            'modules' => ['present', 'array', 'list', 'max:'.count(CloudModules::AVAILABLE)], 'modules.*' => ['required', 'string', 'distinct', Rule::in(array_keys(CloudModules::AVAILABLE))],
            'payment_capabilities' => ['sometimes', 'array', 'list', 'max:20'], 'payment_capabilities.*' => ['string', 'distinct', Rule::in(array_keys(CloudPaymentCapabilities::AVAILABLE))],
            'payment_capture_device_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'], 'payment_capture_device_unlimited' => ['sometimes', 'boolean'],
            'payment_storage_mb_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'], 'payment_storage_mb_unlimited' => ['sometimes', 'boolean'],
            'payment_receiver_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'], 'payment_receiver_unlimited' => ['sometimes', 'boolean'], 'payment_terminal_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000000'], 'payment_terminal_unlimited' => ['sometimes', 'boolean'],
            'features' => ['present', 'array', 'list', 'max:30'], 'features.*' => ['required', 'string', 'max:200', 'distinct'],
            'support_level' => ['present', 'nullable', 'string', 'max:100'], 'display_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'branch_unlimited' => ['sometimes', 'boolean'], 'employee_unlimited' => ['sometimes', 'boolean'], 'terminal_unlimited' => ['sometimes', 'boolean'],
            'state' => ['prohibited'], 'visible' => ['prohibited'], 'tenant_id' => ['prohibited']];
        $data = $request->validate($rules);
        $fingerprint = hash_hmac('sha256', json_encode([$plan, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $plan, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.plans.manage'), 403);
            $root = $plan ? CloudPlan::whereKey($plan)->lockForUpdate()->firstOrFail() : null;
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.plan.saved')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return response()->json(['data' => $receipt->context['result']], $plan ? 200 : 201);
            }
            abort_unless(($root?->revision ?? 0) === (int) $data['revision'], 409, 'El plan cambio. Actualiza antes de editar.');
            $conditions = collect($data)->except(['operation_id', 'revision', 'reason', 'confirmed'])->all();
            CloudModuleDependencies::validateNew($conditions['modules']);
            foreach (['monthly_price', 'annual_price'] as $field) {
                if ($conditions[$field] !== null) {
                    $conditions[$field] = bcadd(Money::bounded($conditions[$field]), '0', 2);
                }
            }
            $current = $root ? CloudPlanVersion::where('cloud_plan_id', $root->id)->where('revision', $root->revision)->firstOrFail()->conditions : [];
            abort_if(($current['state'] ?? null) === 'archived', 409, 'El plan archivado no se edita.');
            foreach (['branch', 'employee', 'terminal'] as $kind) {
                $conditions[$kind.'_unlimited'] = (bool) ($data[$kind.'_unlimited'] ?? false);
            }
            $cash = in_array('cash', $conditions['modules'], true);
            $conditions['payment_capabilities'] = $data['payment_capabilities'] ?? ($cash ? ($current['payment_capabilities'] ?? CloudPaymentCapabilities::LEGACY) : []);
            abort_if(! $cash && count($conditions['payment_capabilities']) > 0, 422, 'Payments requiere Caja en el plan.');
            abort_if(count(array_intersect(['capture_qr', 'capture_devices'], $conditions['payment_capabilities'])) > 0 && ! in_array('evidence', $conditions['payment_capabilities'], true), 422, 'Nexora Capture requiere comprobantes privados.');
            abort_if(in_array('verification', $conditions['payment_capabilities'], true) && ! in_array('manual_electronic', $conditions['payment_capabilities'], true), 422, 'La verificacion requiere pagos electronicos manuales.');
            $conditions['payment_capability_labels'] = array_intersect_key(CloudPaymentCapabilities::AVAILABLE, array_flip($conditions['payment_capabilities']));
            foreach (array_keys(CloudPaymentCapabilities::LIMITS) as $key) {
                $conditions[$key.'_limit'] = array_key_exists($key.'_limit', $data) ? $data[$key.'_limit'] : ($current[$key.'_limit'] ?? null);
                $conditions[$key.'_unlimited'] = (bool) ($data[$key.'_unlimited'] ?? $current[$key.'_unlimited'] ?? false);
                abort_if($conditions[$key.'_unlimited'] && $conditions[$key.'_limit'] !== null, 422, 'El limite y sin limite son excluyentes.');
            }
            $conditions['module_labels'] = array_intersect_key(CloudModules::AVAILABLE, array_flip($conditions['modules']));
            $conditions['state'] = $current['state'] ?? 'draft';
            $conditions['visible'] = $current['visible'] ?? false;
            if ($conditions['state'] === 'active') {
                CloudPlanTerms::assertReady($conditions);
            }
            if (! $root) {
                $root = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $actor->id]);
            } else {
                $root->revision++;
                $root->save();
            }
            $version = CloudPlanVersion::create(['cloud_plan_id' => $root->id, 'revision' => $root->revision, 'schema_version' => 1, 'conditions' => $conditions, 'created_by' => $actor->id, 'reason' => $data['reason'], 'created_at' => now()]);
            $result = ['id' => $root->id, 'revision' => $root->revision, 'version_id' => $version->id];
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.plan.saved', 'context' => ['operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'reason' => $data['reason'], 'result' => $result], 'created_at' => now()]);

            return response()->json(['data' => $result], $plan ? 200 : 201);
        });
    }
}
