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
        Schema::create('membership_programs', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision')->default(1);
            $t->string('code', 30);
            $t->string('name', 80);
            $t->string('description', 300)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['tenant_id', 'branch_id', 'code'], 'membership_program_code');
            $t->unique(['tenant_id', 'branch_id', 'id'], 'membership_program_identity');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('customer_memberships', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'customer_id', 'membership_program_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('previous_id')->nullable();
            $t->unsignedInteger('customer_revision');
            $t->string('action', 10);
            $t->json('program_snapshot');
            $t->date('valid_until')->nullable();
            $t->string('timezone', 64);
            $t->string('reason', 250);
            $t->dateTime('created_at');
            $t->unique(['tenant_id', 'customer_id', 'customer_revision'], 'membership_customer_revision');
            $t->unique(['tenant_id', 'branch_id', 'customer_id', 'id'], 'membership_record_identity');
            $t->foreign(['tenant_id', 'branch_id', 'customer_id'], 'membership_customer_fk')->references(['tenant_id', 'branch_id', 'id'])->on('customers')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'membership_program_id'], 'membership_program_fk')->references(['tenant_id', 'branch_id', 'id'])->on('membership_programs')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id', 'customer_id', 'previous_id'], 'membership_previous_fk')->references(['tenant_id', 'branch_id', 'customer_id', 'id'])->on('customer_memberships')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['memberships.view', 'memberships.manage'] as $key) {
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
        throw new LogicException('Conservar membresias y su historia.');
    }
};
