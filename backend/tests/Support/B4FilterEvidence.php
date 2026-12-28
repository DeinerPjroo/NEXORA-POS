<?php

namespace Tests\Support;

use RuntimeException;

final class B4FilterEvidence
{
    public static function segments(string $source): array
    {
        $source = str_replace("\r\n", "\n", $source);
        $result = [];
        foreach ([
            'global_query' => ['  const query = useQuery({', '  const keyQuery = useQuery({'],
            'filter_reset' => ['  const changeFilter =', '  const [selected,'],
            'pagination' => ['<nav aria-label="Páginas de instalaciones">', '</nav>'],
        ] as $name => [$start, $end]) {
            if (substr_count($source, $start) !== 1) {
                throw new RuntimeException('Ambiguous filter segment.');
            }
            $tail = explode($start, $source, 2)[1];
            if (! str_contains($tail, $end)) {
                throw new RuntimeException('Missing filter segment.');
            }
            $result[$name] = hash('sha256', explode($end, $tail, 2)[0]);
        }

        return $result;
    }

    public static function verify(string $root, array $derived): void
    {
        $dir = $root.'/.runtime/b4-final-20261226';
        $original = file_get_contents($dir.'/approved-filter-evidence.json');
        $approved = json_decode($original, true, 32, JSON_THROW_ON_ERROR);
        $panel = 'frontend/src/features/cloud/OfflineLicensePanel.tsx';
        $expected = [$panel, 'backend/app/Domains/Cloud/CloudOfflineReadModel.php', 'backend/app/Domains/Cloud/CloudOfflineAdministration.php', 'backend/database/sandbox/commercial/2026_12_26_000124_add_cloud_offline_read_projection.php'];
        $paths = array_keys($approved['source_sha256']);
        sort($paths);
        sort($expected);
        if ($paths !== $expected || $approved['assertions'] !== 14 || ! hash_equals($derived['original_evidence_sha256'], hash('sha256', $original))) {
            throw new RuntimeException('Original approved evidence mismatch.');
        }
        foreach ($approved['source_sha256'] as $path => $digest) {
            $current = hash_file('sha256', $root.'/'.$path);
            if ($path !== $panel) {
                if (! hash_equals($digest, $current)) {
                    throw new RuntimeException('Backend filter source changed.');
                }

                continue;
            }
            $baseline = file_get_contents($dir.'/approved-filter-panel-baseline.tsx');
            $source = file_get_contents($root.'/'.$panel);
            $ui = json_decode(file_get_contents($dir.'/ui-directed-fixes-final.json'), true, 32, JSON_THROW_ON_ERROR);
            if (! hash_equals($digest, hash('sha256', $baseline)) || ! hash_equals($derived['panel_source_sha256'], $current) || self::segments($baseline) !== self::segments($source) || self::segments($source) !== $derived['segments'] || ! $ui['passed'] || $ui['tests'] !== 3 || ! hash_equals($ui['source_sha256'], $current)) {
                throw new RuntimeException('Derived panel evidence mismatch.');
            }
        }
    }
}
