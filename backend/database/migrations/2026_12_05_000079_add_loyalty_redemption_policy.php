<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_policies', function (Blueprint $t) {
            $t->boolean('redemption_enabled')->default(false);
            $t->decimal('redemption_points', 38, 0)->nullable();
            $t->decimal('redemption_amount', 19, 4)->nullable();
            $t->string('redemption_mode', 30)->default('fixed_discount');
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar las condiciones históricas de canje.');
    }
};
