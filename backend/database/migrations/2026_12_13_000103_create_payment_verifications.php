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
        Schema::create('payment_verification_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unique(['tenant_id', 'id']);
            $table->uuid('public_id')->unique();
            foreach (['branch_id' => 'branches', 'order_id' => 'orders', 'cash_session_id' => 'cash_sessions', 'created_by' => 'users'] as $column => $target) {
                $table->unsignedBigInteger($column);
                $table->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
            }
            foreach (['sale_id' => 'sales', 'resolved_sale_id' => 'sales', 'resolved_by' => 'users'] as $column => $target) {
                $table->unsignedBigInteger($column)->nullable();
                $table->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
            }
            $table->string('source_mode', 16);
            $table->string('status', 16);
            $table->unsignedInteger('revision');
            $table->unsignedInteger('order_revision');
            $table->unsignedInteger('actor_mfa_version');
            $table->decimal('amount', 19, 4);
            $table->char('currency', 3);
            $table->text('command'); // Encrypted, server-validated payment command; never returned by the API.
            $table->json('summary');
            $table->json('commercial_context');
            $table->uuid('financial_key')->unique();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'order_id', 'status']);
            $table->index(['tenant_id', 'cash_session_id', 'status'], 'payverify_cash_status_idx');
        });
        Schema::create('payment_verification_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            foreach (['request_id' => 'payment_verification_requests', 'actor_id' => 'users'] as $column => $target) {
                $table->unsignedBigInteger($column);
                $table->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on($target)->restrictOnDelete();
            }
            $table->string('action', 24);
            $table->unsignedInteger('revision');
            $table->string('reason', 300)->nullable();
            $table->json('details');
            $table->timestamp('created_at');
            $table->unique(['request_id', 'revision']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('verification_request_id')->nullable();
            $table->foreign(['tenant_id', 'verification_request_id'])->references(['tenant_id', 'id'])->on('payment_verification_requests')->restrictOnDelete();
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['payments.verification.view', 'payments.verification.request', 'payments.verification.approve', 'payments.verification.reject', 'payments.verification.cancel'] as $key) {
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
        throw new LogicException('Conservar solicitudes, decisiones y pagos historicos.');
    }
};
