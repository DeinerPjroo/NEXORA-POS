<?php

namespace App\Domains\Cloud;

use App\Domains\Identity\OfflineCanonicalJson;
use App\Domains\Identity\OfflineManifestVerifier;
use App\Domains\Identity\OfflineSignedControl;
use App\Models\CloudUser;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Experimental only. Production must select a separately reviewed provider;
// there is deliberately no default or fallback to a client/shared secret.
final class ExperimentalCloudSigningCustody implements CloudOfflineSigningCustody
{
    private function guard(): void
    {
        OfflineCommercialSandbox::guard();
        abort_unless(config('offline_commercial.custody_provider') === 'experimental_encrypted_db' && ! config('local_server.identity_experiment') && extension_loaded('sodium'), 503, 'Custodia Cloud experimental no configurada o contexto local no permitido.');
    }

    private function create(string $purpose, string $kid): array
    {
        $pair = sodium_crypto_sign_keypair();
        $secret = sodium_crypto_sign_secretkey($pair);
        try {
            return ['public' => OfflineManifestVerifier::encode64(sodium_crypto_sign_publickey($pair)), 'encrypted' => Crypt::encryptString(OfflineCanonicalJson::encode(['provider' => 'experimental_encrypted_db', 'purpose' => $purpose, 'kid' => $kid, 'secret' => OfflineManifestVerifier::encode64($secret)]))];
        } finally {
            sodium_memzero($secret);
            sodium_memzero($pair);
        }
    }

    private function open(#[\SensitiveParameter] string $cipher, string $purpose, string $kid, string $public): string
    {
        $p = OfflineCanonicalJson::decode(Crypt::decryptString($cipher));
        abort_unless($p['provider'] === 'experimental_encrypted_db' && $p['purpose'] === $purpose && $p['kid'] === $kid, 503);
        $secret = OfflineManifestVerifier::decode64($p['secret']);
        abort_unless(strlen($secret) === 64 && hash_equals(OfflineManifestVerifier::decode64($public), sodium_crypto_sign_publickey_from_secretkey($secret)), 503, 'Material de custodia inconsistente.');

        return $secret;
    }

    public function change(string $action, object $vault, CloudUser $actor, ?string $targetKid): array
    {
        $this->guard();
        if ($action === 'key.bootstrap') {
            abort_unless($vault->revision === 0, 409, 'Custodia ya inicializada.');
            $kid = 'dev-root-'.Str::uuid();
            $root = $this->create('trust-root', $kid);
            DB::table('cloud_offline_vault')->where('id', 1)->update(['root_kid' => $kid, 'root_public' => $root['public'], 'root_encrypted_secret' => $root['encrypted']]);
        } else {
            abort_unless($vault->revision > 0, 409);
        }
        if ($action === 'key.revoke') {
            $key = DB::table('cloud_offline_keys')->where('kid', $targetKid)->first();
            abort_unless($key && $key->state !== 'revoked', 409);
            DB::table('cloud_offline_keys')->where('kid', $targetKid)->update(['state' => 'revoked']);
            $affected = DB::table('cloud_offline_issuances')->where('kid', $targetKid)->select('installation_uuid');
            DB::table('cloud_offline_installations')->whereIn('installation_uuid', $affected)->update(['security_hold' => true]);
        }
        if ($action !== 'key.revoke' || $targetKid === $vault->active_kid) {
            if ($vault->active_kid && $action !== 'key.revoke') {
                DB::table('cloud_offline_keys')->where('kid', $vault->active_kid)->where('state', 'active')->update(['state' => 'retired']);
            }
            $kid = 'dev-leaf-'.Str::uuid();
            $leaf = $this->create('commercial-leaf', $kid);
            DB::table('cloud_offline_keys')->insert(['kid' => $kid, 'public_key' => $leaf['public'], 'encrypted_secret' => $leaf['encrypted'], 'state' => 'active', 'created_by' => $actor->id, 'created_at' => now()]);
            DB::table('cloud_offline_vault')->where('id', 1)->update(['active_kid' => $kid]);
        }
        DB::table('cloud_offline_vault')->where('id', 1)->update(['revision' => $vault->revision + 1]);
        $fresh = DB::table('cloud_offline_vault')->where('id', 1)->first();
        $secret = $this->open($fresh->root_encrypted_secret, 'trust-root', $fresh->root_kid, $fresh->root_public);
        try {
            $keys = DB::table('cloud_offline_keys')->orderBy('kid')->get(['kid', 'public_key', 'state'])->map(fn ($r) => (array) $r)->all();
            abort_if(count($keys) > 1000, 409, 'Requiere archivado controlado de claves.');
            $bundle = OfflineSignedControl::sign(['schema_version' => 1, 'revision' => $fresh->revision, 'issued_at' => now()->timestamp, 'keys' => $keys], OfflineSignedControl::KEYSET, $fresh->root_kid, $secret);
            DB::table('cloud_offline_vault')->where('id', 1)->update(['published_bundle' => $bundle]);
        } finally {
            sodium_memzero($secret);
        }

        return ['revision' => $fresh->revision, 'active_kid' => $fresh->active_kid, 'root_fingerprint' => hash('sha256', OfflineManifestVerifier::decode64($fresh->root_public))];
    }

    public function sign(array $claims): array
    {
        $this->guard();
        $v = DB::table('cloud_offline_vault')->where('id', 1)->first();
        $key = DB::table('cloud_offline_keys')->where('kid', $v->active_kid)->where('state', 'active')->first();
        abort_unless($key, 409, 'Configura la custodia antes de emitir.');
        $secret = $this->open($key->encrypted_secret, 'commercial-leaf', $key->kid, $key->public_key);
        try {
            return ['kid' => $key->kid, 'compact' => OfflineManifestSigner::sign($claims, $key->kid, $secret)];
        } finally {
            sodium_memzero($secret);
        }
    }

    public function publicSet(): array
    {
        $this->guard();
        $v = DB::table('cloud_offline_vault')->where('id', 1)->first();
        abort_unless($v->revision > 0, 409);

        return ['provider' => 'experimental_encrypted_db', 'revision' => $v->revision, 'root_kid' => $v->root_kid, 'root_public' => $v->root_public, 'root_fingerprint' => hash('sha256', OfflineManifestVerifier::decode64($v->root_public)), 'bundle' => $v->published_bundle, 'keys' => DB::table('cloud_offline_keys')->orderBy('kid')->get(['kid', 'public_key', 'state', 'created_at'])->all()];
    }

    public function enrollment(array $payload): string
    {
        $this->guard();
        $v = DB::table('cloud_offline_vault')->where('id', 1)->first();
        $k = DB::table('cloud_offline_keys')->where('kid', $v->active_kid)->where('state', 'active')->first();
        abort_unless($k, 409);
        $secret = $this->open($k->encrypted_secret, 'commercial-leaf', $k->kid, $k->public_key);
        try {
            return OfflineSignedControl::sign($payload, OfflineSignedControl::ENROLLMENT, $k->kid, $secret);
        } finally {
            sodium_memzero($secret);
        }
    }
}
