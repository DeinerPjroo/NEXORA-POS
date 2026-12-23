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
            throw new LogicException('Local identity is experimental3322 only');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::create('local_identity_clocks', function (Blueprint $t) {
            $t->uuid('installation_uuid')->primary();
            $t->uuid('boot_uuid');
            $t->bigInteger('last_wall');
            $t->bigInteger('anchor_wall');
            $t->unsignedBigInteger('anchor_tick');
            $t->boolean('quarantined')->default(false);
        });
        Schema::create('local_identity_grants', function (Blueprint $t) {
            $t->id();
            $t->uuid('public_id')->unique();
            $t->uuid('installation_uuid');
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('device_link_id');
            $t->unsignedBigInteger('issuer_id');
            $t->json('permissions');
            $t->string('credential_stamp', 64);
            $t->string('issuer_stamp', 64);
            $t->string('signature', 64);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamp('issued_at');
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->unique(['installation_uuid', 'user_id', 'device_link_id'], 'local_identity_grant_scope_unique');
            $t->foreign('installation_uuid')->references('installation_uuid')->on('local_identity_clocks')->restrictOnDelete();
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            foreach (['user_id', 'issuer_id'] as $c) {
                $t->foreign(['tenant_id', $c])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            }
            $t->foreign(['tenant_id', 'device_link_id'])->references(['tenant_id', 'id'])->on('local_network_links')->restrictOnDelete();
        });
        Schema::create('local_identity_sessions', function (Blueprint $t) {
            $t->string('session_hash', 64)->primary();
            $t->unsignedBigInteger('grant_id');
            $t->unsignedInteger('grant_revision');
            $t->timestamp('expires_at');
            $t->foreign('grant_id')->references('id')->on('local_identity_grants')->restrictOnDelete();
        });
        Schema::create('local_identity_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('installation_uuid');
            $t->unsignedBigInteger('tenant_id');
            $t->uuid('grant_uuid')->nullable();
            $t->string('kind', 32);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->index(['grant_uuid', 'kind']);
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->timestamp('created_at');
            $t->foreign('tenant_id')->references('id')->on('tenants')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve experimental identity evidence');
    }
};
