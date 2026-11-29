<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_policies', function (Blueprint $t) {
            $t->unsignedInteger('deadline_revision')->default(0);
            $t->unsignedInteger('deadline_minutes')->nullable();
        });
        Schema::table('order_deliveries', function (Blueprint $t) {
            $t->dateTime('deadline_at')->nullable();
            $t->json('deadline_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar los plazos historicos; usar migracion compensatoria.');
    }
};
