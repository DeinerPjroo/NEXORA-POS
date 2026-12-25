<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineCanonicalJson;
use App\Domains\Identity\OfflineLicenseClaims;
use App\Domains\Identity\OfflineManifestVerifier;
use InvalidArgumentException;

// Cloud-side primitive. Keys are passed by the protected issuer, never serialized
// into claims, config exports or installation packages.
final class OfflineManifestSigner
{
    public static function sign(array $claims, string $keyId, #[\SensitiveParameter] string $privateKey): string
    {
        if (! extension_loaded('sodium') || strlen($privateKey) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $keyId)) {
            throw new InvalidArgumentException('Cloud signing key unavailable.');
        }
        $header = OfflineCanonicalJson::encode(['alg' => 'Ed25519', 'typ' => OfflineManifestVerifier::TYPE, 'kid' => $keyId]);
        $payload = OfflineCanonicalJson::encode(OfflineLicenseClaims::validate($claims));
        $message = OfflineManifestVerifier::encode64($header).'.'.OfflineManifestVerifier::encode64($payload);

        return $message.'.'.OfflineManifestVerifier::encode64(sodium_crypto_sign_detached($message, $privateKey));
    }
}
