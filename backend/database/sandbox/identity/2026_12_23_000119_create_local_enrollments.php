<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (PHP_SAPI !== 'cli' || ! app()->environment('testing') || getenv('NEXORA_IDENTITY_LOCAL_SANDBOX') !== '6-B3') {
            throw new LogicException('Assisted enrollment sandbox3322 only');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::create('local_identity_enrollments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('installation_uuid');
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('device_link_id');
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->unsignedBigInteger('actor_device_id')->nullable();
            $t->uuid('actor_grant_uuid')->nullable();
            $t->unsignedInteger('actor_grant_revision')->nullable();
            $t->string('purpose', 24);
            $t->string('state', 16);
            $t->string('claim_hash', 64);
            $t->string('credential_stamp', 64);
            $t->string('issuer_stamp', 64)->nullable();
            $t->uuid('approval_uuid')->nullable()->unique();
            $t->string('completion_hash', 64)->nullable();
            $t->json('result')->nullable();
            $t->timestamp('created_at');
            $t->timestamp('expires_at');
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->index(['installation_uuid', 'tenant_id', 'branch_id'], 'local_enrollment_scope');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            foreach (['user_id', 'actor_id'] as $column) {
                $t->foreign(['tenant_id', $column])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            }
            $t->foreign(['tenant_id', 'device_link_id'])->references(['tenant_id', 'id'])->on('local_network_links')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_device_id'])->references(['tenant_id', 'id'])->on('local_network_links')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve enrollment history');
    }
};
