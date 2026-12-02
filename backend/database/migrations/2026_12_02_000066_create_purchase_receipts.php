<?php

use App\Domains\Identity\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_events', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'purchase_order_id', 'id'], 'purchase_event_receipt_identity'));
        Schema::table('purchase_order_lines', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'purchase_order_id', 'inventory_item_id', 'id'], 'purchase_line_receipt_identity'));
        Schema::create('purchase_receipts', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'purchase_order_id', 'purchase_order_event_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision');
            $t->string('reference', 100)->nullable();
            $t->string('reason', 250);
            $t->boolean('confirmed_received');
            $t->boolean('accept_unassigned_stock');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'branch_id', 'purchase_order_id', 'id'], 'purchase_receipt_identity');
            $t->unique(['tenant_id', 'purchase_order_event_id'], 'purchase_receipt_event_unique');
            $t->foreign(['tenant_id', 'branch_id', 'purchase_order_id', 'purchase_order_event_id'], 'purchase_receipt_event_fk')->references(['tenant_id', 'branch_id', 'purchase_order_id', 'id'])->on('purchase_order_events')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'purchase_receipt_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('purchase_receipt_lines', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'purchase_order_id', 'purchase_receipt_id', 'purchase_order_line_id', 'inventory_item_id', 'inventory_movement_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->decimal('quantity', 19, 4);
            $t->string('item_name', 120);
            $t->string('unit', 10);
            $t->unique(['tenant_id', 'inventory_movement_id'], 'purchase_receipt_movement_unique');
            $t->unique(['tenant_id', 'purchase_receipt_id', 'purchase_order_line_id'], 'purchase_receipt_line_unique');
            $t->foreign(['tenant_id', 'branch_id', 'purchase_order_id', 'purchase_receipt_id'], 'purchase_receipt_line_root_fk')->references(['tenant_id', 'branch_id', 'purchase_order_id', 'id'])->on('purchase_receipts')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'purchase_order_id', 'inventory_item_id', 'purchase_order_line_id'], 'purchase_receipt_source_fk')->references(['tenant_id', 'branch_id', 'purchase_order_id', 'inventory_item_id', 'id'])->on('purchase_order_lines')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id'], 'purchase_receipt_movement_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_movements')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        $key = 'purchases.receive';
        [$name, $group] = PermissionCatalog::ALL[$key];
        DB::table('permissions')->updateOrInsert(['key' => $key], ['name' => $name, 'group' => $group]);
        $id = DB::table('permissions')->where('key', $key)->value('id');
        DB::table('roles')->where('is_owner', true)->orderBy('id')->chunkById(100, function ($roles) use ($id) {
            foreach ($roles as $role) {
                DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar recepciones fisicas y trazabilidad del inventario.');
    }
};
