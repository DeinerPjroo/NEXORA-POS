<?php

use App\Domains\Cloud\CloudOfflineReadModel;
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
        foreach (['deployment', 'contract_starts_at', 'contract_expires_at'] as $column) {
            if (! Schema::hasColumn('cloud_offline_issuances', $column)) {
                Schema::table('cloud_offline_issuances', function (Blueprint $t) use ($column) {
                    if ($column === 'deployment') {
                        $t->string($column, 32)->nullable();
                    } else {
                        $t->unsignedBigInteger($column)->nullable();
                    }
                });
            }
        }
        CloudOfflineReadModel::backfill();
    }

    public function down(): void
    {
        throw new LogicException('Preserve commercial projections and evidence.');
    }
};
