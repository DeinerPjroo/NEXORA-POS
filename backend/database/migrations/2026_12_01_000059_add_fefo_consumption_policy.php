<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_consumption_policies', fn (Blueprint $t) => $t->boolean('allow_fefo')->default(false));
    }

    public function down(): void
    {
        throw new LogicException('Conservar la politica historica de consumo.');
    }
};
