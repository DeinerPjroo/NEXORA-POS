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
        Schema::create('loyalty_policies', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision');
            $t->unsignedInteger('schema_version')->default(1);
            $t->boolean('is_enabled');
            $t->decimal('step_amount', 19, 4);
            $t->unsignedInteger('points_per_step');
            $t->string('rounding', 30);
            $t->string('basis', 40);
            $t->string('currency', 3);
            $t->string('timezone', 64);
            $t->dateTime('effective_at');
            $t->timestamp('created_at');
            $t->string('reason', 250);
            $t->unique(['tenant_id', 'branch_id', 'revision'], 'loyalty_policy_revision_unique');
            $t->unique(['tenant_id', 'branch_id', 'id'], 'loyalty_policy_branch_identity');
            $t->index(['tenant_id', 'branch_id', 'effective_at'], 'loyalty_policy_effective');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['loyalty.view', 'loyalty.manage'] as $key) {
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
        throw new LogicException('Conservar reglas historicas de fidelizacion.');
    }
};
