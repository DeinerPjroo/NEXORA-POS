<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_lot_receipts', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id', 'id'], 'purchase_lot_movement_identity'));
        Schema::table('purchase_receipt_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('inventory_lot_receipt_id')->nullable();
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id', 'inventory_lot_receipt_id'], 'purchase_receipt_lot_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_movement_id', 'id'])->on('inventory_lot_receipts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar trazabilidad de los lotes de compras.');
    }
};
