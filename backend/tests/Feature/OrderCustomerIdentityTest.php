<?php

namespace Tests\Feature;

use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderCustomerIdentityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $branch;

    private array $item;

    protected function setUp(): void
    {
        parent::setUp();
        PermissionCatalog::seed();
        $this->owner = $this->company('customer@example.test');
        $this->actingAs($this->owner)->withHeader('Origin', 'http://127.0.0.1:5173');
        [$this->branch, $this->item] = $this->scope(function () {
            $c = Category::create(['name' => 'Carta', 'color' => '#7258df']);
            $p = Product::create(['name' => 'Pizza', 'sku' => 'CUSTOMER', 'category_id' => $c->id, 'sale_price' => '10000', 'is_active' => true, 'is_available' => true]);

            return [Branch::firstOrFail()->id, ['product_id' => $p->id, 'product_revision' => 1, 'quantity' => 1, 'expected_unit_price' => '10000']];
        });
    }

    private function company(string $email): User
    {
        return app(RegisterCompany::class)->execute(['company_name' => 'Clientes', 'business_type' => 'restaurant', 'branch_name' => 'Principal', 'name' => 'Ana', 'email' => $email, 'password' => 'SeguraNexora123']);
    }

    private function scope(callable $fn): mixed
    {
        return app(TenantContext::class)->run($this->owner->tenant_id, $fn);
    }

    private function key(): array
    {
        return ['idempotency_key' => (string) Str::uuid()];
    }

    private function order(string $channel = 'takeaway'): array
    {
        return $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $this->branch, 'currency' => 'COP', 'channel' => $channel, 'customer_name' => 'Laura', 'reference' => '3001234567', 'notes' => 'Sin cebolla', 'items' => [$this->item], ...($channel === 'delivery' ? ['delivery' => ['recipient_name' => 'Laura', 'phone' => '3001234567', 'address' => 'Calle 10 número 20']] : [])])->assertCreated()->json('data');
    }

    private function body(int $revision = 1): array
    {
        return [...$this->key(), 'revision' => $revision, 'customer_name' => 'Carlos', 'reference' => '3101234567', 'reason' => 'Cambio de persona que recoge'];
    }

    private function customer(string $name = 'Laura'): array
    {
        return $this->postJson('/api/v1/customers', [...$this->key(), 'branch_id' => $this->branch, 'name' => $name, 'phone' => '3001234567'])->assertCreated()->json('data');
    }

    private function linked(array $c, string $channel = 'takeaway', array $extra = []): array
    {
        return $this->postJson('/api/v1/orders', [...$this->key(), 'branch_id' => $this->branch, 'channel' => $channel, 'currency' => 'COP', 'customer_id' => $c['id'], 'customer_revision' => $c['revision'], 'customer_name' => 'Nombre no confiable', 'items' => [$this->item], ...$extra])->assertCreated()->json('data');
    }

    public function test_both_channels_link_authoritative_customer_and_history_never_matches_names(): void
    {
        $c = $this->customer();
        $first = $this->linked($c);
        $this->linked($c, 'dine_in');
        $this->order();
        $this->getJson('/api/v1/customers/'.$c['id'].'/history')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame('Laura', $first['customer_name']);
        $this->getJson('/api/v1/orders/'.$first['id'].'/customer')->assertOk()->assertJsonPath('data.book_customer.id', $c['id'])->assertJsonPath('data.linked_to_book', true);
        $this->scope(function () use ($first, $c) {
            $order = Order::findOrFail($first['id']);
            $this->assertSame($c['id'], $order->customer_id);
            $this->assertSame('Laura', $order->customer_snapshot['name']);
        });
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_explicit_relink_and_unlink_are_revisioned_audited_and_do_not_change_items(): void
    {
        $c = $this->customer();
        $other = $this->customer('Carlos');
        $order = $this->linked($c);
        $path = '/api/v1/orders/'.$order['id'].'/customer';
        $this->putJson($path, $this->body())->assertUnprocessable();
        $body = [...$this->body(), 'customer_id' => $other['id'], 'customer_revision' => 1];
        $next = $this->putJson($path, $body)->assertOk()->assertJsonPath('data.customer_name', 'Carlos')->json('data');
        $this->putJson($path, $body)->assertOk()->assertJsonPath('data.revision', $next['revision']);
        $this->assertSame($order['items'], $next['items']);
        $this->assertSame($order['subtotal'], $next['subtotal']);
        $this->putJson($path, [...$this->body($next['revision']), 'customer_id' => null, 'customer_name' => 'Invitado'])->assertOk()->assertJsonPath('data.customer_name', 'Invitado');
        $this->getJson($path)->assertOk()->assertJsonPath('data.book_customer', null)->assertJsonPath('data.linked_to_book', false);
        $this->putJson($path, [...$this->body(1), 'customer_id' => $c['id'], 'customer_revision' => 1])->assertConflict();
    }

    public function test_linking_checks_customer_permission_branch_revision_and_immutable_snapshot_input(): void
    {
        $c = $this->customer();
        $body = [...$this->key(), 'branch_id' => $this->branch, 'channel' => 'takeaway', 'currency' => 'COP', 'customer_id' => $c['id'], 'customer_revision' => 99, 'items' => [$this->item]];
        $this->postJson('/api/v1/orders', $body)->assertConflict();
        $this->postJson('/api/v1/orders', [...$body, 'customer_snapshot' => ['id' => $c['id']]])->assertUnprocessable();
        $other = $this->company('identity-other@example.test');
        $this->actingAs($other);
        $branch = app(TenantContext::class)->run($other->tenant_id, fn () => Branch::firstOrFail()->id);
        $foreign = $this->postJson('/api/v1/customers', [...$this->key(), 'branch_id' => $branch, 'name' => 'Ajeno', 'phone' => '3009999999'])->assertCreated()->json('data');
        $this->actingAs($this->owner);
        $this->postJson('/api/v1/orders', [...$body, 'customer_id' => $foreign['id'], 'customer_revision' => 1])->assertNotFound();
        $role = $this->scope(fn () => Role::create(['name' => 'Pedidos sin libreta', 'is_owner' => false]));
        $role->permissions()->attach(Permission::whereIn('key', ['orders.view', 'orders.manage', 'catalog.view'])->pluck('id'), ['tenant_id' => $this->owner->tenant_id]);
        $order = $this->linked($c);
        $this->owner->role_id = $role->id;
        $this->owner->save();
        $this->actingAs($this->owner->fresh());
        $this->getJson('/api/v1/orders/'.$order['id'].'/customer')->assertOk()->assertJsonPath('data.book_customer', null);
        $this->postJson('/api/v1/orders', [...$body, 'customer_revision' => 1])->assertForbidden();
        $this->putJson('/api/v1/orders/'.$order['id'].'/customer', [...$this->body(), 'customer_id' => null])->assertForbidden();
    }

    public function test_failed_identity_update_audit_preserves_original_link_and_exact_retry(): void
    {
        $c = $this->customer();
        $other = $this->customer('Carlos');
        $order = $this->linked($c);
        $fail = true;
        AuditLog::creating(function ($log) use (&$fail) {
            if ($fail && $log->action === 'order.customer.updated') {
                throw new \RuntimeException('Audit unavailable');
            }
        });
        $body = [...$this->body(), 'customer_id' => $other['id'], 'customer_revision' => 1];
        $url = '/api/v1/orders/'.$order['id'].'/customer';
        $this->putJson($url, $body)->assertServerError();
        $this->getJson($url)->assertOk()->assertJsonPath('data.book_customer.id', $c['id'])->assertJsonPath('data.revision', 1);
        $fail = false;
        $this->putJson($url, $body)->assertOk();
        $this->putJson($url, $body)->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.book_customer.id', $other['id'])->assertJsonPath('data.revision', 2);
    }

    public function test_table_additions_preserve_customer_and_cannot_silently_reassign_identity(): void
    {
        $c = $this->customer();
        $other = $this->customer('Carlos');
        $room = $this->postJson('/api/v1/dining-rooms', [...$this->key(), 'branch_id' => $this->branch, 'name' => 'Salon', 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('data');
        $table = $this->postJson('/api/v1/dining-rooms/'.$room['id'].'/tables', [...$this->key(), 'room_revision' => 1, 'name' => 'Mesa 1', 'shape' => 'square', 'capacity' => 4, 'color' => '#7258df', 'is_active' => true])->assertCreated()->json('data');
        $session = $this->postJson('/api/v1/dining-sessions', [...$this->key(), 'branch_id' => $this->branch, 'guest_count' => 2, 'waiter_id' => null, 'notes' => '', 'tables' => [['id' => $table['id'], 'revision' => 1]]])->assertCreated()->json('data');
        $order = $this->linked($c, 'dine_in', ['dining_session_id' => $session['id'], 'dining_session_revision' => 1]);
        $append = [...$this->key(), 'branch_id' => $this->branch, 'channel' => 'dine_in', 'currency' => 'COP', 'append_order_id' => $order['id'], 'order_revision' => 1, 'dining_session_id' => $session['id'], 'dining_session_revision' => 2, 'items' => [$this->item]];
        $this->postJson('/api/v1/orders', [...$append, 'customer_id' => $other['id'], 'customer_revision' => 1])->assertUnprocessable();
        $this->postJson('/api/v1/orders', $append)->assertCreated()->assertJsonPath('data.id', $order['id'])->assertJsonPath('data.subtotal', '20000.0000');
        $this->getJson('/api/v1/orders/'.$order['id'].'/customer')->assertOk()->assertJsonPath('data.book_customer.id', $c['id']);
        $this->assertDatabaseCount('orders', 1);
    }
}
