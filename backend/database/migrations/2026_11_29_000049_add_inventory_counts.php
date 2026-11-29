<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_counts', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'inventory_item_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            foreach (['before_quantity', 'counted_quantity', 'difference'] as $key) {
                $t->decimal($key, 19, 4);
            }
            $t->unsignedInteger('balance_revision');
            $t->string('item_name', 120);
            $t->string('unit', 10);
            $t->boolean('confirmed_count');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'id'], 'inventory_count_identity');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::table('inventory_movements', function (Blueprint $t) {
            $t->unsignedBigInteger('inventory_count_id')->nullable();
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_count_id'], 'inventory_movement_count_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_counts')->restrictOnDelete();
            $t->unique(['tenant_id', 'inventory_count_id'], 'inventory_count_movement_unique');
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar conteos y ajustes historicos.');
    }
};
