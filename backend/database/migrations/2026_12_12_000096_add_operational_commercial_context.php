<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['orders', 'dining_sessions', 'dining_reservations'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->json('commercial_context')->nullable());
        }
    }

    public function down(): void
    {
        foreach (['orders', 'dining_sessions', 'dining_reservations'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('commercial_context'));
        }
    }
};
