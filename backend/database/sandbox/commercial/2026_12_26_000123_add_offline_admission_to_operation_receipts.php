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
            throw new LogicException('Only isolated3322 sandbox.');
        }
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        Schema::table('idempotency_records', fn (Blueprint $t) => $t->json('offline_commercial_context')->nullable());
    }

    public function down(): void
    {
        throw new LogicException('Preserve operation admission evidence.');
    }
};
