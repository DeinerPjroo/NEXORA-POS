<?php

namespace App\Domains\Identity;

use InvalidArgumentException;

final class OfflinePublicKeySet
{
    // Root must come from an authenticated enrollment/out-of-band fingerprint,
    // never from this bundle. Caller must persist this revision+digest pair.
    public static function verify(string $bundle, string $rootKid, string $pinnedRoot, ?array $previous = null): array
    {
        $p = OfflineSignedControl::verify($bundle, OfflineSignedControl::KEYSET, [$rootKid => $pinnedRoot]);
        OfflineLicenseClaims::keys($p, ['schema_version', 'revision', 'issued_at', 'keys']);
        $digest = hash('sha256', $bundle);
        if ($p['schema_version'] !== 1 || ! is_int($p['revision']) || $p['revision'] < 1 || ! is_int($p['issued_at']) || ! is_array($p['keys']) || ! array_is_list($p['keys']) || count($p['keys']) > 1000 || ($previous && ($p['revision'] < $previous['revision'] || ($p['revision'] === $previous['revision'] && ! hash_equals($previous['digest'], $digest))))) {
            throw new InvalidArgumentException('Keyset revision rejected.');
        }
        $keys = [];
        $seen = [];
        foreach ($p['keys'] as $key) {
            OfflineLicenseClaims::keys($key, ['kid', 'public_key', 'state']);
            if (! is_string($key['kid']) || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $key['kid']) || isset($seen[$key['kid']]) || ! in_array($key['state'], ['active', 'retired', 'revoked'], true) || ! is_string($key['public_key'])) {
                throw new InvalidArgumentException('Invalid public keyset.');
            }
            $public = OfflineManifestVerifier::decode64($key['public_key']);
            if (strlen($public) !== 32) {
                throw new InvalidArgumentException('Invalid public signing key.');
            }
            $seen[$key['kid']] = true;
            if ($key['state'] !== 'revoked') {
                $keys[$key['kid']] = $public;
            }
        }

        return ['revision' => $p['revision'], 'digest' => $digest, 'public_keys' => $keys, 'states' => $p['keys']];
    }
}
