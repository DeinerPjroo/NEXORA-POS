<?php

namespace App\Domains\Reporting;

use App\Models\Branch;
use App\Models\ProductModifierOption;
use App\Models\RecipeVersion;
use App\Models\Tenant;

final class RecipeCostExport
{
    public function build(RecipeVersion $version, Branch $branch, Tenant $company, array $result, array $options): array
    {
        $columns = ['Seccion', 'Concepto', 'Unidad / moneda', 'Valor', 'Estado'];
        $rows = [];
        $amount = function (string $section, string $label, ?string $value, string $unit) use (&$rows) {
            $rows[] = [$section, $label, $unit, $value ?? 'Desconocido / incompleto', $value === null ? 'No disponible' : 'Conocido'];
        };
        $amount('Base', 'Costo del lote completo', $result['total_cost'], $company->currency);
        $amount('Base', 'Costo por porcion', $result['cost_per_portion'], $company->currency);
        $rows[] = ['Base', 'Rendimiento completo', $result['yield_unit'], $result['yield_quantity'], 'Registrado'];
        foreach (ProductModifierOption::whereIn('id', $options)->orderBy('id')->get() as $option) {
            $rows[] = ['Opciones seleccionadas', (string) $option->id, '', $option->name, 'Actual'];
        }
        $portion = $result['selected_portion'];
        if ($portion !== null) {
            $amount('Una porcion con opciones', 'Costo total estimado', $portion['total_cost'], $company->currency);
            $amount('Una porcion con opciones', 'Subtotal conocido (no equivale al total)', $portion['known_cost'], $company->currency);
            foreach ($portion['unmapped_option_ids'] as $id) {
                $rows[] = ['Configuracion incompleta', 'Opcion ID '.$id, '', 'Sin regla de ingredientes', 'No disponible'];
            }
        }
        foreach (['Lote base' => $result, 'Una porcion con opciones' => $portion] as $section => $cost) {
            foreach ($cost['ingredients'] ?? [] as $ingredient) {
                $rows[] = [$section, $ingredient['name'].' · insumo ID '.$ingredient['inventory_item_id'], $ingredient['unit'], $ingredient['quantity'], 'Cantidad estimada'];
                $amount($section, $ingredient['name'].' · costo', $ingredient['cost'], $company->currency);
            }
        }
        $comparison = $result['comparison'];
        if ($comparison !== null && $comparison['available']) {
            foreach (['customer_total' => 'Precio final al cliente', 'net_price' => 'Precio neto sin impuestos', 'tax_amount' => 'Impuestos', 'ingredient_cost' => 'Ingredientes por porcion', 'ingredient_margin' => 'Margen sobre ingredientes', 'food_cost_percent' => 'Food Cost', 'ingredient_margin_percent' => 'Margen porcentual'] as $key => $label) {
                $amount('Comparacion estimada actual', $label, $comparison[$key], str_ends_with($key, '_percent') ? '%' : $company->currency);
            }
        } else {
            $rows[] = ['Comparacion', 'Disponibilidad', '', $comparison['reason'] ?? 'No solicitada', 'No disponible'];
        }
        $generated = now()->toIso8601String();
        abort_if(count($rows) > 20000, 422, 'El desglose supera 20000 filas; no se truncan resultados.');
        $notes = 'Receta: '.$version->name.'. Receta ID '.$version->recipe_id.', version '.$version->version.' (ID '.$version->id.'). Sucursal: '.$branch->name.'. Costos vigentes al cierre de '.$result['as_of'].'. Receta base por lote, opciones por una porcion; no sumar ambos como un solo costo. Desconocido no equivale a cero. '.($comparison['basis'] ?? $result['basis']).' Canal de precio: '.($comparison['channel'] ?? 'No solicitado').'. Precio consultado: '.($comparison['priced_at'] ?? 'No solicitado').'. Consulta generada al preparar el reporte; no registra costos historicos ni ventas.';
        $sheet = [[$company->name, 'Costo estimado · '.$version->name], ['Sucursal', $branch->name, 'Vigencia costos', $result['as_of'], 'Zona', $company->timezone], ['Generado', $generated], [$notes], $columns, ...$rows];

        return ['company_name' => $company->name, 'columns' => $columns, 'activity_rows' => $rows, 'count' => count($rows), 'summary' => [], 'filters' => ['branch_id' => $branch->id, 'channel' => $comparison['channel'] ?? null], 'from' => $result['as_of'], 'to' => $result['as_of'], 'timezone' => $company->timezone, 'generated_at' => $generated, 'notes' => $notes, 'file_name' => 'nexora-receta-'.$version->recipe_id.'-version-'.$version->version.'.xlsx', 'spreadsheet_base64' => app(PaymentWorkbook::class)->encode($sheet, 'Costos')];
    }
}
