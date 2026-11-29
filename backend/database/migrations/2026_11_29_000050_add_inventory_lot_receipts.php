<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'id'], 'inventory_movement_lot_identity'));
        Schema::create('inventory_lot_receipts', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->string('lot_code', 80);
            $t->date('expires_on')->nullable();
            $t->string('timezone', 64);
            $t->decimal('quantity', 19, 4);
            $t->string('item_name', 120);
            $t->string('unit', 10);
            $t->string('reason', 250);
            $t->boolean('confirmed_received');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'inventory_movement_id'], 'inventory_lot_receipt_movement_unique');
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id'], 'inventory_lot_receipt_movement_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_movements')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar recepciones y vencimientos historicos.');
    }
};
