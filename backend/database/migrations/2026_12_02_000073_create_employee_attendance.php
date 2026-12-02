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
        Schema::table('employee_shifts', fn (Blueprint $t) => $t->unique(['tenant_id', 'branch_id', 'employee_id', 'id'], 'employee_shift_employee_identity'));
        Schema::create('employee_attendances', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'employee_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('employee_shift_id')->nullable();
            $t->unsignedInteger('employee_revision');
            $t->unsignedInteger('revision')->default(1);
            $t->string('employee_name', 100);
            $t->string('timezone', 64);
            $t->dateTime('started_at');
            $t->string('reason', 250);
            $t->boolean('confirmed_present');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'branch_id', 'employee_id', 'id'], 'attendance_employee_identity');
            $t->unique(['tenant_id', 'employee_shift_id'], 'attendance_shift_unique');
            $t->index(['tenant_id', 'branch_id', 'started_at'], 'attendance_period');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            foreach (['employee_id', 'actor_id'] as $key) {
                $t->foreign(['tenant_id', $key])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            }
            $t->foreign(['tenant_id', 'branch_id', 'employee_id', 'employee_shift_id'], 'attendance_shift_fk')->references(['tenant_id', 'branch_id', 'employee_id', 'id'])->on('employee_shifts')->restrictOnDelete();
        });
        Schema::create('employee_attendance_exits', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'employee_id', 'employee_attendance_id', 'actor_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedInteger('revision');
            $t->dateTime('ended_at');
            $t->unsignedBigInteger('elapsed_seconds');
            $t->string('reason', 250);
            $t->boolean('confirmed_departure');
            $t->timestamp('created_at');
            $t->unique(['tenant_id', 'employee_attendance_id'], 'attendance_exit_unique');
            $t->foreign(['tenant_id', 'branch_id', 'employee_id', 'employee_attendance_id'], 'attendance_exit_entry_fk')->references(['tenant_id', 'branch_id', 'employee_id', 'id'])->on('employee_attendances')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        // Proyeccion de sesiones abiertas; la historia permanece en entradas/salidas.
        Schema::create('employee_attendance_opens', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'branch_id', 'employee_id', 'employee_attendance_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unique(['tenant_id', 'employee_id'], 'attendance_open_employee_unique');
            $t->unique(['tenant_id', 'employee_attendance_id'], 'attendance_open_entry_unique');
            $t->foreign(['tenant_id', 'branch_id', 'employee_id', 'employee_attendance_id'], 'attendance_open_entry_fk')->references(['tenant_id', 'branch_id', 'employee_id', 'id'])->on('employee_attendances')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['attendance.view', 'attendance.manage'] as $key) {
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
        throw new LogicException('Conservar marcas e historial de asistencia.');
    }
};
