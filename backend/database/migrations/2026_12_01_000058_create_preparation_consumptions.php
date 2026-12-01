<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->pretending() || ! Schema::hasColumn('inventory_movements', 'origin')) {
            Schema::table('inventory_movements', fn (Blueprint $t) => $t->string('origin', 20)->default('manual'));
        }
        if (DB::connection()->pretending() || ! Schema::hasIndex('kitchen_ticket_lines', 'kline_consumption_identity')) {
            Schema::table('kitchen_ticket_lines', fn (Blueprint $t) => $t->unique(['tenant_id', 'order_id', 'kitchen_ticket_id', 'order_item_id', 'id'], 'kline_consumption_identity'));
        }
        if (DB::connection()->pretending() || ! Schema::hasIndex('inventory_item_costs', 'cost_consumption_identity')) {
            Schema::table('inventory_item_costs', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'id'], 'cost_consumption_identity'));
        }
        if ($this->missing('inventory_consumption_policies')) {
            Schema::create('inventory_consumption_policies', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id');
                $t->unsignedBigInteger('branch_id');
                $t->unsignedInteger('revision')->default(1);
                $t->boolean('is_enabled')->default(false);
                $t->boolean('allow_unassigned')->default(false);
                $t->timestamps();
                $t->unique(['tenant_id', 'branch_id']);
                $t->unique(['tenant_id', 'branch_id', 'id'], 'consumption_policy_identity');
                $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            });
        }
        if ($this->missing('inventory_consumptions')) {
            Schema::create('inventory_consumptions', function (Blueprint $t) {
                $t->id();
                foreach (['tenant_id', 'branch_id', 'order_id', 'order_item_id', 'kitchen_ticket_id', 'kitchen_ticket_line_id', 'recipe_id', 'recipe_version_id', 'actor_id', 'inventory_consumption_policy_id'] as $key) {
                    $t->unsignedBigInteger($key);
                }
                $t->unsignedInteger('ordered_quantity');
                $t->uuid('operation_key');
                $t->unsignedInteger('policy_revision');
                $t->json('recipe_snapshot');
                $t->json('cost_snapshot');
                $t->timestamp('created_at');
                $t->unique(['tenant_id', 'order_item_id']);
                $t->unique(['tenant_id', 'branch_id', 'order_id', 'id'], 'consumption_order_identity');
                $t->foreign(['tenant_id', 'branch_id', 'order_id'], 'consumption_order_fk')->references(['tenant_id', 'branch_id', 'id'])->on('orders')->restrictOnDelete();
                $t->foreign(['tenant_id', 'order_id', 'kitchen_ticket_id', 'order_item_id', 'kitchen_ticket_line_id'], 'consumption_kline_fk')->references(['tenant_id', 'order_id', 'kitchen_ticket_id', 'order_item_id', 'id'])->on('kitchen_ticket_lines')->restrictOnDelete();
                $t->foreign(['tenant_id', 'recipe_id', 'recipe_version_id'], 'consumption_recipe_fk')->references(['tenant_id', 'recipe_id', 'id'])->on('recipe_versions')->restrictOnDelete();
                $t->foreign(['tenant_id', 'branch_id', 'inventory_consumption_policy_id'], 'consumption_policy_fk')->references(['tenant_id', 'branch_id', 'id'])->on('inventory_consumption_policies')->restrictOnDelete();
                $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            });
        }
        if ($this->missing('inventory_consumption_entries')) {
            Schema::create('inventory_consumption_entries', function (Blueprint $t) {
                $t->id();
                foreach (['tenant_id', 'branch_id', 'order_id', 'inventory_consumption_id', 'inventory_item_id', 'inventory_movement_id'] as $key) {
                    $t->unsignedBigInteger($key);
                }
                $t->unsignedBigInteger('inventory_item_cost_id')->nullable();
                $t->decimal('quantity', 19, 4);
                $t->string('unit', 10);
                $t->string('item_name', 120);
                $t->string('stock_pool', 20)->default('unassigned');
                $t->unique(['tenant_id', 'inventory_movement_id'], 'consumption_entry_movement_unique');
                $t->foreign(['tenant_id', 'branch_id', 'order_id', 'inventory_consumption_id'], 'consumption_entry_root_fk')->references(['tenant_id', 'branch_id', 'order_id', 'id'])->on('inventory_consumptions')->restrictOnDelete();
                $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id'], 'consumption_entry_movement_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_movements')->restrictOnDelete();
                $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_item_cost_id'], 'consumption_entry_cost_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_item_costs')->restrictOnDelete();
            });
        }
        if ($this->missing('inventory_consumption_aliases')) {
            Schema::create('inventory_consumption_aliases', function (Blueprint $t) {
                $t->id();
                foreach (['tenant_id', 'branch_id', 'order_id', 'order_item_id', 'inventory_consumption_id', 'actor_id'] as $key) {
                    $t->unsignedBigInteger($key);
                }
                $t->string('reason', 250);
                $t->timestamp('created_at');
                $t->unique(['tenant_id', 'order_item_id']);
                $t->foreign(['tenant_id', 'order_id', 'order_item_id'], 'consumption_alias_item_fk')->references(['tenant_id', 'order_id', 'id'])->on('order_items')->restrictOnDelete();
                $t->foreign(['tenant_id', 'branch_id', 'order_id', 'inventory_consumption_id'], 'consumption_alias_root_fk')->references(['tenant_id', 'branch_id', 'order_id', 'id'])->on('inventory_consumptions')->restrictOnDelete();
                $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            });
        }
        // MySQL DDL no es transaccional: completar solo restricciones faltantes
        // si una instalacion interrumpida ya creo la tabla de entradas.
        if (! DB::connection()->pretending() && in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            if (! Schema::hasIndex('inventory_consumption_entries', 'consumption_entry_movement_unique')) {
                Schema::table('inventory_consumption_entries', fn (Blueprint $t) => $t->unique(['tenant_id', 'inventory_movement_id'], 'consumption_entry_movement_unique'));
            }
            $known = array_column(Schema::getForeignKeys('inventory_consumption_entries'), 'name');
            foreach ([
                'consumption_entry_root_fk' => [['tenant_id', 'branch_id', 'order_id', 'inventory_consumption_id'], ['tenant_id', 'branch_id', 'order_id', 'id'], 'inventory_consumptions'],
                'consumption_entry_movement_fk' => [['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id'], ['tenant_id', 'branch_id', 'inventory_item_id', 'id'], 'inventory_movements'],
                'consumption_entry_cost_fk' => [['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_item_cost_id'], ['tenant_id', 'branch_id', 'inventory_item_id', 'id'], 'inventory_item_costs'],
            ] as $name => [$columns,$references,$table]) {
                if (! in_array($name, $known, true)) {
                    Schema::table('inventory_consumption_entries', fn (Blueprint $t) => $t->foreign($columns, $name)->references($references)->on($table)->restrictOnDelete());
                }
            }
        }
    }

    private function missing(string $table): bool
    {
        return DB::connection()->pretending() || ! Schema::hasTable($table);
    }

    public function down(): void
    {
        throw new LogicException('Conservar consumos y trazabilidad de preparacion.');
    }
};
