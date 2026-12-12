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
        Schema::create('payment_captures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->uuid('public_id')->unique();
            foreach (['branch_id' => 'branches', 'order_id' => 'orders', 'cash_session_id' => 'cash_sessions', 'payment_method_id' => 'payment_methods', 'created_by' => 'users'] as $key => $table) {
                $t->unsignedBigInteger($key);
                $t->foreign(['tenant_id', $key])->references(['tenant_id', 'id'])->on($table)->restrictOnDelete();
            }
            $t->unsignedBigInteger('instrument_id')->nullable();
            $t->foreign(['tenant_id', 'instrument_id'])->references(['tenant_id', 'id'])->on('payment_instruments')->restrictOnDelete();
            $t->unsignedInteger('instrument_revision')->nullable();
            $t->unsignedInteger('order_revision');
            $t->unsignedInteger('method_revision');
            $t->unsignedInteger('actor_mfa_version');
            $t->string('session_fingerprint', 64)->nullable();
            $t->decimal('amount', 19, 4);
            $t->char('currency', 3);
            $t->string('status', 20);
            $t->unsignedInteger('revision');
            $t->json('commercial_context');
            $t->unsignedBigInteger('evidence_id')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->index(['tenant_id', 'branch_id', 'status']);
        });
        Schema::create('payment_evidence', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $t->unique(['tenant_id', 'id']);
            $t->unsignedBigInteger('branch_id');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            foreach (['capture_id' => 'payment_captures', 'instrument_id' => 'payment_instruments', 'authorized_by' => 'users', 'uploaded_by' => 'users'] as $key => $table) {
                $t->unsignedBigInteger($key)->nullable();
                $t->foreign(['tenant_id', $key])->references(['tenant_id', 'id'])->on($table)->restrictOnDelete();
            }
            $t->string('purpose', 20);
            $t->string('source', 20);
            $t->string('stored_path')->unique();
            $t->string('mime', 32);
            $t->unsignedBigInteger('byte_size');
            $t->unsignedInteger('width');
            $t->unsignedInteger('height');
            $t->char('sha256', 64);
            $t->timestamp('created_at');
        });
        Schema::table('payment_captures', fn (Blueprint $t) => $t->foreign(['tenant_id', 'evidence_id'])->references(['tenant_id', 'id'])->on('payment_evidence')->restrictOnDelete());
        Schema::table('payment_instruments', function (Blueprint $t) {
            $t->unsignedBigInteger('bank_qr_evidence_id')->nullable();
            $t->foreign(['tenant_id', 'bank_qr_evidence_id'])->references(['tenant_id', 'id'])->on('payment_evidence')->restrictOnDelete();
        });
        Schema::create('payment_evidence_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            foreach (['evidence_id' => 'payment_evidence', 'payment_id' => 'payments', 'actor_id' => 'users'] as $key => $table) {
                $t->unsignedBigInteger($key);
                $t->foreign(['tenant_id', $key])->references(['tenant_id', 'id'])->on($table)->restrictOnDelete();
            }$t->unique('evidence_id');
            $t->timestamp('created_at');
        });
        if (DB::connection()->pretending()) {
            return;
        }
        foreach (['payments.evidence.upload', 'payments.evidence.view'] as $key) {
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
        throw new LogicException('Conservar evidencia privada y vinculos historicos.');
    }
};
