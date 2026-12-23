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
            throw new LogicException('Experimental provisioning3322 only');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::create('local_identity_clock_events', function (Blueprint $t) {
            $t->id();
            $t->uuid('installation_uuid');
            $t->string('kind', 32);
            $t->timestamp('created_at');
            $t->foreign('installation_uuid')->references('installation_uuid')->on('local_identity_clocks')->restrictOnDelete();
        });
        Schema::create('local_identity_receipts', function (Blueprint $t) {
            $t->uuid('operation_uuid')->primary();
            $t->uuid('installation_uuid');
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('branch_id');
            $t->unsignedBigInteger('actor_id');
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('device_link_id');
            $t->string('request_hash', 64);
            $t->string('payload_hash', 64);
            $t->string('signature', 64);
            $t->json('payload');
            $t->timestamp('prepared_at');
            $t->timestamp('confirmed_at')->nullable();
            $t->json('result')->nullable();
            $t->index(['installation_uuid', 'tenant_id', 'branch_id'], 'local_receipt_scope');
            $t->foreign(['tenant_id', 'branch_id'])->references(['tenant_id', 'id'])->on('branches')->restrictOnDelete();
            foreach (['actor_id', 'user_id'] as $c) {
                $t->foreign(['tenant_id', $c])->references(['tenant_id', 'id'])->on('users')->restrictOnDelete();
            }
            $t->foreign(['tenant_id', 'device_link_id'])->references(['tenant_id', 'id'])->on('local_network_links')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve provisioning receipts');
    }
};
