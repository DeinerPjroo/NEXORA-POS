<?php

namespace App\Domains\Identity;

use InvalidArgumentException;

final class OfflineManifestVerifier
{
    public const TYPE = 'nexora-offline-commercial+jws';

    public static function verify(string $compact, array $trustedPublicKeys): VerifiedOfflineManifest
    {
        if (! extension_loaded('sodium') || strlen($compact) > 100000) {
            throw new InvalidArgumentException('Commercial signature verification unavailable.');
        }
        $parts = explode('.', $compact);
        if (count($parts) !== 3) {
            throw new InvalidArgumentException('Invalid commercial envelope.');
        }
        [$header, $payload, $signature] = array_map(self::decode64(...), $parts);
        $h = OfflineCanonicalJson::decode($header);
        OfflineLicenseClaims::keys($h, ['alg', 'typ', 'kid']);
        if ($h['alg'] !== 'Ed25519' || $h['typ'] !== self::TYPE || ! is_string($h['kid']) || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $h['kid'])) {
            throw new InvalidArgumentException('Untrusted commercial signature profile.');
        }
        $public = $trustedPublicKeys[$h['kid']] ?? null;
        if (! is_string($public) || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($signature, $parts[0].'.'.$parts[1], $public)) {
            throw new InvalidArgumentException('Commercial signature not trusted.');
        }
        $claims = OfflineLicenseClaims::validate(OfflineCanonicalJson::decode($payload));

        return new VerifiedOfflineManifest($claims, $h['kid'], hash('sha256', $compact));
    }

    public static function encode64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function decode64(string $data): string
    {
        if ($data === '' || ! preg_match('/\A[A-Za-z0-9_-]+\z/', $data)) {
            throw new InvalidArgumentException('Invalid commercial base64url.');
        }
        $raw = base64_decode(strtr($data, '-_', '+/'), true);
        if ($raw === false || ! hash_equals(self::encode64($raw), $data)) {
            throw new InvalidArgumentException('Noncanonical commercial base64url.');
        }

        return $raw;
    }
}
