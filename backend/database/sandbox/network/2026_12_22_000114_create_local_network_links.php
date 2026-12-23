<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (PHP_SAPI !== 'cli' || ! app()->environment('testing') || getenv('NEXORA_LAN_SANDBOX') !== '6-B2') {
            throw new LogicException('Network migration is sandbox-only');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::create('local_network_links', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->uuid('installation_uuid');
            $t->uuid('public_id')->unique();
            $t->uuid('device_uuid')->nullable();
            $t->uuid('request_key')->nullable();
            $t->char('request_hash', 64)->nullable();
            $t->char('invite_hash', 64);
            $t->char('claim_hash', 64)->nullable();
            $t->char('device_hash', 64)->nullable();
            $t->string('name', 80)->nullable();
            $t->string('state', 20)->default('issued');
            $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->unsignedInteger('issuer_mfa_version');
            $t->char('issuer_password_stamp', 64);
            $t->timestamp('created_at');
            $t->timestamp('invite_expires_at');
            $t->timestamp('claim_expires_at')->nullable();
            $t->timestamp('device_expires_at')->nullable();
            $t->timestamp('last_seen_at')->nullable();
            $t->unique(['tenant_id', 'id']);
            $t->unique(['installation_uuid', 'device_uuid']);
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            $t->foreign(['tenant_id', 'created_by'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            $t->foreign(['tenant_id', 'approved_by'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
        Schema::create('local_network_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('link_id');
            $t->string('kind', 32);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->timestamp('created_at');
            $t->foreign(['tenant_id', 'link_id'])->references(['tenant_id', 'id'])->on('local_network_links')->restrictOnDelete();
            $t->foreign(['tenant_id', 'actor_id'])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve network audit; no destructive rollback');
    }
};
