<?php

namespace App\Http\Controllers\Cloud;

use App\Domains\Cloud\CloudCapacity;
use App\Domains\Cloud\CloudEntitlements;
use App\Domains\Cloud\CloudLicense;
use App\Domains\Cloud\CloudPlanTerms;
use App\Domains\Cloud\CloudSubscriptionState;
use App\Domains\Cloud\CompanyAccess;
use App\Domains\Operations\Money;
use App\Http\Controllers\Controller;
use App\Models\CloudAuditLog;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudSubscriptionGrace;
use App\Models\CloudSubscriptionTransition;
use App\Models\CloudUser;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CloudSubscriptionController extends Controller
{
    private function event(CloudSubscriptionEvent $event): array
    {
        $now = now();
        $status = $now->lt($event->starts_at) ? 'scheduled' : ($now->gte($event->ends_at) ? 'expired' : ($event->cycle === 'trial' ? 'trialing' : 'active'));

        return ['id' => $event->id, 'revision' => $event->revision, 'kind' => $event->kind, 'cycle' => $event->cycle, 'plan_id' => $event->cloud_plan_id, 'plan_version_id' => $event->cloud_plan_version_id, 'company_name' => $event->company_name, 'currency' => $event->currency, 'amount' => $event->amount, 'timezone' => $event->timezone, 'starts_at' => $event->starts_at->toISOString(), 'ends_at' => $event->ends_at->toISOString(), 'status' => $status, 'conditions' => $event->conditions, 'reason' => $event->reason, 'observations' => $event->observations, 'created_at' => $event->created_at->toISOString()];
    }

    public function license(string $company)
    {
        return DB::transaction(function () use ($company) {
            $license = CloudLicense::forCompany((int) $company);

            return response()->json(['data' => [...$license, 'operational_usage' => CloudCapacity::usage((int) $company), 'effective_access' => CloudEntitlements::fromLicense($license)]])->header('Cache-Control', 'no-store, private');
        });
    }

    public function show(string $company)
    {
        return DB::transaction(function () use ($company) {
            $tenant = Tenant::findOrFail($company);
            $root = CloudSubscription::where('tenant_id', $tenant->id)->first();
            $events = CloudSubscriptionEvent::where('tenant_id', $tenant->id)->where('cloud_subscription_id', $root?->id);
            $latest = $root ? (clone $events)->latest('revision')->firstOrFail() : null;
            $current = $root ? (clone $events)->where('starts_at', '<=', now())->where('ends_at', '>', now())->latest('revision')->first() : null;
            $current ??= $root ? (clone $events)->where('starts_at', '<=', now())->latest('revision')->first() ?? $latest : null;
            $upcoming = $root ? (clone $events)->where('starts_at', '>', now())->orderBy('starts_at')->orderBy('revision')->first() : null;
            $state = $root ? CloudSubscriptionState::snapshot($root, $latest) : null;

            return ['data' => ['server_now' => now()->toISOString(), 'timezone' => $tenant->timezone, 'can_create' => ! $root && $tenant->status === 'active' && CompanyAccess::state($tenant->id)['state'] === 'enabled', 'subscription' => $root ? ['id' => $root->id, 'public_id' => $root->public_id, ...$state, 'current' => $this->event($current), 'latest' => $this->event($latest), 'upcoming' => $upcoming ? $this->event($upcoming) : null] : null, 'can_renew' => (bool) $root && $state['continuation'] === 'enabled' && $tenant->status === 'active' && CompanyAccess::state($tenant->id)['state'] === 'enabled']];
        });
    }

    public function history(Request $request, string $company)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        Tenant::findOrFail($company);
        $events = CloudSubscriptionEvent::where('tenant_id', (int) $company)->latest('id')->paginate(20);
        $events->setCollection($events->getCollection()->map(fn ($event) => [...$this->event($event), 'actor_id' => $event->created_by]));

        return JsonResource::collection($events);
    }

    public function store(Request $request, string $company)
    {
        $data = $request->validate(['operation_id' => ['required', 'uuid'], 'plan_id' => ['required', 'integer', 'min:1'], 'plan_version_id' => ['required', 'integer', 'min:1'], 'plan_revision' => ['required', 'integer', 'min:1'], 'cycle' => ['required', 'in:monthly,annual,trial'], 'expected_price' => ['required', ...Money::rules()], 'expected_currency' => ['required', 'string', 'size:3'], 'expected_timezone' => ['required', 'timezone'], 'reason' => ['required', 'string', 'max:500'], 'observations' => ['present', 'nullable', 'string', 'max:1000'], 'confirmed' => ['required', 'accepted'], 'starts_at' => ['prohibited'], 'ends_at' => ['prohibited'], 'status' => ['prohibited'], 'tenant_id' => ['prohibited'], 'amount' => ['prohibited']]);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.subscriptions.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.subscription.created')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return response()->json(['data' => $receipt->context['result']], 201);
            }
            abort_unless($tenant->status === 'active', 409, 'La empresa no esta activa.');
            CompanyAccess::assertWritable($tenant->id);
            abort_if(CloudSubscription::where('tenant_id', $tenant->id)->exists(), 409, 'La empresa ya tiene una suscripcion registrada.');
            abort_unless($tenant->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambio. Actualiza el contexto.');
            $plan = CloudPlan::whereKey($data['plan_id'])->lockForUpdate()->firstOrFail();
            abort_unless($plan->revision === (int) $data['plan_revision'], 409, 'El plan cambio. Selecciona sus condiciones actuales.');
            $version = CloudPlanVersion::where('cloud_plan_id', $plan->id)->where('revision', $plan->revision)->firstOrFail();
            abort_unless($version->id === (int) $data['plan_version_id'] && $version->schema_version === 1, 409, 'La version seleccionada no corresponde a las condiciones actuales.');
            $terms = $version->conditions;
            abort_unless($terms['state'] === 'active', 409, 'Selecciona un plan activo.');
            CloudPlanTerms::assertReady($terms);
            $price = $data['cycle'] === 'trial' ? '0.00' : $terms[$data['cycle'] === 'monthly' ? 'monthly_price' : 'annual_price'];
            abort_if($price === null || ($data['cycle'] === 'trial' && $terms['trial_days'] <= 0), 422, 'El plan no tiene configurado ese periodo.');
            abort_unless($terms['currency'] === $data['expected_currency'] && bccomp($price, $data['expected_price'], 4) === 0, 409, 'El importe o la moneda esperados no coinciden.');
            $start = CarbonImmutable::now($tenant->timezone)->startOfSecond();
            $end = match ($data['cycle']) {
                'monthly' => $start->addMonthNoOverflow(),'annual' => $start->addYearNoOverflow(),'trial' => $start->addDays($terms['trial_days'])
            };
            $root = CloudSubscription::create(['public_id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'created_by' => $actor->id, 'created_at' => now()]);
            $event = CloudSubscriptionEvent::create(['tenant_id' => $tenant->id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => $data['cycle'], 'company_name' => $tenant->name, 'currency' => $terms['currency'], 'amount' => $price, 'timezone' => $tenant->timezone, 'starts_at' => $start->setTimezone(config('app.timezone')), 'ends_at' => $end->setTimezone(config('app.timezone')), 'conditions' => $terms, 'reason' => $data['reason'], 'observations' => $data['observations'], 'created_by' => $actor->id, 'created_at' => now()]);
            $result = ['id' => $root->id, 'event_id' => $event->id];
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.subscription.created', 'context' => ['tenant_id' => $tenant->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'result' => $result], 'created_at' => now()]);

            return response()->json(['data' => $result], 201);
        });
    }

    public function renew(Request $request, string $company)
    {
        return $this->nextPeriod($request, $company, false);
    }

    public function changePlan(Request $request, string $company)
    {
        return $this->nextPeriod($request, $company, true);
    }

    private function nextPeriod(Request $request, string $company, bool $changing)
    {
        $rules = ['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'plan_version_id' => ['required', 'integer', 'min:1'], 'cycle' => ['required', 'in:monthly,annual'], 'expected_price' => ['required', ...Money::rules()], 'expected_currency' => ['required', 'string', 'size:3'], 'expected_timezone' => ['required', 'timezone'], 'reason' => ['required', 'string', 'max:500'], 'observations' => ['present', 'nullable', 'string', 'max:1000'], 'confirmed' => ['required', 'accepted'], 'starts_at' => ['prohibited'], 'ends_at' => ['prohibited'], 'amount' => ['prohibited'], 'status' => ['prohibited'], 'tenant_id' => ['prohibited'], 'conditions' => ['prohibited']];
        if ($changing) {
            $rules += ['target_plan_id' => ['required', 'integer', 'min:1'], 'target_plan_revision' => ['required', 'integer', 'min:1'], 'target_plan_version_id' => ['required', 'integer', 'min:1']];
        }
        $data = $request->validate($rules);
        $action = $changing ? 'cloud.subscription.plan_changed' : 'cloud.subscription.renewed';
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $fingerprint, $changing, $action) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.subscriptions.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', $action)->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return response()->json(['data' => $receipt->context['result']], 201);
            }
            abort_unless($tenant->status === 'active', 409, 'La empresa no esta activa.');
            CompanyAccess::assertWritable($tenant->id);
            abort_unless($tenant->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambio. Actualiza el contexto.');
            $root = CloudSubscription::where('tenant_id', $tenant->id)->firstOrFail();
            $last = CloudSubscriptionEvent::where('tenant_id', $tenant->id)->where('cloud_subscription_id', $root->id)->latest('revision')->firstOrFail();
            $state = CloudSubscriptionState::snapshot($root, $last);
            abort_unless($state['continuation'] === 'enabled', 409, 'Reactiva la suscripcion antes de registrar nuevos periodos.');
            abort_unless($state['revision'] === (int) $data['revision'] && $last->cloud_plan_version_id === (int) $data['plan_version_id'], 409, 'La suscripcion cambio. Actualiza sus condiciones.');
            abort_unless($last->schema_version === 1 && in_array($last->kind, ['assigned', 'renewed', 'plan_changed'], true), 409, 'Este evento no admite renovacion.');
            $planId = $last->cloud_plan_id;
            $versionId = $last->cloud_plan_version_id;
            $terms = $last->conditions;
            if ($changing) {
                $plan = CloudPlan::whereKey($data['target_plan_id'])->lockForUpdate()->firstOrFail();
                abort_unless($plan->revision === (int) $data['target_plan_revision'], 409, 'El plan elegido cambio. Actualiza sus condiciones.');
                $version = CloudPlanVersion::where('cloud_plan_id', $plan->id)->where('revision', $plan->revision)->firstOrFail();
                abort_unless($version->id === (int) $data['target_plan_version_id'] && $version->schema_version === 1, 409, 'La version elegida no coincide con el plan.');
                abort_if($version->id === $last->cloud_plan_version_id, 422, 'Selecciona condiciones diferentes; para conservarlas utiliza Renovar.');
                $terms = $version->conditions;
                abort_unless($terms['state'] === 'active', 409, 'Selecciona un plan activo.');
                CloudPlanTerms::assertReady($terms);
                $planId = $plan->id;
                $versionId = $version->id;
            }
            $price = $terms[$data['cycle'] === 'monthly' ? 'monthly_price' : 'annual_price'] ?? null;
            abort_if($price === null, 422, 'Ese periodo no esta definido en las condiciones contratadas.');
            abort_unless($terms['currency'] === $data['expected_currency'] && bccomp($price, $data['expected_price'], 4) === 0, 409, 'El importe o moneda no coinciden con las condiciones contratadas.');
            $now = CarbonImmutable::now($tenant->timezone)->startOfSecond();
            $start = $last->ends_at->greaterThan($now) ? $last->ends_at->setTimezone($tenant->timezone) : $now;
            $end = $data['cycle'] === 'monthly' ? $start->addMonthNoOverflow() : $start->addYearNoOverflow();
            $event = CloudSubscriptionEvent::create(['tenant_id' => $tenant->id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $planId, 'cloud_plan_version_id' => $versionId, 'revision' => $state['revision'] + 1, 'schema_version' => 1, 'kind' => $changing ? 'plan_changed' : 'renewed', 'cycle' => $data['cycle'], 'company_name' => $tenant->name, 'currency' => $terms['currency'], 'amount' => $price, 'timezone' => $tenant->timezone, 'starts_at' => $start->setTimezone(config('app.timezone')), 'ends_at' => $end->setTimezone(config('app.timezone')), 'conditions' => $terms, 'reason' => $data['reason'], 'observations' => $data['observations'], 'created_by' => $actor->id, 'created_at' => now()]);
            $result = ['id' => $root->id, 'event_id' => $event->id];
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => $action, 'context' => ['tenant_id' => $tenant->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'result' => $result], 'created_at' => now()]);

            return response()->json(['data' => $result], 201);
        });
    }

    public function transitions(Request $request, string $company)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        Tenant::findOrFail($company);
        $events = CloudSubscriptionTransition::where('tenant_id', (int) $company)->latest('revision')->paginate(20);
        $events->setCollection($events->getCollection()->map(fn ($event) => CloudSubscriptionState::transition($event)));

        return JsonResource::collection($events);
    }

    public function state(Request $request, string $company)
    {
        $data = $request->validate(['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'expected_state' => ['required', 'in:enabled,cancelled'], 'state' => ['required', 'in:enabled,cancelled'], 'expected_timezone' => ['required', 'timezone'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'created_at' => ['prohibited'], 'ends_at' => ['prohibited'], 'amount' => ['prohibited'], 'tenant_id' => ['prohibited']]);
        $action = $data['state'] === 'cancelled' ? 'cloud.subscription.cancelled' : 'cloud.subscription.reactivated';
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $action, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.subscriptions.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->whereIn('action', ['cloud.subscription.cancelled', 'cloud.subscription.reactivated'])->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return response()->json(['data' => $receipt->context['result']], 201);
            }
            $root = CloudSubscription::where('tenant_id', $tenant->id)->firstOrFail();
            $state = CloudSubscriptionState::snapshot($root);
            abort_unless($state['revision'] === (int) $data['revision'] && $state['continuation'] === $data['expected_state'], 409, 'La suscripcion cambio. Actualiza el contexto.');
            abort_if($state['continuation'] === $data['state'], 409, 'La suscripcion ya tiene esa continuidad registrada.');
            abort_unless($tenant->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambio. Actualiza el contexto.');
            $transition = CloudSubscriptionTransition::create(['tenant_id' => $tenant->id, 'cloud_subscription_id' => $root->id, 'revision' => $state['revision'] + 1, 'from_state' => $state['continuation'], 'to_state' => $data['state'], 'timezone' => $tenant->timezone, 'reason' => $data['reason'], 'created_by' => $actor->id, 'created_at' => now()]);
            $result = ['id' => $root->id, 'transition_id' => $transition->id];
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => $action, 'context' => ['tenant_id' => $tenant->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'result' => $result], 'created_at' => now()]);

            return response()->json(['data' => $result], 201);
        });
    }

    public function graces(Request $request, string $company)
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
        Tenant::findOrFail($company);
        $root = CloudSubscription::where('tenant_id', (int) $company)->first();
        $latest = $root ? CloudSubscriptionEvent::where('tenant_id', (int) $company)->where('cloud_subscription_id', $root->id)->latest('revision')->firstOrFail() : null;
        $events = CloudSubscriptionGrace::where('tenant_id', (int) $company)->latest('revision')->paginate(20);
        $events->setCollection($events->getCollection()->map(fn ($event) => CloudSubscriptionState::grace($event, $latest->id)));

        return JsonResource::collection($events);
    }

    public function grantGrace(Request $request, string $company)
    {
        $data = $request->validate(['operation_id' => ['required', 'uuid'], 'revision' => ['required', 'integer', 'min:1'], 'source_event_id' => ['required', 'integer', 'min:1'], 'days' => ['required', 'integer', 'min:1', 'max:366'], 'expected_timezone' => ['required', 'timezone'], 'reason' => ['required', 'string', 'max:500'], 'confirmed' => ['required', 'accepted'], 'starts_at' => ['prohibited'], 'ends_at' => ['prohibited'], 'amount' => ['prohibited'], 'tenant_id' => ['prohibited']]);
        $fingerprint = hash_hmac('sha256', json_encode([$company, $data], JSON_THROW_ON_ERROR), config('app.key'));

        return DB::transaction(function () use ($request, $company, $data, $fingerprint) {
            $actor = CloudUser::whereKey(Auth::guard('cloud')->id())->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && $actor->auth_version === $request->session()->get('cloud.auth_version'), 401);
            abort_unless($actor->canAccess('cloud.subscriptions.manage'), 403);
            $tenant = Tenant::whereKey($company)->lockForUpdate()->firstOrFail();
            $receipt = CloudAuditLog::where('cloud_user_id', $actor->id)->where('action', 'cloud.subscription.grace')->where('context->operation_id', $data['operation_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->context['fingerprint'], $fingerprint), 409, 'Operacion ya utilizada con otros datos.');

                return response()->json(['data' => $receipt->context['result']], 201);
            }
            abort_unless($tenant->status === 'active', 409, 'La empresa no esta activa.');
            CompanyAccess::assertWritable($tenant->id);
            abort_unless($tenant->timezone === $data['expected_timezone'], 409, 'La zona de la empresa cambio. Actualiza el contexto.');
            $root = CloudSubscription::where('tenant_id', $tenant->id)->firstOrFail();
            $latest = CloudSubscriptionEvent::where('tenant_id', $tenant->id)->where('cloud_subscription_id', $root->id)->latest('revision')->firstOrFail();
            $state = CloudSubscriptionState::snapshot($root, $latest);
            abort_unless($state['revision'] === (int) $data['revision'] && $latest->id === (int) $data['source_event_id'], 409, 'La suscripcion cambio. Actualiza el contexto.');
            abort_unless($state['continuation'] === 'enabled', 409, 'Reactiva la continuidad antes de conceder gracia.');
            abort_unless(now()->gte($latest->ends_at), 409, 'El ultimo periodo registrado todavia no ha vencido.');
            abort_if($state['grace'] && in_array($state['grace']['status'], ['active', 'scheduled'], true), 409, 'Ya existe una gracia vigente.');
            $start = CarbonImmutable::now($tenant->timezone)->startOfSecond();
            $end = $start->addDays((int) $data['days']);
            $grace = CloudSubscriptionGrace::create(['tenant_id' => $tenant->id, 'cloud_subscription_id' => $root->id, 'source_event_id' => $latest->id, 'revision' => $state['revision'] + 1, 'schema_version' => 1, 'granted_days' => $data['days'], 'timezone' => $tenant->timezone, 'starts_at' => $start->setTimezone(config('app.timezone')), 'ends_at' => $end->setTimezone(config('app.timezone')), 'reason' => $data['reason'], 'created_by' => $actor->id, 'created_at' => now()]);
            $result = ['id' => $root->id, 'grace_id' => $grace->id];
            CloudAuditLog::create(['cloud_user_id' => $actor->id, 'action' => 'cloud.subscription.grace', 'context' => ['tenant_id' => $tenant->id, 'operation_id' => $data['operation_id'], 'fingerprint' => $fingerprint, 'result' => $result], 'created_at' => now()]);

            return response()->json(['data' => $result], 201);
        });
    }
}
