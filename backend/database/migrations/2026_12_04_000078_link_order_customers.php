<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->json('customer_snapshot')->nullable();
            $t->index(['tenant_id', 'branch_id', 'customer_id', 'id'], 'order_customer_lookup');
            $t->foreign(['tenant_id', 'branch_id', 'customer_id'], 'order_customer_identity_fk')->references(['tenant_id', 'branch_id', 'id'])->on('customers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar vínculos históricos de clientes.');
    }
};
