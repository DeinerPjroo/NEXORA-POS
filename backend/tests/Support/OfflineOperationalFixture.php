<?php

namespace Tests\Support;

use App\Domains\Cloud\CloudModules;
use App\Domains\Cloud\CloudPaymentCapabilities;
use App\Domains\Cloud\OfflineManifestSigner;
use App\Domains\Cloud\OfflineOperationalContext;
use App\Domains\Identity\LocalIdentity;
use App\Domains\Identity\OfflineLicenseLedger;
use App\Domains\Identity\PermissionCatalog;
use App\Domains\Identity\RegisterCompany;
use App\Domains\Tenancy\TenantContext;
use App\Models\Branch;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\SalesSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Unit\OfflineCommercialManifestTest;

trait OfflineOperationalFixture
{
    private function fixture(int $seconds = 3600): array
    {
        config(['local_server.identity_experiment' => false]);
        PermissionCatalog::seed();
        $u = app(RegisterCompany::class)->execute(['company_name' => 'SIMULADO autoridad B4D', 'business_type' => 'restaurant', 'branch_name' => 'Lab', 'name' => 'Owner ficticio', 'email' => Str::uuid().'@example.test', 'password' => 'Synthetic-Financial-923!']);
        $this->actingAs($u);
        [$branch,$product,$transfer] = app(TenantContext::class)->run($u->tenant_id, function () {
            $b = Branch::firstOrFail();
            $cat = Category::create(['name' => 'SIMULADO menu', 'color' => '#1769CB']);
            $p = Product::create(['name' => 'SIMULADO comida', 'sku' => 'PRODUCT', 'category_id' => $cat->id, 'sale_price' => '100.00', 'is_active' => true, 'is_available' => true])->refresh();
            $t = PaymentMethod::create(['code' => 'transfer', 'name' => 'SIMULADO transferencia manual', 'kind' => 'non_cash', 'is_active' => true, 'revision' => 1]);
            SalesSetting::firstOrFail()->update(['configured' => true, 'tax_mode' => 'none', 'tax_rate' => '0', 'tip_enabled' => true, 'tip_tax_mode' => 'excluded']);

            return [$b->id, $p, $t];
        });
        $binding = ['license_uuid' => (string) Str::uuid(), 'tenant_uuid' => $u->tenant->public_id, 'branch_uuid' => (string) Str::uuid(), 'installation_uuid' => (string) Str::uuid()];
        $settings = ['local_server.identity_experiment' => true, 'local_server.network' => true, 'local_server.installation' => $binding['installation_uuid'], 'local_server.boot_uuid' => (string) Str::uuid(), 'local_server.tenant' => $u->tenant_id, 'local_server.branch' => $branch];
        config($settings);
        app(TenantContext::class)->run($u->tenant_id, fn () => app(LocalIdentity::class)->anchor($u));
        $pair = sodium_crypto_sign_keypair();
        $public = sodium_crypto_sign_publickey($pair);
        $secret = sodium_crypto_sign_secretkey($pair);
        $manifestPath = \NexoraEvaluationDatabaseIdentity::ROOT.'/runs/'.DB::getDatabaseName().'.private.json';
        $run = json_decode(file_get_contents($manifestPath), true);
        $run['financial_pins'][$binding['installation_uuid']] = ['public_sha256' => hash('sha256', $public), 'tenant' => $u->tenant_id, 'branch' => $branch, 'boot' => $settings['local_server.boot_uuid']];
        file_put_contents($manifestPath, json_encode($run, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        $ledger = new OfflineLicenseLedger(['financial-test-key' => $public]);
        $ledger->register($u, $binding);
        $modules = array_values(array_diff(array_keys(CloudModules::AVAILABLE), ['studio']));
        sort($modules, SORT_STRING);
        $caps = array_keys(CloudPaymentCapabilities::AVAILABLE);
        sort($caps, SORT_STRING);
        $base = OfflineCommercialManifestTest::claims();
        $limits = $base['limits'];
        $budgets = $base['budgets'];
        foreach ($budgets as $kind => $n) {
            $budgets[$kind] = 1;
            $limits[$kind] = ['configured' => true, 'unlimited' => false, 'limit' => 1];
        }
        $now = now()->timestamp;
        $claims = [...$base, ...$binding, 'modules' => $modules, 'payment_capabilities' => $caps, 'limits' => $limits, 'budgets' => $budgets, 'issued_at' => $now, 'not_before' => $now, 'expires_at' => $now + $seconds, 'offline_deadline' => min($now + $seconds, $now + 86400)];
        $compact = OfflineManifestSigner::sign($claims, 'financial-test-key', $secret);
        $ledger->receive($u, $compact, (string) Str::uuid());

        return compact('u', 'branch', 'product', 'transfer', 'binding', 'settings', 'ledger', 'claims', 'public', 'secret', 'compact');
    }

    private function scope(array $f, callable $fn): mixed
    {
        return app(TenantContext::class)->run($f['u']->tenant_id, fn () => OfflineOperationalContext::forTest($f['u'], $f['ledger'], $fn));
    }

    private function key(array $extra = []): array
    {
        return ['idempotency_key' => (string) Str::uuid(), ...$extra];
    }

    private function orderData(array $f, array $extra = []): array
    {
        return $this->key(['branch_id' => $f['branch'], 'currency' => 'COP', 'channel' => 'takeaway', 'items' => [['product_id' => $f['product']->id, 'quantity' => 1, 'expected_unit_price' => '100.00', 'product_revision' => 1]], ...$extra]);
    }

    private function signed(array $f, array $changes): void
    {
        $c = [...$f['claims'], ...$changes];
        $f['ledger']->receive($f['u'], OfflineManifestSigner::sign($c, 'financial-test-key', $f['secret']), (string) Str::uuid());
    }
}
