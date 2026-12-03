<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_commission_snapshots', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'sale_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('commission_policy_id')->nullable();
            $t->unsignedBigInteger('employee_id')->nullable();
            $t->string('employee_name', 255)->nullable();
            $t->unsignedInteger('policy_revision')->nullable();
            $t->unsignedInteger('schema_version')->default(1);
            $t->string('status', 30);
            $t->string('basis', 40)->nullable();
            $t->string('attribution', 30)->nullable();
            $t->decimal('percentage', 7, 4)->nullable();
            $t->decimal('base_amount', 19, 4)->nullable();
            $t->decimal('commission_amount', 19, 4)->nullable();
            $t->string('currency', 3);
            $t->dateTime('captured_at');
            $t->unique(['tenant_id', 'sale_id'], 'sale_commission_snapshot_unique');
            $t->foreign(['tenant_id', 'branch_id', 'sale_id'], 'sale_commission_sale_fk')->references(['tenant_id', 'branch_id', 'id'])->on('sales')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'commission_policy_id'], 'sale_commission_policy_fk')->references(['tenant_id', 'branch_id', 'id'])->on('commission_policies')->restrictOnDelete();
            foreach (['employee_id', 'actor_id'] as $key) {
                $t->foreign(['tenant_id', $key])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar snapshots historicos de comisiones.');
    }
};
