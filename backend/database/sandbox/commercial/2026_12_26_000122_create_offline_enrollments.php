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
            throw new LogicException('Only authorized3322 commercial sandbox.');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::create('cloud_offline_enrollments', function (Blueprint $t) {
            $t->uuid('operation_uuid')->primary();
            $t->unsignedBigInteger('tenant_id');
            $t->uuid('installation_uuid');
            $t->unsignedBigInteger('actor_id');
            $t->unsignedInteger('actor_version');
            $t->string('digest', 64);
            $t->mediumText('authorization');
            $t->timestamp('expires_at');
            $t->timestamp('confirmed_at')->nullable();
            $t->string('proof_digest', 64)->nullable();
            $t->foreign(['tenant_id', 'installation_uuid'])->references(['tenant_id', 'installation_uuid'])->on('cloud_offline_installations')->restrictOnDelete();
            $t->foreign('actor_id')->references('id')->on('cloud_users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Preserve enrollment evidence.');
    }
};
