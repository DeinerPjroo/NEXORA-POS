<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_transfers', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'inventory_item_id', 'from_branch_id', 'to_branch_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->decimal('quantity', 19, 4);
            $t->boolean('confirmed_handover');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'inventory_item_id', 'id'], 'inventory_transfer_identity');
            $t->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->restrictOnDelete();
            $t->foreign(['tenant_id', 'from_branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'to_branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::table('inventory_movements', function (Blueprint $t) {
            $t->unsignedBigInteger('inventory_transfer_id')->nullable();
            $t->foreign(['tenant_id', 'inventory_item_id', 'inventory_transfer_id'], 'inventory_movement_transfer_fk')->references(['tenant_id', 'inventory_item_id', 'id'])->on('inventory_transfers')->restrictOnDelete();
            $t->unique(['tenant_id', 'inventory_transfer_id', 'direction'], 'inventory_transfer_leg_unique');
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar los traslados y su kardex.');
    }
};
