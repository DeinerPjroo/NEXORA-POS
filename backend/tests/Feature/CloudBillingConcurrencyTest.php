<?php

namespace Tests\Feature;

use App\Domains\Cloud\CloudBilling;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Models\CloudBillingDocument;
use App\Models\CloudBillingEntry;
use App\Models\CloudPlan;
use App\Models\CloudPlanVersion;
use App\Models\CloudSubscription;
use App\Models\CloudSubscriptionEvent;
use App\Models\CloudUser;
use Illuminate\Support\Str;
use Tests\SqlConcurrencyTestCase;

final class CloudBillingConcurrencyTest extends SqlConcurrencyTestCase
{
    public function test_cloud_billing_parallel_issue_payment_credit_and_reversal_are_serialized(): void
    {
        $this->requireSql();
        PermissionCatalog::seed();
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'SaaS SQL', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Owner', 'email' => 'billing-race@example.test', 'password' => 'SeguraNexora123!']);
        $a = CloudUser::create(['name' => 'Cloud A', 'email' => 'billing-a@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $b = CloudUser::create(['name' => 'Cloud B', 'email' => 'billing-b@example.test', 'password' => 'SeguraNexora123!', 'role' => 'owner', 'is_active' => true]);
        $plan = CloudPlan::create(['public_id' => (string) Str::uuid(), 'revision' => 1, 'created_by' => $a->id]);
        $version = CloudPlanVersion::create(['cloud_plan_id' => $plan->id, 'revision' => 1, 'schema_version' => 1, 'conditions' => ['name' => 'Fixture', 'modules' => ['pos', 'cash']], 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);
        $root = CloudSubscription::create(['tenant_id' => $owner->tenant_id, 'public_id' => (string) Str::uuid(), 'created_by' => $a->id, 'created_at' => now()]);
        $period = CloudSubscriptionEvent::create(['tenant_id' => $owner->tenant_id, 'cloud_subscription_id' => $root->id, 'cloud_plan_id' => $plan->id, 'cloud_plan_version_id' => $version->id, 'revision' => 1, 'schema_version' => 1, 'kind' => 'assigned', 'cycle' => 'monthly', 'company_name' => 'SaaS SQL', 'currency' => 'USD', 'amount' => '100.10', 'timezone' => 'America/Bogota', 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonth(), 'conditions' => $version->conditions, 'reason' => 'Fixture', 'created_by' => $a->id, 'created_at' => now()]);
        $body = ['operation_id' => (string) Str::uuid(), 'source_event_id' => $period->id, 'expected_currency' => 'USD', 'expected_amount' => '100.10', 'concept' => 'Periodo SQL', 'due_on' => now()->addDays(14)->toDateString(), 'observations' => null, 'confirmed' => true];
        $first = ['operation' => 'cloud.billing.issue', 'actor_id' => $a->id, 'resource_id' => $owner->tenant_id, 'data' => $body];
        $second = [...$first, 'actor_id' => $b->id, 'data' => [...$body, 'operation_id' => (string) Str::uuid()]];
        $results = $this->race([$first, $second]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('cloud_billing_documents', 1);
        $doc = CloudBillingDocument::firstOrFail();
        $pay = ['operation_id' => (string) Str::uuid(), 'kind' => 'payment', 'revision' => 1, 'expected_due' => '100.10', 'currency' => 'USD', 'amount' => '60.00', 'method' => 'cash', 'reason' => 'Pago recibido', 'observations' => null, 'confirmed' => true];
        $job = ['operation' => 'cloud.billing.entry', 'actor_id' => $a->id, 'company_id' => $owner->tenant_id, 'resource_id' => $doc->id, 'data' => $pay];
        $credit = [...$job, 'actor_id' => $b->id, 'data' => ['operation_id' => (string) Str::uuid(), 'kind' => 'credit', 'revision' => 1, 'expected_due' => '100.10', 'currency' => 'USD', 'amount' => '60.00', 'reason' => 'Ajuste autorizado', 'observations' => null, 'confirmed' => true]];
        $accepted = array_column($this->race([$job, $credit]), 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('cloud_billing_entries', 1);
        $target = CloudBillingEntry::firstOrFail();
        $reverse = ['operation_id' => (string) Str::uuid(), 'kind' => $target->kind.'_reversal', 'revision' => 2, 'expected_due' => '40.10', 'currency' => 'USD', 'amount' => '20.00', 'target_entry_id' => $target->id, 'reason' => 'Reversion justificada', 'observations' => null, 'confirmed' => true];
        $job = [...$job, 'data' => $reverse];
        $results = $this->race([$job, [...$job, 'actor_id' => $b->id, 'data' => [...$reverse, 'operation_id' => (string) Str::uuid()]]]);
        $accepted = array_column($results, 'accepted');
        sort($accepted);
        $this->assertSame([false, true], $accepted);
        $this->assertDatabaseCount('cloud_billing_entries', 2);
        $this->assertSame('60.10', app(CloudBilling::class)->snapshot($doc)['due']);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements',0);
    }
}
