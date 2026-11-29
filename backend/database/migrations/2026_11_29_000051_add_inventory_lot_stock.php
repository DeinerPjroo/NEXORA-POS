<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_lot_receipts', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'id'], 'inventory_lot_stock_identity'));
        Schema::create('inventory_lot_balances', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->decimal('quantity', 19, 4);
            $t->unsignedInteger('revision');
            $t->unique(['tenant_id', 'inventory_lot_receipt_id'], 'inventory_lot_balance_unique');
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id'], 'inventory_lot_balance_receipt_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_lot_receipts')->restrictOnDelete();
        });
        Schema::create('inventory_lot_events', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('inventory_movement_id')->nullable();
            $t->string('kind', 20);
            $t->string('purpose', 20)->nullable();
            foreach (['before_quantity', 'after_quantity', 'difference'] as $key) {
                $t->decimal($key, 19, 4);
            }
            $t->unsignedInteger('balance_revision');
            $t->boolean('confirmed_quantity');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'inventory_movement_id'], 'inventory_lot_event_movement_unique');
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id'], 'inventory_lot_event_receipt_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_lot_receipts')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id'], 'inventory_lot_event_movement_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_movements')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar asignaciones y salidas de lotes.');
    }
};
