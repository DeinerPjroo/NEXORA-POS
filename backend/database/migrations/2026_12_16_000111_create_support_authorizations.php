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
        Schema::create('support_authorizations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('ticket_id');
            $t->foreign(['tenant_id', 'ticket_id'])->references(['tenant_id', 'id'])->on('support_tickets')->restrictOnDelete();
            $t->unsignedBigInteger('granted_by');
            $t->foreign(['tenant_id', 'granted_by'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->foreignId('cloud_user_id')->constrained('cloud_users')->restrictOnDelete();
            $t->unsignedInteger('cloud_auth_version');
            $t->unsignedInteger('grantor_mfa_version');
            $t->string('scope', 40);
            $t->string('reason', 250);
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedBigInteger('revoked_by')->nullable();
            $t->foreign(['tenant_id', 'revoked_by'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['tenant_id', 'ticket_id', 'expires_at']);
        });
        if (DB::connection()->pretending()) {
            return;
        }
        [$name, $group] = PermissionCatalog::ALL['support.authorize'];
        DB::table('permissions')->updateOrInsert(['key' => 'support.authorize'], compact('name', 'group'));
        $permission = DB::table('permissions')->where('key', 'support.authorize')->value('id');
        foreach (DB::table('roles')->where('is_owner', true)->get() as $role) {
            DB::table('role_permission')->insertOrIgnore(['tenant_id' => $role->tenant_id, 'role_id' => $role->id, 'permission_id' => $permission]);
        }
    }

    public function down(): void
    {
        throw new LogicException('Conservar las autorizaciones y su trazabilidad.');
    }
};
