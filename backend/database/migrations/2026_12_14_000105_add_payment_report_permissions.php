<?php

use App\Domains\Identity\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['payments.reports.view', 'payments.reports.export'] as $key) {
            [$name, $group] = PermissionCatalog::ALL[$key];
            DB::table('permissions')->updateOrInsert(['key' => $key], ['name' => $name, 'group' => $group]);
            $id = DB::table('permissions')->where('key', $key)->value('id');
            foreach (DB::table('roles')->where('is_owner', true)->get() as $role) {
                DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $id]);
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('Conservar permisos y asignaciones explicitamente autorizadas.');
    }
};
