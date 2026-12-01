<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_consumption_entries', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_consumption_id', 'id'], 'entry_resolution_identity'));
        Schema::create('inventory_consumption_resolutions', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_consumption_id', 'inventory_consumption_entry_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('inventory_movement_id')->nullable();
            $t->unsignedInteger('revision');
            $t->string('kind', 20);
            foreach (['quantity', 'before_remaining', 'after_remaining'] as $key) {
                $t->decimal($key, 19, 4);
            }
            $t->boolean('confirmed_quantity');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'inventory_consumption_entry_id', 'revision'], 'resolution_revision_unique');
            $t->unique(['tenant_id', 'inventory_movement_id'], 'resolution_movement_unique');
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_consumption_id', 'inventory_consumption_entry_id'], 'resolution_entry_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_consumption_id', 'id'])->on('inventory_consumption_entries')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id'], 'resolution_movement_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_movements')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'resolution_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar historia de mermas y recuperaciones.');
    }
};
