<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_item_costs', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'inventory_item_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision');
            $t->decimal('unit_cost', 19, 4)->nullable();
            $t->string('currency', 3);
            $t->string('unit', 10);
            $t->string('item_name', 120);
            $t->string('effective_on', 10);
            $t->dateTime('effective_at');
            $t->string('timezone', 64);
            $t->string('source', 160);
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'revision'], 'inventory_cost_revision_unique');
            $t->index(['tenant_id', 'branch_id', 'inventory_item_id', 'effective_at', 'revision'], 'inventory_cost_effective_idx');
            $t->foreign(['tenant_id', 'branch_id'], 'inventory_cost_branch_fk')->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'inventory_item_id'], 'inventory_cost_item_fk')->references(['tenant_id', 'id'])->on('inventory_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'inventory_cost_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar historia de costos de insumos.');
    }
};
