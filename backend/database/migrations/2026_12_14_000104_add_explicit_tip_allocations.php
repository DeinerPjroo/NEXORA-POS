<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', fn (Blueprint $table) => $table->boolean('tip_allocation_enabled')->default(false));
        foreach (['payments', 'sale_refunds'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->decimal('tip_allocation_amount', 19, 4)->nullable());
        }
    }

    public function down(): void
    {
        // Revertir codigo sin borrar asignaciones financieras ya registradas.
        throw new LogicException('Las asignaciones historicas de propina se conservan; esta migracion no se revierte destructivamente.');
    }
};
