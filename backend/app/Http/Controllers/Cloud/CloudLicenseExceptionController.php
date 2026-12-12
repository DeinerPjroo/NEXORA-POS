<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudLicenseExceptions;
use App\Domains\Cloud\CloudModuleDependencies;
use App\Domains\Cloud\CloudModules;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Cloud\CompanyAccess;
use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\CloudLicenseException;
use App\Models\CloudSubscription;
use App\Models\CloudUser;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class CloudLicenseExceptionController extends Controller
{
    public function index(Request $request, string $company)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        Tenant::findOrFail($company);
        $rows = CloudLicenseException::where('tenant_id', (int) $company)->latest('revision')->paginate(20);
        $rows->setCollection($rows->getCollection()->map(fn ($row) => CloudLicenseExceptions::dto($row)));

        return JsonResource::collection($rows);
    }

    public function store(Request $request, string $company)
    {
        $resources = [...array_map(fn ($key) => 'module:'.$key, array_keys(CloudModules::AVAILABLE)), 'limit:branch', 'limit:employee', 'limit:terminal', ...array_map(fn ($key) => 'capability:'.$key, array_keys(CloudPaymentCapabilities::AVAILABLE)), ...array_map(fn ($key) => 'limit:'.$key, array_keys(CloudPaymentCapabilities::LIMITS))];
        $data = $request->validate(['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'source_event_id' => ['required', 'integer', 'min:1'], 'action' => ['required', 'in:set,withdraw'], 'resource' => ['required', Rule::in($resources)], 'expected_exception_id' => ['present', 'nullable', 'integer', 'min:1'], 'enabled' => ['present', 'nullable', 'boolean'], 'limit' => ['present', 'nullable', 'integer', 'min:1', 'max:1000000'], 'unlimited' => ['present', 'nullable', 'boolean'], 'expected_timezone' => ['required', 'timezone'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'starts_at' => ['prohibited'], 'ends_at' => ['prohibited'], 'amount' => ['prohibited'], 'tenant_id' => ['prohibited']]);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.subscriptions.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.license.exception')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return response()->json(['data' => $receipt->context['result']], 201);
            }
            $license = CloudLicense::forCompany($tenant->id);
            abort_unless($license['source'] && $license['terms'] && $license['revision'] === (int) $data['revision'] && $license['source']['period_id'] === (int) $data['source_event_id'], 409, 'La licencia cambio o no tiene cobertura vigente. Actualiza el contexto.');
            abort_unless($tenant->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambio.');
            $root = CloudSubscription::where('tenant_id', $tenant->id)->firstOrFail();
            $previous = CloudLicenseExceptions::latest($tenant->id, $root->id, $data['source_event_id'])->firstWhere('resource', $data['resource']);
            $now = CarbonImmutable::now()->startOfSecond();
            $current = $previous && $previous->action === 'set' && $now->gte($previous->starts_at) && $now->lt($previous->ends_at) ? $previous : null;
            abort_unless(($current?->id ?? null) === ($data['expected_exception_id'] === null ? null : (int) $data['expected_exception_id']), 409, 'La excepcion vigente cambio.');
            $module = str_starts_with($data['resource'], 'module:');
            $capability = str_starts_with($data['resource'], 'capability:');
            if ($data['action'] === 'withdraw') {
                abort_unless($current, 409, 'No hay una excepcion vigente para retirar.');
                abort_unless($data['enabled'] === null && $data['limit'] === null && $data['unlimited'] === null, 422, 'Retirar no admite condiciones nuevas.');
                $value = null;
            } else {
                abort_unless($tenant->status === 'active', 409, 'La empresa no esta activa.');
                CompanyAccess::assertWritable($tenant->id);
                if ($module || $capability) {
                    abort_unless($data['enabled'] !== null && $data['limit'] === null && $data['unlimited'] === null, 422, 'Indica solo el estado del modulo.');
                    if ($module) {
                        $codes = array_column($license['terms']['modules'], 'code');
                        $code = substr($data['resource'], 7);
                        $codes = array_values(array_diff($codes, [$code]));
                        if ($data['enabled']) {
                            $codes[] = $code;
                        }
                        CloudModuleDependencies::validateNew($codes);
                    } else {
                        abort_if($data['enabled'] && ! in_array('cash', array_column($license['terms']['modules'], 'code'), true), 422, 'La capacidad requiere Caja.');
                    }
                    $value = ['enabled' => (bool) $data['enabled']];
                } else {
                    abort_unless($data['enabled'] === null && $data['unlimited'] !== null && ((bool) $data['unlimited'] ? $data['limit'] === null : $data['limit'] !== null), 422, 'Define un limite o selecciona sin limite explicitamente.');
                    $value = ['unlimited' => (bool) $data['unlimited'], 'limit' => $data['limit'] === null ? null : (int) $data['limit']];
                }
            }
            abort_unless($now->lt(CarbonImmutable::parse($license['source']['ends_at'])), 409, 'La vigencia termino durante la confirmacion.');
            $labels = [...array_combine(array_map(fn ($key) => 'module:'.$key, array_keys(CloudModules::AVAILABLE)), array_values(CloudModules::AVAILABLE)), ...array_combine(array_map(fn ($key) => 'capability:'.$key, array_keys(CloudPaymentCapabilities::AVAILABLE)), array_values(CloudPaymentCapabilities::AVAILABLE)), 'limit:branch' => 'Sucursales', 'limit:employee' => 'Empleados', 'limit:terminal' => 'Terminales', ...array_combine(array_map(fn ($key) => 'limit:'.$key, array_keys(CloudPaymentCapabilities::LIMITS)), array_values(CloudPaymentCapabilities::LIMITS))];
            $label = $data['action'] === 'withdraw' ? $current->resource_label : $labels[$data['resource']];
            $row = CloudLicenseException::create(['tenant_id' => $tenant->id, 'cloud_subscription_id' => $root->id, 'source_event_id' => $data['source_event_id'], 'previous_id' => $previous?->id, 'revision' => $license['revision'] + 1, 'schema_version' => 1, 'action' => $data['action'], 'resource' => $data['resource'], 'resource_label' => $label, 'value' => $value, 'timezone' => $license['source']['timezone'], 'starts_at' => $now->setTimezone(config('app.timezone')), 'ends_at' => CarbonImmutable::parse($license['source']['ends_at'])->setTimezone(config('app.timezone')), 'reason' => $data['reason'], 'created_by' => $actor->id, 'created_at' => now()]);
            $result = ['id' => $root->id, 'exception_id' => $row->id];
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.license.exception', 'context' => ['tenant_id' => $tenant->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'result' => $result], 'created_at' => now()]);

            return response()->json(['data' => $result], 201);
        });
    }
}
