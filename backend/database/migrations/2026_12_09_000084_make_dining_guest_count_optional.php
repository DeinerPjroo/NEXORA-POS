<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dining_sessions', fn (Blueprint $t) => $t->unsignedSmallInteger('guest_count')->nullable()->change());
    }

    public function down(): void
    {
        if (DB::table('dining_sessions')->whereNull('guest_count')->exists()) {
            throw new LogicException('No se puede eliminar la opcionalidad sin resolver las cantidades desconocidas.');
        }
        Schema::table('dining_sessions', fn (Blueprint $t) => $t->unsignedSmallInteger('guest_count')->nullable(false)->change());
    }
};
