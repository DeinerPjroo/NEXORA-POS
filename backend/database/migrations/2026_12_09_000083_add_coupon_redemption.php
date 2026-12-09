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
        Schema::table('sales', function (Blueprint $t) {
            $t->json('coupon_redemption')->nullable();
        });
        Schema::create('coupon_uses', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'coupon_id', 'sale_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->json('snapshot');
            $t->dateTime('created_at');
            $t->unique(['tenant_id', 'sale_id'], 'coupon_use_sale');
            $t->index(['tenant_id', 'branch_id', 'coupon_id'], 'coupon_use_count');
            $t->foreign(['tenant_id', 'branch_id', 'coupon_id'], 'coupon_use_coupon_fk')->references(['tenant_id', 'branch_id', 'id'])->on('coupons')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'sale_id'], 'coupon_use_sale_fk')->references(['tenant_id', 'branch_id', 'id'])->on('sales')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['coupons.redeem'] as $key) {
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
        throw new LogicException('Conservar los usos historicos de cupones.');
    }
};
