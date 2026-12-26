<?php

namespace App\Domains\Identity;

use InvalidArgumentException;

// Separate purposes from commercial manifests. Never accepts a key in a header.
final class OfflineSignedControl
{
    public const KEYSET = 'nexora-offline-keyset+jws';

    public const RECEIPT = 'nexora-offline-receipt+jws';

    public const ENROLLMENT = 'nexora-offline-enrollment+jws';

    public const PROOF = 'nexora-offline-enrollment-proof+jws';

    private const TYPES = [self::KEYSET, self::RECEIPT, self::ENROLLMENT, self::PROOF];

    public static function sign(array $payload, string $type, string $kid, #[\SensitiveParameter] string $secret): string
    {
        if (! extension_loaded('sodium') || ! in_array($type, self::TYPES, true) || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $kid) || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new InvalidArgumentException('Invalid control signing profile.');
        }
        $header = OfflineCanonicalJson::encode(['alg' => 'Ed25519', 'kid' => $kid, 'typ' => $type]);
        $message = OfflineManifestVerifier::encode64($header).'.'.OfflineManifestVerifier::encode64(OfflineCanonicalJson::encode($payload));

        return $message.'.'.OfflineManifestVerifier::encode64(sodium_crypto_sign_detached($message, $secret));
    }

    public static function verify(string $compact, string $type, array $trustedKeys): array
    {
        if (! extension_loaded('sodium') || strlen($compact) > 100000 || ! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Invalid control envelope.');
        }
        $p = explode('.', $compact);
        if (count($p) !== 3) {
            throw new InvalidArgumentException('Invalid control envelope.');
        }
        $h = OfflineCanonicalJson::decode(OfflineManifestVerifier::decode64($p[0]));
        OfflineLicenseClaims::keys($h, ['alg', 'kid', 'typ']);
        $public = is_string($h['kid']) ? ($trustedKeys[$h['kid']] ?? null) : null;
        $sig = OfflineManifestVerifier::decode64($p[2]);
        if ($h['alg'] !== 'Ed25519' || $h['typ'] !== $type || ! is_string($public) || strlen($public) !== 32 || strlen($sig) !== 64 || ! sodium_crypto_sign_verify_detached($sig, $p[0].'.'.$p[1], $public)) {
            throw new InvalidArgumentException('Control signature not trusted.');
        }

        return OfflineCanonicalJson::decode(OfflineManifestVerifier::decode64($p[1]));
    }
}
