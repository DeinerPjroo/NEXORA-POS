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
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'supplier_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('supplier_revision');
            $t->unsignedInteger('revision')->default(1);
            $t->json('supplier_snapshot');
            $t->string('currency', 3);
            $t->string('reference', 100)->nullable();
            $t->text('notes')->nullable();
            $t->string('reason', 250);
            $t->decimal('base_total', 19, 4);
            $t->unsignedInteger('calculation_version')->default(1);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'branch_id', 'id'], 'purchase_order_branch_identity');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('purchase_order_lines', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'purchase_order_id', 'inventory_item_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('position');
            $t->string('item_name', 120);
            $t->string('item_code', 40);
            $t->string('unit', 10);
            foreach (['quantity', 'unit_cost', 'base_amount'] as $key) {
                $t->decimal($key, 19, 4);
            }
            $t->unique(['tenant_id', 'purchase_order_id', 'position'], 'purchase_line_position_unique');
            $t->foreign(['tenant_id', 'branch_id', 'purchase_order_id'], 'purchase_line_order_fk')->references(['tenant_id', 'branch_id', 'id'])->on('purchase_orders')->restrictOnDelete();
            $t->foreign(['tenant_id', 'inventory_item_id'], 'purchase_line_item_fk')->references(['tenant_id', 'id'])->on('inventory_items')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['purchases.view', 'purchases.manage'] as $key) {
            [$name, $group] = PermissionCatalog::ALL[$key];
            DB::table('permissions')->updateOrInsert(['key' => $key], ['name' => $name, 'group' => $group]);
            $id = DB::table('permissions')->where('key', $key)->value('id');
            DB::table('roles')->where('is_owner', true)->orderBy('id')->chunkById(100, function ($roles) use ($id) {
                foreach ($roles as $role) {
                    DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
                }
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Conservar ordenes y snapshots de compras.');
    }
};
