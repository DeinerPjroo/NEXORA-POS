<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_lot_receipts', fn (Blueprint $t) => $t->unique(['tenant_id', 'inventory_item_id', 'id'], 'inventory_lot_lineage_identity'));
        Schema::table('inventory_transfers', function (Blueprint $t) {
            $t->unsignedBigInteger('source_lot_receipt_id')->nullable();
            $t->foreign(['tenant_id', 'from_branch_id', 'inventory_item_id', 'source_lot_receipt_id'], 'inventory_transfer_source_lot_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_lot_receipts')->restrictOnDelete();
        });
        Schema::table('inventory_lot_receipts', function (Blueprint $t) {
            $t->unsignedBigInteger('source_lot_receipt_id')->nullable();
            $t->unsignedBigInteger('inventory_transfer_id')->nullable();
            $t->foreign(['tenant_id', 'inventory_item_id', 'source_lot_receipt_id'], 'inventory_lot_source_receipt_fk')->references(['tenant_id', 'inventory_item_id', 'id'])->on('inventory_lot_receipts')->restrictOnDelete();
            $t->foreign(['tenant_id', 'inventory_item_id', 'inventory_transfer_id'], 'inventory_lot_transfer_fk')->references(['tenant_id', 'inventory_item_id', 'id'])->on('inventory_transfers')->restrictOnDelete();
            $t->unique(['tenant_id', 'inventory_transfer_id'], 'inventory_lot_transfer_receipt_unique');
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar trazabilidad de traslados por lote.');
    }
};
