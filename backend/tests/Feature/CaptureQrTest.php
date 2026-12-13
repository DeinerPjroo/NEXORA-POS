<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Sales\PaymentMethodPolicy;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaptureQrTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        config(['payments.capture_public_url' => 'http://192.168.1.4:5198']);
        $this->withHeader('Origin', 'http://127.0.0.1:5173');
    }

    private function owner(string $email = 'methods@example.test'): User
    {
        $owner = app(RegisterCompany::class)->execute(['company_name' => 'Oliva', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
        $this->actingAs($owner);

        return $owner;
    }

    private function method(array $extra = []): array
    {
        return $this->postJson('/api/v1/payment-methods', ['idempotency_key' => (string) Str::uuid(), 'name' => 'Transferencia manual', 'code' => 'transfer', 'kind' => 'non_cash', 'is_active' => true, ...$extra])->assertCreated()->json('data');
    }

    private function work(User $owner): array
    {
        [$branch, $product] = app(TenantContext::class)->run($owner->tenant_id, function () {
            $category = Category::create(['name' => 'Menú', 'color' => '#8271FF']);
            $product = Product::create(['name' => 'Menú de prueba', 'sku' => 'MENU', 'category_id' => $category->id, 'sale_price' => '100.005', 'is_active' => true, 'is_available' => true]);

            return [Branch::firstOrFail()->id, $product->id];
        });
        $order = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $branch, 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $product, 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '100.005']]])->assertCreated()->json('data');
        $this->putJson('/api/v1/sales/settings', ['revision' => 1, 'confirmed' => true, 'tax_mode' => 'none', 'tax_name' => 'Impuesto adicional', 'tax_rate' => '0'])->assertOk();
        $register = $this->getJson('/api/v1/cash/registers')->assertOk()->json('data.0.id');
        $session = $this->postJson('/api/v1/cash/registers/'.$register.'/open', ['idempotency_key' => (string) Str::uuid(), 'opening_amount' => '0', 'currency' => 'COP'])->assertCreated()->json('data');

        return ['order' => $order, 'session' => $session];
    }

    private function payload(array $work, array $method, array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['session']['id'], 'cash_revision' => 1, 'order_revision' => 1, 'settings_revision' => 2, 'discount_amount' => '0', 'expected_total' => '100.01', 'received_amount' => '100.01', 'payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'payment_reference' => 'Registro manual REF-001', ...$extra];
    }

    private function capture(array $work, array $method, array $extra = []): array
    {
        $body = ['idempotency_key' => (string) Str::uuid(), 'order_id' => $work['order']['id'], 'order_revision' => 1, 'cash_session_id' => $work['session']['id'], 'payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '100.01', ...$extra];

        return $this->postJson('/api/v1/payment-captures', $body)->assertCreated()->json('data');
    }

    private function photo(array $capture): array
    {
        $key = (string) Str::uuid();
        $file = UploadedFile::fake()->image('recibo.jpg', 100, 120);
        $body = ['idempotency_key' => $key, 'image' => $file];
        $first = $this->post('/api/v1/payment-captures/'.$capture['id'].'/evidence', $body, ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->post('/api/v1/payment-captures/'.$capture['id'].'/evidence', $body, ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.id', $first['id']);

        return $first;
    }

    private function qrWork(): array
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'required', 'evidence_upload' => false, 'evidence_qr' => true]]);
        $work = $this->work($owner);
        $capture = $this->capture($work, $method, ['capture_channel' => 'qr']);
        $qr = $this->postJson('/api/v1/payment-captures/'.$capture['id'].'/qr', ['idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $parts = parse_url($qr['url']);

        return compact('owner', 'method', 'work', 'capture', 'qr') + ['selector' => basename($parts['path']), 'secret' => $parts['fragment']];
    }

    public function test_real_qr_upload_is_scoped_one_use_private_and_does_not_authenticate_phone(): void
    {
        $w = $this->qrWork();
        $this->assertStringContainsString('<svg', $w['qr']['svg']);
        $this->assertStringStartsWith('http://192.168.1.4:5198/capturar/', $w['qr']['url']);
        $row = DB::table('payment_capture_tokens')->first();
        $this->assertNotSame($w['secret'], $row->secret);
        $this->assertSame(hash('sha256', $w['secret']), $row->secret_hash);
        Auth::forgetGuards();
        $url = '/api/v1/capture-public/'.$w['selector'];
        $this->postJson($url.'/status', ['secret' => str_repeat('a', 64)])->assertNotFound();
        $this->postJson($url.'/status', ['secret' => $w['secret']])->assertOk()->assertJsonPath('data.status', 'awaiting')->assertJsonMissingPath('data.order_id')->assertJsonMissingPath('data.amount');
        $file = UploadedFile::fake()->image('telefono.jpg');
        $body = ['secret' => $w['secret'], 'idempotency_key' => (string) Str::uuid(), 'image' => $file];
        $this->post($url.'/evidence', $body, ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'received');
        $this->post($url.'/evidence', $body, ['Accept' => 'application/json'])->assertCreated();
        $this->post($url.'/evidence', [...$body, 'idempotency_key' => (string) Str::uuid()], ['Accept' => 'application/json'])->assertConflict();
        $this->assertGuest('web');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertDatabaseCount('payment_evidence', 1);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseHas('payment_evidence', ['source' => 'qr', 'uploaded_by' => null, 'authorized_by' => $w['owner']->id]);
        Auth::forgetGuards();
        $this->actingAs($w['owner'], 'web');
        $capture = $this->getJson('/api/v1/payment-captures/'.$w['capture']['id'])->assertOk()->assertJsonPath('data.status', 'received')->json('data');
        app(TenantContext::class)->run($w['owner']->tenant_id, function () use ($w) {
            $role = Role::create(['name' => 'Caja captura', 'is_owner' => false]);
            $ids = DB::table('permissions')->whereIn('key', ['orders.view', 'sales.collect', 'payments.evidence.upload'])->pluck('id');
            foreach ($ids as $id) {
                DB::table('role_permission')->insert(['tenant_id' => $w['owner']->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
            }$w['owner']->role_id = $role->id;
            $w['owner']->save();
        });
        Auth::forgetGuards();
        $this->actingAs($w['owner']->fresh(), 'web');
        $this->get('/api/v1/payment-evidence/'.$capture['evidence_id'])->assertOk();
        $this->postJson('/api/v1/orders/'.$w['work']['order']['id'].'/collect', $this->payload($w['work'], $w['method'], ['evidence_id' => $capture['evidence_id']]))->assertCreated();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('cash_movements', 0);
    }

    public function test_expiry_regeneration_revocation_and_audit_failure_preserve_single_capture(): void
    {
        $w = $this->qrWork();
        $url = '/api/v1/capture-public/'.$w['selector'];
        $this->travel(6)->minutes();
        $this->postJson($url.'/status', ['secret' => $w['secret']])->assertConflict();
        $qr = $this->postJson('/api/v1/payment-captures/'.$w['capture']['id'].'/qr', ['idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data');
        $this->postJson($url.'/status', ['secret' => $w['secret']])->assertConflict();
        $parts = parse_url($qr['url']);
        $url = '/api/v1/capture-public/'.basename($parts['path']);
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'payment.capture.received') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = ['secret' => $parts['fragment'], 'idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('mobile.png')];
        $this->post($url.'/evidence', $body, ['Accept' => 'application/json'])->assertServerError();
        $this->assertCount(0, Storage::disk('payment_evidence')->allFiles());
        $this->assertDatabaseCount('payment_evidence', 0);
        $this->assertDatabaseHas('payment_capture_tokens', ['id' => $qr['token_id'], 'consumed_at' => null]);
        $fail = false;
        $this->postJson('/api/v1/payment-captures/'.$w['capture']['id'].'/qr/revoke', ['idempotency_key' => (string) Str::uuid()])->assertOk();
        $this->post($url.'/evidence', $body, ['Accept' => 'application/json'])->assertConflict();
        config(['payments.capture_public_url' => 'http://127.0.0.1:5174']);
        $this->postJson('/api/v1/payment-captures/'.$w['capture']['id'].'/qr', ['idempotency_key' => (string) Str::uuid()])->assertConflict();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_qr_rechecks_employee_scope_security_version_and_closed_cash(): void
    {
        $work = $this->qrWork();
        $path = '/api/v1/capture-public/'.$work['selector'].'/status';
        $data = ['secret' => $work['secret']];
        DB::table('users')->where('id', $work['owner']->id)->update(['is_active' => false]);
        $this->postJson($path, $data)->assertForbidden();
        DB::table('users')->where('id', $work['owner']->id)->update(['is_active' => true, 'all_branches' => false]);
        $this->postJson($path, $data)->assertForbidden();
        DB::table('users')->where('id', $work['owner']->id)->update(['all_branches' => true, 'mfa_version' => $work['owner']->mfa_version + 1]);
        $this->postJson($path, $data)->assertForbidden();
        DB::table('users')->where('id', $work['owner']->id)->update(['mfa_version' => $work['owner']->mfa_version]);
        DB::table('cash_sessions')->where('id', $work['work']['session']['id'])->update(['status' => 'closed']);
        $this->postJson($path, $data)->assertConflict();
        $this->assertDatabaseCount('payment_evidence', 0);
        $this->assertDatabaseCount('payments',0);
    }
}
