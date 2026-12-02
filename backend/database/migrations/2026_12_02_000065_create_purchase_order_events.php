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
        Schema::create('purchase_order_events', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'purchase_order_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision');
            $t->string('kind', 30);
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'purchase_order_id', 'revision'], 'purchase_event_revision_unique');
            $t->foreign(['tenant_id', 'branch_id', 'purchase_order_id'], 'purchase_event_order_fk')->references(['tenant_id', 'branch_id', 'id'])->on('purchase_orders')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'], 'purchase_event_actor_fk')->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        $key = 'purchases.cancel';
        [$name, $group] = PermissionCatalog::ALL[$key];
        DB::table('permissions')->updateOrInsert(['key' => $key], ['name' => $name, 'group' => $group]);
        $id = DB::table('permissions')->where('key', $key)->value('id');
        DB::table('roles')->where('is_owner', true)->orderBy('id')->chunkById(100, function ($roles) use ($id) {
            foreach ($roles as $role) {
                DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
            }
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar historia de estado de ordenes de compra.');
    }
};
