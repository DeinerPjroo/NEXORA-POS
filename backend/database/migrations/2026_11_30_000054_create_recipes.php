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
        Schema::create('recipes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('product_id');
            $t->unsignedInteger('revision')->default(0);
            $t->timestamps();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'product_id']);
            $t->foreign(['tenant_id', 'product_id'])->references(['tenant_id', 'id'])->on('products')->restrictOnDelete();
        });
        Schema::create('recipe_versions', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'recipe_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('version');
            $t->string('name', 120);
            $t->text('description')->nullable();
            $t->decimal('yield_quantity', 15, 4);
            $t->string('yield_unit', 10);
            $t->unsignedInteger('portions');
            $t->decimal('waste_percent', 5, 2);
            $t->boolean('is_active');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'recipe_id', 'version']);
            $t->unique(['tenant_id', 'id']);
            $t->foreign(['tenant_id', 'recipe_id'])->references(['tenant_id', 'id'])->on('recipes')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('recipe_ingredients', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'recipe_version_id', 'inventory_item_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->string('item_name', 120);
            $t->decimal('quantity', 15, 4);
            $t->string('unit', 10);
            $t->decimal('base_quantity', 15, 4);
            $t->string('base_unit', 10);
            $t->unique(['tenant_id', 'recipe_version_id', 'inventory_item_id'], 'recipe_ingredient_unique');
            $t->foreign(['tenant_id', 'recipe_version_id'])->references(['tenant_id', 'id'])->on('recipe_versions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['recipes.view', 'recipes.manage'] as $key) {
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
        throw new LogicException('Conservar versiones de recetas; usar migracion compensatoria.');
    }
};
