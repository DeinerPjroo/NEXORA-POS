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
            throw new LogicException('Commercial prototype migration: testing3322 only.');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::create('offline_commercial_bindings', function (Blueprint $t) {
            $t->uuid('installation_uuid')->primary();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->uuid('tenant_uuid');
            $t->uuid('branch_uuid');
            $t->uuid('license_uuid')->unique();
            $t->unique(['tenant_id', 'installation_uuid'], 'offline_binding_tenant_install');
            $t->unsignedInteger('revision')->default(0);
            $t->unsignedInteger('commercial_revision')->default(0);
            $t->string('digest', 64)->nullable();
            $t->string('key_id', 64)->nullable();
            $t->mediumText('signed_manifest')->nullable();
            $t->timestamp('created_at');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
        });
        Schema::create('offline_commercial_receipts', function (Blueprint $t) {
            $t->uuid('operation_uuid')->primary();
            $t->uuid('installation_uuid');
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('actor_id');
            $t->unsignedInteger('revision');
            $t->string('request_hash', 64);
            $t->json('result');
            $t->timestamp('created_at');
            $t->unique(['installation_uuid', 'revision'], 'offline_receipt_revision');
            $t->foreign(['tenant_id', 'installation_uuid'])->references(['tenant_id', 'installation_uuid'])->on('offline_commercial_bindings')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve signed commercial receipts and rollback evidence.');
    }
};
