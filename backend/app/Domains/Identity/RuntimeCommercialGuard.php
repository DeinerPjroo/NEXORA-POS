<?php

namespace App\Domains\Identity;

use Illuminate\Support\Facades\DB;

final class RuntimeCommercialGuard
{
    public static function check(): string
    {
        abort_unless(PHP_SAPI === 'cli' && getenv('NEXORA_COMMERCIAL_LOCAL_SANDBOX') === '6-B4', 503);
        app(LocalIdentity::class)->guard();
        $root = realpath((string) getenv('NEXORA_LOCAL_COMMERCIAL_ROOT'));
        $expected = realpath(base_path('..'));
        abort_unless($root && $root === $expected, 503);
        $p = json_decode(file_get_contents($root.'/profile.private.json'), true, 512, JSON_THROW_ON_ERROR);
        $m = json_decode(file_get_contents(\NexoraEvaluationDatabaseIdentity::ROOT.'/runs/'.DB::getDatabaseName().'.private.json'), true, 512, JSON_THROW_ON_ERROR);
        abort_unless(($p['commercialExperiment'] ?? false) && $p['installation'] === config('local_server.installation') && $p['sql']['database'] === DB::getDatabaseName() && $m['filter'] === 'LocalCommercialRuntimeTest' && $m['phase'] === 'ready' && ($m['local_commercial'] ?? false) && ! ($m['account_revoked'] ?? false) && hash_equals($m['token'], (string) getenv('NEXORA_EVAL_RUN_TOKEN')), 503);
        if (isset($m['expires_at'])) {
            abort_unless(now()->lt($m['expires_at']), 503);
        }

        return $root;
    }
}
