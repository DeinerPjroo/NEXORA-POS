<?php

use App\Domains\Identity\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'supplier_payable_id', 'actor_id', 'payment_method_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('cash_session_id')->nullable();
            $t->unsignedBigInteger('cash_movement_id')->nullable();
            $t->unsignedInteger('revision');
            $t->string('currency', 3);
            $t->decimal('amount', 19, 4);
            $t->decimal('balance_after', 19, 4);
            $t->string('method_name', 60);
            $t->string('method_kind', 20);
            $t->unsignedInteger('method_revision');
            $t->string('reference', 120)->nullable();
            $t->string('reason', 250);
            $t->boolean('confirmed_payment');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'supplier_payable_id', 'revision'], 'supplier_payment_revision_unique');
            $t->unique(['tenant_id', 'cash_movement_id'], 'supplier_payment_movement_unique');
            $t->unique(['tenant_id', 'branch_id', 'supplier_payable_id', 'id'], 'supplier_payment_identity');
            $t->foreign(['tenant_id', 'branch_id', 'supplier_payable_id'], 'supplier_payment_payable_fk')->references(['tenant_id', 'branch_id', 'id'])->on('supplier_payables')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'supplier_payment_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->foreign(['tenant_id', 'payment_method_id'], 'supplier_payment_method_fk')->references(['tenant_id', 'id'])->on('payment_methods')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'cash_session_id'], 'supplier_payment_session_fk')->references(['tenant_id', 'branch_id', 'id'])->on('cash_sessions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'cash_session_id', 'cash_movement_id'], 'supplier_payment_movement_fk')->references(['tenant_id', 'cash_session_id', 'id'])->on('cash_movements')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        [$name, $group] = PermissionCatalog::ALL['payables.pay'];
        DB::table('permissions')->updateOrInsert(['key' => 'payables.pay'], ['name' => $name, 'group' => $group]);
        $id = DB::table('permissions')->where('key', 'payables.pay')->value('id');
        DB::table('roles')->where('is_owner', true)->orderBy('id')->chunkById(100, function ($roles) use ($id) {
            foreach ($roles as $role) {
                DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar historia de pagos a proveedores.');
    }
};
