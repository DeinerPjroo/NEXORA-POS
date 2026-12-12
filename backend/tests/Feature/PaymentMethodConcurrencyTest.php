<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

class PaymentMethodConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_competing_method_deactivations_preserve_one_active_method_and_replay_once(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Metodos SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Admin', 'email' => 'method-race@example.test', 'password' => 'SeguraNexora123']);
        $methods = app(TenantContext::class)->run($owner->tenant_id, function () {
            PaymentMethod::create(['code' => 'transfer', 'name' => 'Transferencia', 'kind' => 'non_cash', 'is_active' => true]);

            return PaymentMethod::orderBy('id')->get();
        });
        $jobs = $methods->map(fn ($method) => ['operation' => 'payment-method.update', 'actor_id' => $owner->id, 'resource_id' => $method->id, 'data' => ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'name' => $method->name, 'is_active' => false]])->all();
        $results = $this->race($jobs);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $winner = $results[0]['accepted'] ? $jobs[0] : $jobs[1];
        $this->assertSame([true, true], array_column($this->race([$winner, $winner]), 'accepted'));
        $this->assertSame(1, DB::table('payment_methods')->where('tenant_id', $owner->tenant_id)->where('is_active', true)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('tenant_id', $owner->tenant_id)->where('action', 'payment-method.updated')->count());
    }
}
