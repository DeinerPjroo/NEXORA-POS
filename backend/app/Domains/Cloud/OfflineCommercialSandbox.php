<?php

namespace App\Domains\Cloud;

use Illuminate\Support\Facades\DB;

final class OfflineCommercialSandbox
{
    public static function guard(): void
    {
        abort_unless(PHP_SAPI === 'cli' && app()->environment('testing') && getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') === '6-B4', 503, 'Administración offline disponible solo en el laboratorio autorizado.');
        require_once base_path('../scripts/lib/NexoraEvaluationDatabaseIdentity.php');
        \NexoraEvaluationDatabaseIdentity::inspect(DB::connection());
        $m = \NexoraEvaluationDatabaseIdentity::runManifest(DB::getDatabaseName(), true);
        abort_unless(($m['local_commercial'] ?? false) && in_array($m['filter'], ['CloudOfflinePanelTest', 'CloudOfflineAdministrationTest', 'CloudOfflineRecipientTest', 'CloudOfflineEnrollmentTest', 'CloudOfflineEnrollmentTest::test_signed_revocation_receipt_must_confirm_exact_delivery_operation', 'CloudCommercialExchangeTest', 'LocalCommercialRuntimeTest', 'CloudOfflineBudgetConcurrencyTest::test_parallel_assignments_do_not_overallocate'], true), 503);
    }
}
