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
        Schema::table('supplier_payables', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'supplier_id', 'id'], 'payable_supplier_identity'));
        Schema::create('supplier_credits', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'supplier_id', 'supplier_payable_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision');
            $t->string('document_number', 100);
            $t->string('document_key', 64);
            $t->date('document_date');
            $t->string('timezone', 64);
            $t->string('currency', 3);
            $t->decimal('amount', 19, 4);
            $t->decimal('balance_after', 19, 4);
            $t->string('reason', 250);
            $t->boolean('confirmed_credit');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'supplier_payable_id', 'revision'], 'supplier_credit_revision_unique');
            $t->unique(['tenant_id', 'supplier_id', 'document_key'], 'supplier_credit_document_unique');
            $t->foreign(['tenant_id', 'branch_id', 'supplier_id', 'supplier_payable_id'], 'supplier_credit_payable_fk')->references(['tenant_id', 'branch_id', 'supplier_id', 'id'])->on('supplier_payables')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'supplier_credit_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        [$name, $group] = PermissionCatalog::ALL['payables.adjust'];
        DB::table('permissions')->updateOrInsert(['key' => 'payables.adjust'], ['name' => $name, 'group' => $group]);
        $id = DB::table('permissions')->where('key', 'payables.adjust')->value('id');
        DB::table('roles')->where('is_owner', true)->orderBy('id')->chunkById(100, function ($roles) use ($id) {
            foreach ($roles as $role) {
                DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar ajustes documentados de proveedores.');
    }
};
