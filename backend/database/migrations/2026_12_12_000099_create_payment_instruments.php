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
        Schema::create('payment_instruments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->string('kind', 24);
            $t->string('code', 24);
            $t->unique(['tenant_id', 'code']);
            $t->string('name', 80);
            $t->char('currency', 3);
            $t->boolean('is_active');
            $t->unsignedInteger('revision');
            $t->json('branch_ids')->nullable();
            $t->text('details');
            $t->unsignedBigInteger('settlement_receiver_id')->nullable();
            $t->foreign(['tenant_id', 'settlement_receiver_id'])->references(['tenant_id', 'id'])->on('payment_instruments')->restrictOnDelete();
            $t->unsignedBigInteger('created_by');
            $t->foreign(['tenant_id', 'created_by'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::table('payments', function (Blueprint $t) {
            $t->unsignedBigInteger('instrument_id')->nullable();
            $t->json('instrument_snapshot')->nullable();
            $t->foreign(['tenant_id', 'instrument_id'])->references(['tenant_id', 'id'])->on('payment_instruments')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['payments.instruments.view', 'payments.instruments.manage'] as $key) {
            [$name,$group] = PermissionCatalog::ALL[$key];
            DB::table('permissions')->updateOrInsert(['key' => $key], ['name' => $name, 'group' => $group]);
            $id = DB::table('permissions')->where('key', $key)->value('id');
            foreach (DB::table('roles')->where('is_owner', true)->get() as $role) {
                DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('Conservar instrumentos y referencias historicas de pagos.');
    }
};
