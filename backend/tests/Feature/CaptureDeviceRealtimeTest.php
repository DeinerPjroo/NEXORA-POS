<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Sales\CaptureDeviceChanged;
use App\Domains\Sales\CaptureDeviceRealtime;
use App\Domains\Sales\PaymentMethodPolicy;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PaymentCaptureDevice;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CaptureDeviceRealtimeTest extends TestCase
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

    private function reverb(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test-key', 'broadcasting.connections.reverb.secret' => 'test-secret', 'broadcasting.connections.reverb.app_id' => 'test-app', 'broadcasting.connections.reverb.options.host' => '127.0.0.1', 'broadcasting.connections.reverb.options.port' => 8086, 'broadcasting.connections.reverb.options.scheme' => 'http']);
    }

    public function test_capture_auxiliary_realtime_signs_only_its_device_channel_and_never_authenticates_payments(): void
    {
        $work = $this->deviceWork();
        $cookie = $this->pairPhone($work);
        $this->withUnencryptedCookies([$cookie['name'] => $cookie['value']]);
        $this->reverb();
        $config = $this->getJson('/api/v1/capture-public/device/realtime')->assertOk()->assertJsonPath('enabled', true)->assertJsonMissing(['secret' => 'test-secret'])->json();
        $channel = 'private-'.$config['channel'];
        $response = $this->postJson('/api/v1/capture-public/device/broadcast-auth', ['socket_id' => '123.456', 'channel_name' => $channel])->assertOk();
        $this->assertSame('test-key:'.hash_hmac('sha256', '123.456:'.$channel, 'test-secret'), $response->json('auth'));
        $this->postJson('/api/v1/capture-public/device/broadcast-auth', ['socket_id' => '123.456', 'channel_name' => 'private-payments.'.$work['owner']->tenant_id.'.'.$work['work']['order']['branch_id']])->assertForbidden();
        $this->postJson('/api/v1/capture-public/device/broadcast-auth', ['socket_id' => '123.456', 'channel_name' => 'private-capture-device.'.Str::uuid()])->assertForbidden();
        $this->getJson('/api/v1/payment-verifications')->assertUnauthorized();
        config(['broadcasting.default' => 'null']);
        $this->getJson('/api/v1/capture-public/device/realtime')->assertExactJson(['enabled' => false]);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_capture_auxiliary_realtime_rechecks_expiry_and_revoke_without_exposing_queue(): void
    {
        $work = $this->deviceWork();
        $cookie = $this->pairPhone($work);
        $this->withUnencryptedCookies([$cookie['name'] => $cookie['value']]);
        $this->reverb();
        $device = DB::table('payment_capture_devices')->first();
        DB::table('payment_capture_devices')->where('id', $device->id)->update(['revoked_at' => now()]);
        $this->getJson('/api/v1/capture-public/device/realtime')->assertUnauthorized();
        $this->postJson('/api/v1/capture-public/device/broadcast-auth', ['socket_id' => '123.456', 'channel_name' => 'private-capture-device.'.$device->public_id])->assertUnauthorized();
        DB::table('payment_capture_devices')->where('id', $device->id)->update(['revoked_at' => null, 'expires_at' => now()->subMinute()]);
        $this->getJson('/api/v1/capture-public/device/realtime')->assertUnauthorized();
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_capture_device_events_are_minimal_coalesced_and_rollback_safe(): void
    {
        $work = $this->deviceWork();
        $cookie = $this->pairPhone($work);
        $this->reverb();
        Event::fake([CaptureDeviceChanged::class]);
        $device = app(TenantContext::class)->run($work['owner']->tenant_id, fn () => PaymentCaptureDevice::firstOrFail());
        DB::beginTransaction();
        CaptureDeviceRealtime::changed($device);
        DB::rollBack();
        Event::assertNotDispatched(CaptureDeviceChanged::class);
        DB::transaction(function () use ($device) {
            CaptureDeviceRealtime::changed($device);
            CaptureDeviceRealtime::changed($device);
        });
        Event::assertDispatchedTimes(CaptureDeviceChanged::class, 1);
        $event = new CaptureDeviceChanged($device->public_id);
        $this->assertSame(['refresh' => true], $event->broadcastWith());
        $this->assertSame('private-capture-device.'.$device->public_id, (string) $event->broadcastOn()[0]);
    }
}
