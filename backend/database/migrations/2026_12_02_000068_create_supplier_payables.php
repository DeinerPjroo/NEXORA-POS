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
        Schema::table('purchase_orders', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'supplier_id', 'id'], 'purchase_supplier_identity'));
        Schema::create('supplier_payables', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'supplier_id', 'purchase_order_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('order_revision');
            $t->unsignedInteger('revision')->default(1);
            $t->string('document_number', 100);
            $t->string('document_key', 64);
            $t->date('document_date');
            $t->date('due_on');
            $t->string('timezone', 64);
            $t->string('currency', 3);
            $t->decimal('amount', 19, 4);
            $t->json('supplier_snapshot');
            $t->string('reason', 250);
            $t->boolean('confirmed_document');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'purchase_order_id'], 'payable_order_unique');
            $t->unique(['tenant_id', 'supplier_id', 'document_key'], 'payable_document_unique');
            $t->unique(['tenant_id', 'branch_id', 'id'], 'payable_branch_identity');
            $t->foreign(['tenant_id', 'branch_id', 'supplier_id', 'purchase_order_id'], 'payable_order_fk')->references(['tenant_id', 'branch_id', 'supplier_id', 'id'])->on('purchase_orders')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'payable_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['payables.view', 'payables.manage'] as $key) {
            [$name, $group] = PermissionCatalog::ALL[$key];
            DB::table('permissions')->updateOrInsert(['key' => $key], ['name' => $name, 'group' => $group]);
            $id = DB::table('permissions')->where('key', $key)->value('id');
            DB::table('roles')->where('is_owner', true)->orderBy('id')->chunkById(100, function ($roles) use ($id) {
                foreach ($roles as $role) {
                    DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
                }
            });
        }
    }

    public function down(): void
    {
        throw new LogicException('Conservar documentos y deuda de proveedores.');
    }
};
