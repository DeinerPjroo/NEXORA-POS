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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentEvidenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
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

    private function capture(array $work, array $method): array
    {
        $body = ['idempotency_key' => (string) Str::uuid(), 'order_id' => $work['order']['id'], 'order_revision' => 1, 'cash_session_id' => $work['session']['id'], 'payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'amount' => '100.01'];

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

    public function test_evidence_export_is_encrypted_scoped_audited_and_never_removes_originals(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'optional']]);
        $work = $this->work($owner);
        $evidence = $this->photo($this->capture($work, $method));
        $password = str_repeat('private-test-', 4);
        $body = ['evidence_ids' => [$evidence['id']], 'password' => $password, 'reason' => 'Respaldo privado solicitado'];
        $response = $this->postJson('/api/v1/payment-evidence/export', $body)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.count', 1)->assertJsonPath('data.retention', 'preserved_no_automatic_deletion');
        $bytes = base64_decode($response->json('data.archive_base64'), true);
        $this->assertSame(hash('sha256', $bytes), $response->json('data.sha256'));
        $file = tempnam(sys_get_temp_dir(), 'nx-proof-test-');
        file_put_contents($file, $bytes);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($file) === true);
        $name = 'payment-evidence/'.$evidence['id'].'.jpg';
        $this->assertFalse($zip->getFromName($name));
        $zip->setPassword($password);
        $path = DB::table('payment_evidence')->where('id', $evidence['id'])->value('stored_path');
        $this->assertSame(Storage::disk('payment_evidence')->get($path), $zip->getFromName($name));
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $this->assertSame('payment_evidence_export', $manifest['purpose']);
        $this->assertSame(hash('sha256', $zip->getFromName($name)), $manifest['files'][$name]);
        $zip->close();
        unlink($file);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_evidence', 1);
        $log = DB::table('audit_logs')->where('action', 'payment.evidence.export_prepared')->value('metadata');
        $this->assertStringNotContainsString($password, $log);
        $this->assertStringNotContainsString($path, $log);
        $this->postJson('/api/v1/payment-evidence/export', [...$body, 'password' => 'short'])->assertUnprocessable();
        $this->postJson('/api/v1/payment-evidence/export', [...$body, 'evidence_ids' => [$evidence['id'], 999999]])->assertNotFound();
        $owner->forceFill(['all_branches' => false])->save();
        DB::table('employee_branches')->where('user_id', $owner->id)->delete();
        $this->actingAs($owner->fresh())->postJson('/api/v1/payment-evidence/export', $body)->assertNotFound();
        $owner->forceFill(['all_branches' => true])->save();
        $owner->role->permissions()->detach(DB::table('permissions')->where('key', 'payments.reports.export')->value('id'));
        $this->actingAs($owner->fresh())->postJson('/api/v1/payment-evidence/export', $body)->assertForbidden();
        $this->owner('other-export@example.test');
        $this->postJson('/api/v1/payment-evidence/export', $body)->assertNotFound();
        $this->assertTrue(Storage::disk('payment_evidence')->exists($path));
    }

    public function test_evidence_export_rejects_tampered_files_and_oversized_selections_before_audit(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'optional']]);
        $work = $this->work($owner);
        $evidence = $this->photo($this->capture($work, $method));
        $body = ['evidence_ids' => [$evidence['id']], 'password' => str_repeat('private-test-', 4), 'reason' => 'Copia de prueba'];
        $path = DB::table('payment_evidence')->where('id', $evidence['id'])->value('stored_path');
        Storage::disk('payment_evidence')->put($path, 'tampered');
        $this->postJson('/api/v1/payment-evidence/export', $body)->assertConflict();
        DB::table('payment_evidence')->where('id', $evidence['id'])->update(['byte_size' => 26 * 1024 * 1024]);
        $this->postJson('/api/v1/payment-evidence/export', $body)->assertUnprocessable();
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'payment.evidence.export_prepared')->count());
        $this->assertDatabaseCount('payment_evidence', 1);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_private_evidence_is_not_money_and_required_payment_is_atomic_and_idempotent(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'required']]);
        $work = $this->work($owner);
        $url = '/api/v1/orders/'.$work['order']['id'].'/collect';
        $this->postJson($url, $this->payload($work, $method))->assertUnprocessable();
        $this->assertDatabaseCount('sales', 0);
        $capture = $this->capture($work, $method);
        $evidence = $this->photo($capture);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->get($evidence['url'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $body = $this->payload($work, $method, ['evidence_id' => $evidence['id']]);
        $this->postJson($url, $body)->assertCreated();
        $this->postJson($url, $body)->assertCreated();
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('payment_evidence_links', 1);
        $this->assertDatabaseCount('cash_movements', 0);
        $this->assertDatabaseHas('payment_captures', ['id' => $capture['id'], 'status' => 'applied']);
    }

    public function test_evidence_cannot_follow_a_changed_receiver_revision(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'optional', 'instrument_requirement' => 'optional', 'instrument_kind' => 'receiver']]);
        $work = $this->work($owner);
        $receiver = $this->postJson('/api/v1/payment-instruments', ['idempotency_key' => (string) Str::uuid(), 'kind' => 'receiver', 'code' => 'bank', 'name' => 'Banco DEMO', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => null, 'details' => ['institution' => 'DEMO', 'holder' => 'DEMO', 'identifier' => 'DEMO-1234', 'account_type' => 'savings']])->assertCreated()->json('data');
        $capture = $this->postJson('/api/v1/payment-captures', ['idempotency_key' => (string) Str::uuid(), 'order_id' => $work['order']['id'], 'order_revision' => 1, 'cash_session_id' => $work['session']['id'], 'payment_method_id' => $method['id'], 'method_revision' => $method['revision'], 'instrument_id' => $receiver['id'], 'instrument_revision' => 1, 'amount' => '100.01'])->assertCreated()->json('data');
        $evidence = $this->photo($capture);
        DB::table('payment_instruments')->where('id', $receiver['id'])->update(['revision' => 2]);
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method, ['instrument_id' => $receiver['id'], 'instrument_revision' => 2, 'evidence_id' => $evidence['id']]))->assertConflict();
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_evidence_links', 0);
    }

    public function test_wrong_amount_tenant_and_corrupted_file_cannot_be_applied(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'required']]);
        $work = $this->work($owner);
        $evidence = $this->photo($this->capture($work, $method));
        $url = '/api/v1/orders/'.$work['order']['id'].'/collect';
        $this->postJson($url, $this->payload($work, $method, ['evidence_id' => $evidence['id'], 'payment_amount' => '50', 'received_amount' => '50']))->assertConflict();
        $this->assertDatabaseCount('sales', 0);
        $path = DB::table('payment_evidence')->where('id', $evidence['id'])->value('stored_path');
        Storage::disk('payment_evidence')->put($path, 'corrupt');
        $this->postJson($url, $this->payload($work, $method, ['evidence_id' => $evidence['id']]))->assertConflict();
        $this->assertDatabaseCount('payments', 0);
        $other = $this->owner('evidence-other@example.test');
        $this->getJson($evidence['url'])->assertNotFound();
    }

    public function test_expired_capture_and_disguised_svg_are_rejected_without_files(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'optional']]);
        $work = $this->work($owner);
        $capture = $this->capture($work, $method);
        $url = '/api/v1/payment-captures/'.$capture['id'].'/evidence';
        $this->post($url, ['idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->createWithContent('fake.jpg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->travel(16)->minutes();
        $this->post($url, ['idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('r.png')], ['Accept' => 'application/json'])->assertConflict();
        $this->assertDatabaseCount('payment_evidence', 0);
        $this->assertCount(0, Storage::disk('payment_evidence')->allFiles());
    }

    public function test_cancel_wrong_order_and_permission_revocation_do_not_register_payment(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $config = [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'required'];
        $method = $this->method(['configuration' => $config]);
        $work = $this->work($owner);
        $capture = $this->capture($work, $method);
        $evidence = $this->photo($capture);
        $otherOrder = $this->postJson('/api/v1/orders', ['idempotency_key' => (string) Str::uuid(), 'branch_id' => $work['order']['branch_id'], 'channel' => 'takeaway', 'currency' => 'COP', 'items' => [['product_id' => $work['order']['items'][0]['product_id'], 'quantity' => 1, 'product_revision' => 1, 'expected_unit_price' => '100.005']]])->assertCreated()->json('data');
        $this->postJson('/api/v1/orders/'.$otherOrder['id'].'/collect', $this->payload($work, $method, ['evidence_id' => $evidence['id']]))->assertConflict();
        $body = ['idempotency_key' => (string) Str::uuid(), 'revision' => 2, 'reason' => 'Foto incorrecta'];
        $this->postJson('/api/v1/payment-captures/'.$capture['id'].'/cancel', $body)->assertOk();
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method, ['evidence_id' => $evidence['id']]))->assertConflict();
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('payment_evidence', 1);
        app(TenantContext::class)->run($owner->tenant_id, function () use ($owner) {
            $role = Role::create(['name' => 'Sin comprobantes', 'is_owner' => false]);
            $owner->role_id = $role->id;
            $owner->save();
        });
        $this->actingAs($owner->fresh())->getJson($evidence['url'])->assertForbidden();
        $this->postJson('/api/v1/payment-captures', ['idempotency_key' => (string) Str::uuid(), 'order_id' => $work['order']['id'], 'order_revision' => 1, 'cash_session_id' => $work['session']['id'], 'payment_method_id' => $method['id'], 'method_revision' => 1, 'amount' => '100.01'])->assertForbidden();
    }

    public function test_failed_audit_rolls_back_file_metadata_and_receipt_and_resize_strips_metadata(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $method = $this->method(['configuration' => [...PaymentMethodPolicy::effective(new PaymentMethod(['kind' => 'non_cash'])), 'evidence_requirement' => 'optional']]);
        $work = $this->work($owner);
        $capture = $this->capture($work, $method);
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'payment.capture.received') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = ['idempotency_key' => (string) Str::uuid(), 'image' => UploadedFile::fake()->image('big.jpg', 2500, 1000)];
        $url = '/api/v1/payment-captures/'.$capture['id'].'/evidence';
        $this->post($url, $body, ['Accept' => 'application/json'])->assertServerError();
        $this->assertDatabaseCount('payment_evidence', 0);
        $this->assertCount(0, Storage::disk('payment_evidence')->allFiles());
        $this->assertDatabaseMissing('idempotency_records', ['key' => $body['idempotency_key']]);
        $fail = false;
        $e = $this->post($url, $body, ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame(2400, $e['width']);
        $this->assertArrayNotHasKey('stored_path', $e);
        $path = DB::table('payment_evidence')->where('id', $e['id'])->value('stored_path');
        $bytes = Storage::disk('payment_evidence')->get($path);
        $this->assertStringNotContainsString('Exif', $bytes);
    }

    public function test_bank_qr_is_private_revisioned_and_never_accepted_as_payment_proof(): void
    {
        Storage::fake('payment_evidence');
        $owner = $this->owner();
        $work = $this->work($owner);
        $receiver = $this->postJson('/api/v1/payment-instruments', ['idempotency_key' => (string) Str::uuid(), 'kind' => 'receiver', 'code' => 'bank', 'name' => 'Banco DEMO', 'currency' => 'COP', 'is_active' => true, 'branch_ids' => null, 'details' => ['institution' => 'DEMO', 'holder' => 'DEMO', 'identifier' => 'DEMO-1234', 'account_type' => 'savings']])->assertCreated()->json('data');
        $body = ['idempotency_key' => (string) Str::uuid(), 'revision' => 1, 'branch_id' => $work['order']['branch_id'], 'image' => UploadedFile::fake()->image('bank.png')];
        $url = '/api/v1/payment-instruments/'.$receiver['id'].'/qr';
        $evidence = $this->post($url, $body, ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->post($url, $body, ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.id', $evidence['id']);
        $this->get($url.'?branch_id='.$work['order']['branch_id'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->getJson('/api/v1/payment-instruments')->assertJsonPath('data.0.has_bank_qr', true)->assertJsonPath('data.0.revision', 2);
        $method = $this->method();
        $this->postJson('/api/v1/orders/'.$work['order']['id'].'/collect', $this->payload($work, $method, ['evidence_id' => $evidence['id']]))->assertUnprocessable();
        $this->assertDatabaseCount('payments', 0);
        $other = $this->owner('bank-qr-other@example.test');
        $this->getJson($url.'?branch_id='.$work['order']['branch_id'])->assertNotFound();
    }
}
