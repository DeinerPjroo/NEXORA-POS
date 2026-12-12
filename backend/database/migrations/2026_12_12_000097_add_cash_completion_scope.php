<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $t) {
            $t->unsignedBigInteger('completion_order_id')->nullable();
            $t->json('completion_context')->nullable();
            $t->foreign(['tenant_id', 'completion_order_id'], 'cash_completion_order_fk')->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cash_sessions', function (Blueprint $t) {
            $t->dropForeign('cash_completion_order_fk');
            $t->dropColumn(['completion_order_id', 'completion_context']);
        });
    }
};
