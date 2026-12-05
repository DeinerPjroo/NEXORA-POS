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
        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision')->default(1);
            $t->string('code', 30);
            $t->string('name', 80);
            $t->string('description', 300)->nullable();
            $t->char('currency', 3);
            $t->string('timezone', 64);
            $t->decimal('discount_amount', 19, 4);
            $t->decimal('minimum_subtotal', 19, 4);
            $t->unsignedInteger('maximum_uses');
            $t->date('starts_on');
            $t->date('ends_on');
            $t->json('channels');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['tenant_id', 'branch_id', 'code'], 'coupon_code');
            $t->unique(['tenant_id', 'branch_id', 'id'], 'coupon_identity');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['coupons.view', 'coupons.manage'] as $key) {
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
        throw new LogicException('Conservar cupones y su historia.');
    }
};
