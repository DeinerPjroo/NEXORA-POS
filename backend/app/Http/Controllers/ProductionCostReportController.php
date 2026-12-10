<?php

namespace App\Http\Controllers;

use App\Domains\Inventory\RecipeCosting;
use App\Domains\Reporting\PaymentWorkbook;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Recipe;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ProductionCostReportController extends Controller
{
    public function __invoke(Request $request, RecipeCosting $costing, PaymentWorkbook $workbook)
    {
        Gate::authorize('recipes.view');
        Gate::authorize('catalog.costs');
        $data = $request->validate([
            'branch_id' => ['required', 'integer', 'min:1'],
            'as_of' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', 'in:product,virtual,missing'],
            'status' => ['sometimes', 'in:all,complete,incomplete'],
            'export' => ['sometimes', 'boolean'],
        ]);
        if ($data['kind'] === 'missing') {
            Gate::authorize('catalog.view');
        }

        return DB::transaction(function () use ($request, $data, $costing, $workbook) {
            $branch = Branch::findOrFail($data['branch_id']);
            $company = $request->user()->tenant()->firstOrFail();
            $at = CarbonImmutable::createFromFormat('!Y-m-d', $data['as_of'], $company->timezone)->endOfDay();
            $recipes = Recipe::where('kind', $data['kind'])->with(['current.ingredients', 'current.components', 'product:id,name', 'variant:id,name'])->orderBy('id')->limit(201)->get();
            abort_if($recipes->count() > 200, 422, 'El reporte admite hasta 200 recetas por tipo; no se truncan resultados.');
            $rows = [];
            foreach ($recipes as $recipe) {
                $version = $recipe->current;
                if (! $version || ! $version->is_active) {
                    continue;
                }
                $cost = $costing->version($version, $branch->id, $at, $company->currency);
                if (($data['status'] ?? 'all') !== 'all' && $cost['complete'] !== ($data['status'] === 'complete')) {
                    continue;
                }
                $rows[] = [...$cost, 'recipe_id' => $recipe->id, 'product_id' => $recipe->product_id, 'variant_id' => $recipe->variant_id, 'name' => $version->name, 'product_name' => $recipe->product?->name, 'variant_name' => $recipe->variant?->name];
            }
            if ($data['kind'] === 'missing') {
                $rows = $this->missingRecipes($company->currency);
                if (($data['status'] ?? 'all') === 'complete') {
                    $rows = [];
                }
            }
            // Unknown costs remain null and follow known costs; compare exact decimals.
            usort($rows, fn ($a, $b) => ($a['complete'] !== $b['complete']) ? ($a['complete'] ? -1 : 1) : (bccomp($b['total_cost'] ?? '0', $a['total_cost'] ?? '0', 4) ?: $a['recipe_id'] <=> $b['recipe_id']));
            $notes = $data['kind'] === 'missing'
                ? 'Cobertura actual de productos regulares activos: variantes activas si el producto tiene variantes, base solo si nunca tiene variantes. Sin receta o con ultima version inactiva; sin heredar receta base a variantes. Excluye combos y productos/variantes archivados; no evalua horarios ni disponibilidad comercial por canal. La fecha de costos no reconstruye catalogo ni recetas historicas. Importes desconocidos, nunca costo cero.'
                : 'Estimacion con versiones actualmente activas y costos de insumos vigentes al cierre de la fecha elegida. La fecha no reconstruye recetas historicas. Lote completo de receta; porcion y unidad de rendimiento separados. Sin modificadores seleccionados, costos laborales, valoracion de existencias ni utilidad neta. Incompleto no significa cero. Productos sin receta disponibles en el tipo Cobertura sin receta activa.';
            $result = ['data' => $rows, 'context' => ['branch_id' => $branch->id, 'branch_name' => $branch->name, 'currency' => $company->currency, 'timezone' => $company->timezone, 'as_of' => $data['as_of'], 'basis' => $notes], 'count' => count($rows), 'complete_count' => count(array_filter($rows, fn ($r) => $r['complete']))];
            if (! ($data['export'] ?? false)) {
                return $result;
            }
            $columns = ['Receta ID', 'Receta vigente / referencia', 'Version', 'Producto actual', 'Variante actual', 'Moneda', 'Costo lote estimado', 'Costo por porcion', 'Rendimiento', 'Unidad', 'Estado', 'Producto ID', 'Variante ID'];
            $details = array_map(fn ($r) => [(string) $r['recipe_id'], $r['name'], (string) $r['recipe_version'], $r['product_name'] ?? '', $r['variant_name'] ?? '', $company->currency, $r['total_cost'] ?? 'Desconocido / incompleto', $r['cost_per_portion'] ?? 'Desconocido / incompleto', $r['yield_quantity'] ?? '', $r['yield_unit'] ?? '', $r['issue'] ?? ($r['complete'] ? 'Completo' : 'Incompleto'), (string) ($r['product_id'] ?? ''), (string) ($r['variant_id'] ?? '')], $rows);
            $generated = now()->toIso8601String();
            $sheet = [[$company->name, 'Costos estimados de recetas'], ['Sucursal', $branch->name, 'Fecha de costos', $data['as_of'], 'Zona', $company->timezone], ['Tipo', $data['kind'], 'Estado', $data['status'] ?? 'all', 'Generado', $generated], [$notes], $columns, ...$details];

            return ['company_name' => $company->name, 'count' => count($details), 'summary' => [], 'columns' => $columns, 'activity_rows' => $details, 'filters' => ['branch_id' => $branch->id, 'state' => $data['status'] ?? 'all'], 'from' => $data['as_of'], 'to' => $data['as_of'], 'timezone' => $company->timezone, 'generated_at' => $generated, 'notes' => $notes.' Sucursal: '.$branch->name.'. Tipo: '.$data['kind'], 'file_name' => 'nexora-costos-'.$data['as_of'].'.xlsx', 'spreadsheet_base64' => $workbook->encode($sheet, 'Costos')];
        });
    }

    private function missingRecipes(string $currency): array
    {
        $products = Product::where('kind', 'regular')->where('is_active', true)->withCount('variants')->orderBy('id')->limit(501)->get(['id', 'name']);
        abort_if($products->count() > 500, 422, 'La cobertura admite hasta 500 productos activos; no se truncan resultados.');
        $variants = ProductVariant::whereIn('product_id', $products->modelKeys())->where('is_active', true)->orderBy('id')->limit(2001)->get(['id', 'product_id', 'name']);
        abort_if($variants->count() > 2000, 422, 'La cobertura admite hasta 2000 variantes activas; no se truncan resultados.');
        $recipes = Recipe::where('kind', 'product')->whereIn('product_id', $products->modelKeys())->with('current:id,recipe_id,version,is_active')->get()->keyBy(fn ($r) => $r->product_id.':'.($r->variant_id ?? 0));
        $variants = $variants->groupBy('product_id');
        $rows = [];
        foreach ($products as $product) {
            $choices = $product->variants_count ? ($variants[$product->id] ?? []) : [null];
            foreach ($choices as $variant) {
                $key = $product->id.':'.($variant?->id ?? 0);
                $recipe = $recipes->get($key);
                if ($recipe?->current?->is_active) {
                    continue;
                }
                $rows[] = ['row_key' => $key, 'product_id' => $product->id, 'variant_id' => $variant?->id, 'recipe_id' => $recipe?->id, 'recipe_version' => $recipe?->current?->version, 'name' => $product->name, 'product_name' => $product->name, 'variant_name' => $variant?->name, 'issue' => $recipe?->current ? 'Receta inactiva' : 'Sin receta', 'currency' => $currency, 'complete' => false, 'total_cost' => null, 'cost_per_portion' => null, 'yield_quantity' => null, 'yield_unit' => null, 'ingredients' => []];
            }
        }

        return $rows;
    }
}
