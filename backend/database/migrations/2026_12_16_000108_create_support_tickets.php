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
        Schema::create('support_tickets', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unsignedBigInteger('branch_id');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->unsignedBigInteger('requested_by');
            $t->foreign(['tenant_id', 'requested_by'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->string('subject', 160);
            $t->string('category', 30);
            $t->string('priority', 20);
            $t->string('status', 20)->default('open');
            $t->unsignedInteger('revision')->default(1);
            $t->foreignId('assigned_to')->nullable()->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('first_response_at')->nullable();
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'branch_id', 'status']);
        });
        Schema::create('support_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('ticket_id');
            $t->foreign(['tenant_id', 'ticket_id'])->references(['tenant_id', 'id'])->on('support_tickets')->restrictOnDelete();
            $t->unsignedInteger('revision');
            $t->unique(['ticket_id', 'revision']);
            $t->string('kind', 20);
            $t->text('body');
            $t->string('status', 20);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->foreign(['tenant_id', 'user_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->foreignId('cloud_user_id')->nullable()->constrained('cloud_users')->restrictOnDelete();
            $t->timestamp('created_at');
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['support.view', 'support.manage'] as $key) {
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
        throw new LogicException('Conservar los tickets y su historial.');
    }
};
