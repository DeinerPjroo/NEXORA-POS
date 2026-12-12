<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', fn (Blueprint $t) => $t->json('configuration')->nullable());
        Schema::table('payments', fn (Blueprint $t) => $t->json('method_configuration')->nullable());
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $t) => $t->dropColumn('method_configuration'));
        Schema::table('payment_methods', fn (Blueprint $t) => $t->dropColumn('configuration'));
    }
};
