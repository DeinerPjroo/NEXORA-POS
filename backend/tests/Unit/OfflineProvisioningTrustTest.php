<?php

namespace Tests\Unit;

use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflinePublicKeySet;
use App\Domains\Identity\OfflineSignedControl;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OfflineProvisioningTrustTest extends TestCase
{
    public function test_root_pin_and_equal_revision_digest_are_independent_requirements(): void
    {
        $root = sodium_crypto_sign_keypair();
        $leaf = sodium_crypto_sign_keypair();
        $payload = ['schema_version' => 1, 'revision' => 1, 'issued_at' => 123, 'keys' => [['kid' => 'leaf', 'public_key' => OfflineManifestVerifier::encode64(sodium_crypto_sign_publickey($leaf)), 'state' => 'active']]];
        $a = OfflineSignedControl::sign($payload, OfflineSignedControl::KEYSET, 'root', sodium_crypto_sign_secretkey($root));
        $b = OfflineSignedControl::sign([...$payload, 'issued_at' => 124], OfflineSignedControl::KEYSET, 'root', sodium_crypto_sign_secretkey($root));
        $trusted = OfflinePublicKeySet::verify($a, 'root', sodium_crypto_sign_publickey($root));
        $this->assertSame($trusted, OfflinePublicKeySet::verify($a, 'root', sodium_crypto_sign_publickey($root), $trusted));
        $this->reject(fn () => OfflinePublicKeySet::verify($b, 'root', sodium_crypto_sign_publickey($root), $trusted));
        $this->reject(fn () => OfflinePublicKeySet::verify($a, 'root', sodium_crypto_sign_publickey($leaf)));
        $this->reject(fn () => OfflinePublicKeySet::verify(substr($a, 0, -5).'AAAAA', 'root', sodium_crypto_sign_publickey($root)));
        $this->reject(fn () => OfflinePublicKeySet::verify($a, 'root', sodium_crypto_sign_publickey($root), ['revision' => 2, 'digest' => hash('sha256', $a)]));
    }

    private function reject(callable $f): void
    {
        try {
            $f();
            $this->fail('Expected trust rejection');
        } catch (InvalidArgumentException $e) {
            $this->assertNotSame('',$e->getMessage());
        }
    }
}
