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
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaptureDeviceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->withCredentials();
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

    private function deviceWork(): array
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'required', 'evidence_upload' => false, 'evidence_device' => true]]);
        $work = $this->work($owner);
        $qr = $this->postJson('/api/v1/capture-devices/pairing', ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $work['session']['id'], 'lease_minutes' => 60])->assertCreated()->json('data');
        $parts = parse_url($qr['url']);

        return compact('owner', 'method', 'work', 'qr') + ['selector' => basename($parts['path']), 'secret' => $parts['fragment']];
    }

    private function pairPhone(array $work): array
    {
        Auth::forgetGuards();
        $body = ['secret' => $work['secret'], 'idempotency_key' => (string) Str::uuid(), 'name' => 'Telefono de caja'];
        $response = $this->postJson('/api/v1/capture-public/pair/'.$work['selector'], $body)->assertCreated();
        $cookies = $response->headers->getCookies();
        $this->assertCount(1, $cookies);
        $this->assertTrue($cookies[0]->isHttpOnly());
        $this->assertSame('/api/v1/capture-public/device', $cookies[0]->getPath());
        $this->postJson('/api/v1/capture-public/pair/'.$work['selector'], $body)->assertCreated();
        $this->assertDatabaseCount('payment_capture_devices', 1);

        return ['name' => $cookies[0]->getName(), 'value' => $cookies[0]->getValue()];
    }

    public function test_linked_phone_queue_keeps_requests_and_uploads_partial_payments_without_business_login(): void
    {
        $w = $this->deviceWork();
        $cookie = $this->pairPhone($w);
        $this->withUnencryptedCookies([$cookie['name'] => $cookie['value']]);
        $this->getJson('/api/v1/capture-public/device/queue')->assertOk()->assertJsonCount(0, 'data.requests');
        $this->assertGuest('web');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        Auth::forgetGuards();
        $this->actingAs($w['owner'], 'web');
        $device = $this->getJson('/api/v1/capture-devices?cash_session_id='.$w['work']['session']['id'])->assertOk()->json('data.0');
        $first = $this->capture($w['work'], $w['method'], ['capture_channel' => 'device', 'capture_device_id' => $device['id'], 'amount' => '50']);
        $second = $this->capture($w['work'], $w['method'], ['capture_channel' => 'device', 'capture_device_id' => $device['id'], 'amount' => '50.01']);
        Auth::forgetGuards();
        $this->getJson('/api/v1/capture-public/device/queue')->assertOk()->assertJsonCount(2, 'data.requests')->assertJsonMissingPath('data.requests.0.order_id');
        $a = ['idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('a.jpg')];
        $this->post('/api/v1/capture-public/device/requests/'.$first['public_id'].'/evidence', $a, ['Accept' => 'application/json'])->assertCreated();
        $this->getJson('/api/v1/capture-public/device/queue')->assertJsonCount(1, 'data.requests')->assertJsonPath('data.requests.0.public_id', $second['public_id']);
        $b = ['idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('b.jpg')];
        $this->post('/api/v1/capture-public/device/requests/'.$second['public_id'].'/evidence', $b, ['Accept' => 'application/json'])->assertCreated();
        $this->assertDatabaseCount('payments', 0);
        $this->assertGuest('web');
        Auth::forgetGuards();
        $this->actingAs($w['owner'], 'web');
        $aId = $this->getJson('/api/v1/payment-captures/'.$first['id'])->assertOk()->json('data.evidence_id');
        $bId = $this->getJson('/api/v1/payment-captures/'.$second['id'])->assertOk()->json('data.evidence_id');
        $sale = $this->postJson('/api/v1/orders/'.$w['work']['order']['id'].'/collect', $this->payload($w['work'], $w['method'], ['payment_amount' => '50', 'received_amount' => '50', 'evidence_id' => $aId]))->assertCreated()->json('data');
        $command = ['idempotency_key' => (string) Str::uuid(), 'cash_session_id' => $w['work']['session']['id'], 'cash_revision' => 2, 'sale_revision' => $sale['revision'], 'expected_balance' => '50.01', 'payments' => [['payment_method_id' => $w['method']['id'], 'method_revision' => 1, 'amount' => '50.01', 'received_amount' => '50.01', 'reference' => 'Segundo comprobante', 'evidence_id' => $bId]]];
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', $command)->assertConflict(); // First collection advanced the order revision; never silently rebind an older photo.
        $fresh = $this->capture($w['work'], $w['method'], ['capture_channel' => 'device', 'capture_device_id' => $device['id'], 'amount' => '50.01', 'order_revision' => 2]);
        Auth::forgetGuards();
        $this->post('/api/v1/capture-public/device/requests/'.$fresh['public_id'].'/evidence', [...$b, 'idempotency_key' => (string) Str::uuid()], ['Accept' => 'application/json'])->assertCreated();
        Auth::forgetGuards();
        $this->actingAs($w['owner'], 'web');
        $freshId = $this->getJson('/api/v1/payment-captures/'.$fresh['id'])->assertOk()->json('data.evidence_id');
        $command['idempotency_key'] = (string) Str::uuid();
        $command['payments'][0]['evidence_id'] = $freshId;
        $this->postJson('/api/v1/sales/'.$sale['id'].'/payments', $command)->assertOk()->assertJsonPath('data.balance_due', '0.0000');
        $this->assertDatabaseCount('sales', 1);
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('payment_evidence_links', 2);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('payment_evidence', ['source' => 'device', 'uploaded_by' => null, 'authorized_by' => $w['owner']->id]);
    }

    public function test_pairing_audit_failure_replays_and_revocation_blocks_only_auxiliary_phone(): void
    {
        $w = $this->deviceWork();
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'payment.capture.device.paired') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = ['secret' => $w['secret'], 'idempotency_key' => (string) Str::uuid(), 'name' => 'Telefono prueba'];
        $path = '/api/v1/capture-public/pair/'.$w['selector'];
        $this->postJson($path, $body)->assertServerError();
        $this->assertDatabaseCount('payment_capture_devices', 0);
        $this->assertDatabaseHas('payment_capture_pairings', ['id' => $w['qr']['pairing_id'], 'consumed_at' => null]);
        $fail = false;
        $result = $this->postJson($path, $body)->assertCreated();
        $cookie = $result->headers->getCookies()[0];
        $this->withUnencryptedCookies([$cookie->getName() => $cookie->getValue()]);
        $this->getJson('/api/v1/capture-public/device/queue')->assertOk();
        $device = DB::table('payment_capture_devices')->first();
        $this->postJson('/api/v1/capture-devices/'.$device->id.'/revoke', ['idempotency_key' => (string) Str::uuid()])->assertOk();
        $this->getJson('/api/v1/capture-public/device/queue')->assertUnauthorized();
        $this->getJson('/api/v1/payment-methods')->assertOk();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_auxiliary_cookie_is_tenant_scoped_expires_and_never_replaces_business_identity(): void
    {
        $work = $this->deviceWork();
        $cookie = $this->pairPhone($work);
        $device = DB::table('payment_capture_devices')->first();
        $this->withUnencryptedCookies([$cookie['name'] => $cookie['value']]);
        $other = $this->owner('device-other@example.test');
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->actingAs($other, 'web');
        $this->getJson('/api/v1/capture-devices?cash_session_id='.$work['work']['session']['id'])->assertNotFound();
        $this->postJson('/api/v1/capture-devices/'.$device->id.'/revoke', ['idempotency_key' => (string) Str::uuid()])->assertNotFound();
        $this->getJson('/api/v1/capture-public/device/queue')->assertOk()->assertJsonPath('data.device.name', 'Telefono de caja');
        $this->assertAuthenticatedAs($other, 'web');
        $this->getJson('/api/v1/payment-methods')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'cash');
        $forged = Crypt::encryptString($device->public_id.'.'.str_repeat('0', 64));
        $this->withUnencryptedCookies([$cookie['name'] => $forged]);
        $this->getJson('/api/v1/capture-public/device/queue')->assertUnauthorized();
        $this->withUnencryptedCookies([$cookie['name'] => $cookie['value']]);
        $this->travel(61)->minutes();
        $this->getJson('/api/v1/capture-public/device/queue')->assertUnauthorized();
        $this->assertDatabaseCount('payment_capture_devices', 1);
        $this->assertDatabaseCount('payments', 0);
    }
}
