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
        Schema::create('employee_shifts', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'employee_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('employee_revision');
            $t->unsignedInteger('revision')->default(1);
            $t->string('employee_name', 100);
            $t->string('timezone', 64);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'branch_id', 'id'], 'employee_shift_branch_identity');
            $t->index(['tenant_id', 'employee_id', 'starts_at'], 'employee_shift_window');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            foreach (['employee_id', 'actor_id'] as $key) {
                $t->foreign(['tenant_id', $key])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            }
        });
        Schema::create('employee_shift_cancellations', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'employee_shift_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision');
            $t->string('reason', 250);
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'employee_shift_id'], 'employee_shift_cancel_unique');
            $t->foreign(['tenant_id', 'branch_id', 'employee_shift_id'], 'employee_shift_cancel_fk')->references(['tenant_id', 'branch_id', 'id'])->on('employee_shifts')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['shifts.view', 'shifts.manage'] as $key) {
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
        throw new LogicException('Conservar turnos y cancelaciones historicas.');
    }
};
