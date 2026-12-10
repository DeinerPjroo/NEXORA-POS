<?php

namespace App\Domains\Reporting;

use App\Domains\Catalog\CatalogPricing;
use App\Domains\Orders\OrderModifiers;
use App\Domains\Sales\ProductTaxTotals;
use App\Domains\Sales\SaleTotals;
use App\Models\Branch;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\SalesSetting;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class RecipePriceComparison
{
    public function read(Recipe $recipe, Branch $branch, Tenant $company, string $channel, array $options, ?string $cost): array
    {
        $now = CarbonImmutable::now();
        $context = ['channel' => $channel, 'priced_at' => $now->toIso8601String(), 'timezone' => $company->timezone, 'currency' => $company->currency, 'ingredient_cost' => $cost, 'basis' => 'Precio actual por sucursal/canal con promociones vigentes y opciones seleccionadas; costo estimado por una porcion con vigencia consultada. Neto sin impuestos, propina ni envio. Sin descuentos adicionales. No es ingreso realizado, utilidad neta, precio historico ni promesa de disponibilidad.'];
        $unavailable = fn ($reason) => [...$context, 'available' => false, 'reason' => $reason];
        if ($recipe->kind !== 'product') {
            return $unavailable('Las subrecetas no tienen precio de venta propio.');
        }
        $product = Product::with('taxProfile', 'variants')->withCount('variants')->find($recipe->product_id);
        $variant = $product?->variants->firstWhere('id', $recipe->variant_id);
        if (! $product?->is_active || ($product->variants_count > 0 && (! $variant || ! $variant->is_active))) {
            return $unavailable('No hay un producto y variante activos para esta referencia.');
        }
        $settings = SalesSetting::first();
        if (! $settings?->configured) {
            return $unavailable('Confirma la configuracion tributaria de ventas para comparar importes netos.');
        }
        $pricing = app(CatalogPricing::class);
        $price = $pricing->resolve($product, $variant, $branch, $channel, $pricing->candidates([$product->id], $variant ? [$variant->id] : [], $branch->id, $channel, $company->timezone, $now));
        $product->loadMissing('modifierGroups.options');
        $selections = [];
        foreach ($product->modifierGroups as $group) {
            $ids = $group->options->whereIn('id', $options)->pluck('id')->all();
            if ($ids !== []) {
                $selections[] = ['group_id' => $group->id, 'option_ids' => $ids];
            }
        }
        try {
            $resolved = app(OrderModifiers::class)->resolve($product, $price['amount'], $selections);
        } catch (ValidationException $error) {
            return $unavailable('La seleccion no cumple los limites actuales de modificadores; el costo se conserva como consulta de ingredientes.');
        }
        if ($settings->tax_mode === 'product') {
            if ($product->taxProfile && ! $product->taxProfile->is_active) {
                return $unavailable('El perfil tributario del producto esta inactivo.');
            }
            $profile = $product->taxProfile?->snapshot() ?? ['price_mode' => 'none', 'rates' => []];
        } else {
            $profile = ['price_mode' => match ($settings->tax_mode) {
                'inclusive' => 'inclusive', 'exclusive' => 'exclusive', default => 'none'
            }, 'rates' => [['name' => $settings->tax_name, 'rate' => $settings->tax_rate]]];
        }
        $amount = SaleTotals::round($resolved['unit_price']);
        $tax = app(ProductTaxTotals::class)->line($amount, $profile);

        return [...$context, 'available' => true, 'unit_price' => $amount, 'customer_total' => $tax['total'], 'net_price' => $tax['base'], 'tax_amount' => bcadd($tax['included_tax_amount'], $tax['additional_tax_amount'], 4), 'price_context' => $price, 'settings_revision' => $settings->revision, ...app(IngredientMarginMetrics::class)->calculate($tax['base'], $cost)];
    }
}
