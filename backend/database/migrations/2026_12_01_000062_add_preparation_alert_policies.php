<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_consumption_policies', function (Blueprint $t) {
            $t->string('dispatch_stock_check', 10)->default('off');
            $t->unsignedInteger('low_capacity_threshold')->nullable();
        });
        Schema::table('kitchen_dispatches', fn (Blueprint $t) => $t->json('stock_check')->nullable());
    }

    public function down(): void
    {
        throw new LogicException('Conservar las politicas e historia de envios.');
    }
};
