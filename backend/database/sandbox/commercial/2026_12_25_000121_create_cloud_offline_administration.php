<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (PHP_SAPI !== 'cli' || ! app()->environment('testing') || getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') !== '6-B4') {
            throw new LogicException('Cloud offline prototype: testing3322 only.');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::create('cloud_offline_vault', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->unsignedInteger('revision')->default(0);
            $t->string('root_kid', 64)->nullable();
            $t->string('root_public', 64)->nullable();
            $t->text('root_encrypted_secret')->nullable();
            $t->string('active_kid', 64)->nullable();
            $t->mediumText('published_bundle')->nullable();
        });
        DB::table('cloud_offline_vault')->insert(['id' => 1, 'revision' => 0]);
        Schema::create('cloud_offline_keys', function (Blueprint $t) {
            $t->string('kid', 64)->primary();
            $t->string('public_key', 64);
            $t->text('encrypted_secret');
            $t->string('state', 16);
            $t->unsignedBigInteger('created_by');
            $t->timestamp('created_at');
            $t->foreign('created_by')->references('id')->on('cloud_users')->restrictOnDelete();
        });
        Schema::create('cloud_offline_policies', function (Blueprint $t) {
            $t->unsignedBigInteger('tenant_id')->primary();
            $t->unsignedInteger('revision');
            $t->unsignedInteger('window_seconds');
            $t->unsignedInteger('device_limit');
            $t->timestamp('updated_at');
            $t->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });
        Schema::create('cloud_offline_installations', function (Blueprint $t) {
            $t->uuid('installation_uuid')->primary();
            $t->uuid('license_uuid')->unique();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->uuid('tenant_uuid');
            $t->uuid('branch_uuid');
            $t->string('receipt_public', 64);
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedInteger('manifest_revision')->default(0);
            $t->string('state', 32)->default('registered');
            $t->json('budgets');
            $t->json('held_budgets');
            $t->boolean('security_hold')->default(false);
            $t->timestamp('created_at');
            $t->timestamp('revocation_received_at')->nullable();
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->unique(['tenant_id', 'installation_uuid'], 'cloud_offline_tenant_install');
        });
        Schema::create('cloud_offline_issuances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->uuid('installation_uuid');
            $t->unsignedInteger('revision');
            $t->string('kid', 64);
            $t->string('digest', 64);
            $t->mediumText('compact');
            $t->string('status', 16);
            $t->unsignedBigInteger('offline_deadline');
            $t->timestamp('created_at');
            $t->unique(['installation_uuid', 'revision'], 'cloud_offline_issue_revision');
            $t->foreign(['tenant_id', 'installation_uuid'])->references(['tenant_id', 'installation_uuid'])->on('cloud_offline_installations')->restrictOnDelete();
        });
        Schema::create('cloud_offline_operations', function (Blueprint $t) {
            $t->uuid('operation_uuid')->primary();
            $t->unsignedBigInteger('cloud_user_id');
            $t->unsignedBigInteger('tenant_id')->nullable();
            $t->string('action', 32);
            $t->string('request_hash', 64);
            $t->json('result');
            $t->timestamp('created_at');
            $t->foreign('cloud_user_id')->references('id')->on('cloud_users')->restrictOnDelete();
            $t->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve Cloud custody, allocations and issuance evidence.');
    }
};
