<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_loyalty_snapshots', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'sale_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('loyalty_policy_id')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable();
            $t->string('customer_name', 100)->nullable();
            $t->unsignedInteger('policy_revision')->nullable();
            $t->unsignedInteger('schema_version')->default(1);
            $t->string('status', 30);
            $t->string('basis', 40)->nullable();
            $t->string('rounding', 30)->nullable();
            $t->string('refund_rule', 30)->default('reverse_all');
            $t->decimal('step_amount', 19, 4)->nullable();
            $t->unsignedInteger('points_per_step')->nullable();
            $t->decimal('base_amount', 19, 4)->nullable();
            $t->decimal('potential_points', 38, 0)->nullable();
            $t->string('currency', 3);
            $t->dateTime('captured_at');
            $t->unique(['tenant_id', 'sale_id'], 'loyalty_snapshot_sale_unique');
            $t->unique(['tenant_id', 'branch_id', 'customer_id', 'sale_id', 'id'], 'loyalty_snapshot_identity');
            $t->foreign(['tenant_id', 'branch_id', 'sale_id'], 'loyalty_snapshot_sale_fk')->references(['tenant_id', 'branch_id', 'id'])->on('sales')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'loyalty_policy_id'], 'loyalty_snapshot_policy_fk')->references(['tenant_id', 'branch_id', 'id'])->on('loyalty_policies')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'customer_id'], 'loyalty_snapshot_customer_fk')->references(['tenant_id', 'branch_id', 'id'])->on('customers')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'loyalty_snapshot_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('loyalty_entries', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'sale_id', 'customer_id', 'sale_loyalty_snapshot_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('original_entry_id')->nullable();
            $t->string('kind', 20);
            $t->decimal('points', 38, 0);
            $t->dateTime('created_at');
            $t->unique(['tenant_id', 'sale_loyalty_snapshot_id', 'kind'], 'loyalty_entry_kind_unique');
            $t->unique(['tenant_id', 'sale_loyalty_snapshot_id', 'id'], 'loyalty_entry_identity');
            $t->index(['tenant_id', 'branch_id', 'customer_id', 'id'], 'loyalty_entry_customer');
            $t->foreign(['tenant_id', 'branch_id', 'customer_id', 'sale_id', 'sale_loyalty_snapshot_id'], 'loyalty_entry_snapshot_fk')->references(['tenant_id', 'branch_id', 'customer_id', 'sale_id', 'id'])->on('sale_loyalty_snapshots')->restrictOnDelete();
            $t->foreign(['tenant_id', 'sale_loyalty_snapshot_id', 'original_entry_id'], 'loyalty_entry_original_fk')->references(['tenant_id', 'sale_loyalty_snapshot_id', 'id'])->on('loyalty_entries')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'loyalty_entry_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar historia de puntos y ventas.');
    }
};
