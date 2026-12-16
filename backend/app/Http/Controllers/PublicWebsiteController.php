<?php

namespace App\Http\Controllers;

use App\Domains\Cloud\CommercialWebsite;
use App\Models\CloudLead;
use App\Models\CloudWebsite;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

final class PublicWebsiteController extends Controller
{
    public function show(CommercialWebsite $site)
    {
        $config = $site->published();
        $plans = $site->plans($config);
        unset($config['plan_ids'], $config['featured_plan']);

        $root = Schema::hasTable('cloud_websites') ? CloudWebsite::find(1) : null;

        return response()->json(['publication' => ['revision' => $root?->published_revision, 'published_at' => $root?->published_at], 'config' => $config, 'plans' => $plans, 'policy_hash' => $site->policy($config), 'preview' => false])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function challenge(CommercialWebsite $site)
    {
        $hash = $site->policy($site->published());
        abort_unless($hash, 503, 'Las condiciones de tratamiento de datos aun no estan publicadas.');

        return response()->json(['policy_hash' => $hash, 'token' => Crypt::encryptString(json_encode(['purpose' => 'commercial_inquiry', 'at' => time(), 'nonce' => bin2hex(random_bytes(24)), 'policy' => $hash], JSON_THROW_ON_ERROR))])->header('Cache-Control', 'no-store');
    }

    public function inquire(Request $r, CommercialWebsite $site)
    {
        $data = $r->validate(['request_key' => ['required', 'uuid'], 'token' => ['required', 'string', 'max:2000'], 'policy_hash' => ['required', 'regex:/\A[a-f0-9]{64}\z/'], 'name' => ['required', 'string', 'min:2', 'max:120'], 'establishment' => ['required', 'string', 'min:2', 'max:160'], 'business_type' => ['required', 'string', 'max:40', 'in:restaurant,pizzeria,burger,cafe,bar,gastrobar,fast_food,bakery,icecream,takeaway,chain'], 'city' => ['required', 'string', 'max:100'], 'department' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:150'], 'phone' => ['required', 'regex:/\A\+?[0-9 ()-]{7,24}\z/'], 'branches' => ['required', 'integer', 'min:1', 'max:10000'], 'plan_id' => ['nullable', 'uuid'], 'message' => ['nullable', 'string', 'max:2000'], 'consent' => ['required', 'accepted'], 'website' => ['nullable', 'max:0']]);
        $contact = [];
        foreach (['name', 'establishment', 'city', 'department', 'email', 'phone', 'message'] as $key) {
            $contact[$key] = trim((string) ($data[$key] ?? ''));
        }
        $contact['email'] = strtolower($contact['email']);
        foreach ($contact as $value) {
            abort_if(preg_match('/[<>\x00-\x08]/u', $value), 422, 'Utiliza texto sin HTML.');
        }
        $hash = hash_hmac('sha256', json_encode(['contact' => $contact, 'business_type' => $data['business_type'], 'branches' => (int) $data['branches'], 'plan_id' => $data['plan_id'] ?? null, 'consent' => true, 'policy_hash' => $data['policy_hash']], JSON_THROW_ON_ERROR), config('app.key'));
        $existing = CloudLead::where('request_key', $data['request_key'])->first();
        if ($existing) {
            abort_unless(hash_equals($existing->request_hash, $hash), 409, 'La solicitud ya fue enviada con otros datos.');

            return response()->json(['message' => 'Tu solicitud quedo registrada.'], 202)->header('Cache-Control', 'no-store');
        }
        try {
            $challenge = json_decode(Crypt::decryptString($data['token']), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422, 'Actualiza la verificacion del formulario.');
        }
        abort_unless(is_array($challenge) && ($challenge['purpose'] ?? null) === 'commercial_inquiry' && is_int($challenge['at'] ?? null) && is_string($challenge['nonce'] ?? null) && preg_match('/\A[a-f0-9]{48}\z/', $challenge['nonce']) && is_string($challenge['policy'] ?? null), 422, 'Verificacion de formulario invalida.');
        $policy = $site->policy($site->published());
        abort_unless($policy && hash_equals($policy, $data['policy_hash']) && hash_equals($policy, $challenge['policy']) && time() - $challenge['at'] >= 2 && time() - $challenge['at'] <= 1800, 422, 'Actualiza las condiciones y la verificacion del formulario.');
        $plan = null;
        foreach ($site->plans($site->published()) as $candidate) {
            if ($candidate['id'] === ($data['plan_id'] ?? null)) {
                $plan = $candidate;
            }
        }
        abort_if(! empty($data['plan_id']) && ! $plan, 422, 'El plan de interes ya no esta publicado.');
        $payload = ['contact' => $contact, 'business_type' => $data['business_type'], 'branches' => $data['branches'], 'plan' => $plan, 'policy' => $policy];
        $emailKey = 'website-lead:'.hash_hmac('sha256', $contact['email'], config('app.key'));
        abort_if(RateLimiter::tooManyAttempts($emailKey, 3), 429, 'Espera antes de enviar otra solicitud.');
        RateLimiter::hit($emailKey, 3600);
        $fingerprint = hash_hmac('sha256', $hash.$policy.gmdate('Y-m-d'), config('app.key'));
        DB::transaction(function () use ($data, $hash, $fingerprint, $payload, $challenge, $policy) {
            // Fingerprint is an opaque daily deduplication key, never an email search endpoint.
            if (CloudLead::where('fingerprint', $fingerprint)->exists()) {
                return;
            }
            try {
                CloudLead::create(['request_key' => $data['request_key'], 'request_hash' => $hash, 'fingerprint' => $fingerprint, 'challenge_hash' => hash('sha256', $challenge['nonce']), 'contact' => $payload['contact'], 'business_type' => $payload['business_type'], 'branches' => $payload['branches'], 'plan' => $payload['plan'], 'policy_hash' => $policy, 'consented_at' => now(), 'status' => 'new']);
            } catch (QueryException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
                $row = CloudLead::where('request_key', $data['request_key'])->orWhere('fingerprint', $fingerprint)->lockForUpdate()->first();
                abort_unless($row && hash_equals($row->request_hash, $hash), 409, 'La verificacion ya fue utilizada.');
            }
        });

        return response()->json(['message' => 'Tu solicitud quedo registrada.'], 202)->header('Cache-Control', 'no-store');
    }

    public function robots(CommercialWebsite $site)
    {
        $c = $site->published()['seo'];
        $body = "User-agent: *\nAllow: /$\nAllow: /planes$\nAllow: /explorar$\nAllow: /demostracion$\nAllow: /legal/\nAllow: /assets/\nAllow: /nexora.svg\nAllow: /api/v1/public/website\nDisallow: /\n";
        if (! $c['indexable'] || ! $c['site_url']) {
            $body = "User-agent: *\nDisallow: /\n";
        } else {
            $body .= 'Sitemap: '.rtrim($c['site_url'], '/')."/sitemap.xml\n";
        }

        return response($body)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    public function sitemap(CommercialWebsite $site)
    {
        $c = $site->published();
        $urls = '';
        if ($c['seo']['indexable'] && $c['seo']['site_url']) {
            foreach (['' => null, '/planes' => null, '/explorar' => null, '/demostracion' => null, '/legal/privacidad' => 'privacy', '/legal/terminos' => 'terms', '/legal/tratamiento' => 'data_policy'] as $path => $key) {
                if ($key && ! $c['legal'][$key]) {
                    continue;
                }
                $urls .= '<url><loc>'.htmlspecialchars(rtrim($c['seo']['site_url'], '/').($path ?: '/'), ENT_XML1).'</loc></url>';
            }
        }

        return response('<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$urls.'</urlset>')->header('Content-Type', 'application/xml');
    }
}
