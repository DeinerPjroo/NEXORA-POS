<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_consumption_policies', fn (Blueprint $t) => $t->boolean('consume_without_kitchen')->default(false));
        Schema::table('inventory_consumptions', function (Blueprint $t) {
            $t->unsignedBigInteger('kitchen_ticket_id')->nullable()->change();
            $t->unsignedBigInteger('kitchen_ticket_line_id')->nullable()->change();
            $t->string('event', 30)->default('kitchen_start');
            $t->foreign(['tenant_id', 'order_id', 'order_item_id'], 'consumption_item_fk')->references(['tenant_id', 'order_id', 'id'])->on('order_items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar historia de consumos sin cocina.');
    }
};
