<?php

namespace App\Domains\Identity;

use DomainException;

final class OfflineRevisionGate
{
    // Persistent caller must lock the installation row and commit the new high
    // water mark atomically with its receipt. This pure gate does not persist it.
    public static function compare(VerifiedOfflineManifest $manifest, array $binding, ?array $previous): array
    {
        OfflineCommercialPolicy::assertBinding($manifest, $binding);
        $revision = $manifest->claims['revision'];
        $commercial = $manifest->claims['commercial_revision'];
        if ($previous !== null) {
            OfflineLicenseClaims::keys($previous, ['revision', 'commercial_revision', 'digest']);
            if (! is_int($previous['revision']) || ! is_int($previous['commercial_revision']) || ! is_string($previous['digest']) || $revision < $previous['revision'] || $commercial < $previous['commercial_revision']) {
                throw new DomainException('Commercial rollback rejected.');
            }
            if ($revision === $previous['revision']) {
                if (! hash_equals($previous['digest'], $manifest->digest)) {
                    throw new DomainException('Commercial revision changed its content.');
                }

                return ['changed' => false, ...$previous];
            }
        }

        return ['changed' => true, 'revision' => $revision, 'commercial_revision' => $commercial, 'digest' => $manifest->digest];
    }
}
