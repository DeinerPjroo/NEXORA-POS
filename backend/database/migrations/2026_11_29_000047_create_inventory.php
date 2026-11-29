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
        Schema::create('inventory_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->string('code', 40);
            $t->string('unit', 10);
            $t->timestamps();
            $t->unique(['tenant_id', 'code']);
            $t->unique(['tenant_id', 'id']);
        });
        Schema::create('inventory_balances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('inventory_item_id');
            $t->decimal('quantity', 19, 4)->default(0);
            $t->unsignedInteger('revision')->default(0);
            $t->unique(['tenant_id', 'branch_id', 'inventory_item_id'], 'inventory_balance_unique');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->restrictOnDelete();
        });
        Schema::create('inventory_movements', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'inventory_item_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->string('direction', 10);
            $t->decimal('quantity', 19, 4);
            $t->decimal('before_quantity', 19, 4);
            $t->decimal('after_quantity', 19, 4);
            $t->string('item_name', 120);
            $t->string('unit', 10);
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id'], 'inventory_movement_balance_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id'])->on('inventory_balances')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['inventory.view', 'inventory.manage'] as $key) {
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
        throw new LogicException('Conservar el kardex; usar migracion compensatoria.');
    }
};
