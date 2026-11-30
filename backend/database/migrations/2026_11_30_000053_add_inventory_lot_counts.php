<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_counts', function (Blueprint $t) {
            $t->unsignedBigInteger('inventory_lot_receipt_id')->nullable();
            $t->decimal('lot_before_quantity', 19, 4)->nullable();
            $t->decimal('lot_counted_quantity', 19, 4)->nullable();
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id'], 'inventory_count_lot_receipt_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'id'])->on('inventory_lot_receipts')->restrictOnDelete();
            $t->unique(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id', 'id'], 'inventory_count_lot_event_identity');
        });
        Schema::table('inventory_lot_events', function (Blueprint $t) {
            $t->unsignedBigInteger('inventory_count_id')->nullable();
            $t->unique(['tenant_id', 'inventory_count_id'], 'inventory_lot_count_event_unique');
            $t->foreign(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id', 'inventory_count_id'], 'inventory_lot_event_count_fk')->references(['tenant_id', 'branch_id', 'inventory_item_id', 'inventory_lot_receipt_id', 'id'])->on('inventory_counts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar conteos fisicos por lote.');
    }
};
