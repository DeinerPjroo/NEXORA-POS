<?php

namespace App\Domains\Reporting;

final class IngredientProfitabilityExport
{
    public function build(array $report): array
    {
        $context = $report['context'];
        $currency = $context['currency'];
        $value = fn ($v) => $v === null ? 'Desconocido / incompleto' : (string) $v;
        $percent = fn ($v) => $v === null ? 'No disponible' : (string) $v;
        $columns = ['Producto ID', 'Variante ID', 'Nombre registrado', 'Variante registrada', 'Tipo', 'Unidades elegibles', 'Ventas elegibles', 'Moneda', 'Ingreso neto elegible', 'Ingredientes estimados', 'Margen estimado', 'Food Cost %', 'Estado'];
        $rows = array_map(fn ($row) => [(string) $row['product_id'], (string) $row['variant_id'], $row['name'], $row['variant_name'] ?? '', $row['kind'], (string) $row['quantity'], (string) $row['sales_count'], $currency, $value($row['net_revenue']), $value($row['ingredient_cost']), $value($row['ingredient_margin']), $percent($row['food_cost_percent']), $row['complete'] ? 'Completo' : 'Incompleto'], $report['data']);
        $sections = [['title' => 'Margen estimado de ventas elegibles del filtro completo', 'columns' => ['Moneda', 'Ingreso neto', 'Ingredientes estimados', 'Margen sobre ingredientes', 'Food Cost %'], 'rows' => [[$currency, $value($report['summary']['net_revenue']), $value($report['summary']['ingredient_cost']), $value($report['summary']['ingredient_margin']), $percent($report['summary']['food_cost_percent'])]]]];
        $financial = $report['financial_scope'];
        $coverage = [];
        foreach (['sales_count' => 'Ventas del filtro', 'eligible_sales' => 'Ventas elegibles para margen', 'excluded_sales' => 'Ventas excluidas', 'refunded_sales' => 'Ventas con devoluciones', 'pending_sales' => 'Ventas pendientes'] as $key => $label) {
            $coverage[] = [$label, (string) $financial[$key], 'ventas'];
        }
        foreach (['discount_amount' => 'Descuentos originales (no restar otra vez)', 'paid_amount' => 'Pagos registrados', 'refunded_amount' => 'Devoluciones acumuladas', 'net_paid_amount' => 'Neto de pagos registrados', 'balance_due' => 'Saldo pendiente', 'cancelled_balance' => 'Saldo cancelado sin cobrar'] as $key => $label) {
            $coverage[] = [$label, $financial[$key], $currency];
        }
        $sections[] = ['title' => 'Cobertura financiera de TODAS las ventas del filtro', 'columns' => ['Concepto', 'Importe / cantidad', 'Unidad'], 'rows' => $coverage];
        $sections[] = ['title' => 'Ventas excluidas del margen estimado', 'columns' => ['Venta ID', 'Pedido ID', 'Estado registrado', 'Motivo', 'Pagos registrados', 'Devoluciones acumuladas', 'Saldo pendiente', 'Saldo cancelado', 'Moneda'], 'rows' => array_map(fn ($row) => [(string) $row['sale_id'], (string) $row['order_id'], $row['status'], $row['reason'], $row['paid_amount'], $row['refunded_amount'], $row['balance_due'], $row['cancelled_balance'], $currency], $report['exclusions'])];
        if ($report['issues'] !== []) {
            $sections[] = ['title' => 'Incidencias de calculo', 'columns' => ['Venta ID', 'Detalle'], 'rows' => array_map(fn ($row) => [(string) $row['sale_id'], $row['reason']], $report['issues'])];
        }
        $generated = now()->toIso8601String();
        $notes = $context['basis'].' Sucursal: '.$context['branch_name'].'. Costos vigentes al cierre de '.$context['cost_as_of'].'. Cada seccion tiene su propio alcance; no sumar cobertura financiera al ingreso de productos. Preparar consulta nuevamente datos registrados; no modifica ventas/costos ni crea historia.';
        $sheet = [[$context['company_name'], 'Rentabilidad estimada'], ['Sucursal', $context['branch_name'], 'Desde venta', $context['from'], 'Hasta venta inclusive', $context['to'], 'Zona', $context['timezone']], ['Vigencia costos', $context['cost_as_of'], 'Generado', $generated], [$notes], $columns, ...$rows];
        foreach ($sections as $section) {
            $sheet = [...$sheet, [], [$section['title']], $section['columns'], ...$section['rows']];
        }

        return ['company_name' => $context['company_name'], 'columns' => $columns, 'activity_rows' => $rows, 'count' => count($rows), 'summary' => [], 'sections' => $sections, 'filters' => ['branch_id' => $context['branch_id']], 'from' => $context['from'], 'to' => $context['to'], 'timezone' => $context['timezone'], 'generated_at' => $generated, 'notes' => $notes, 'file_name' => 'nexora-rentabilidad-'.$context['from'].'-'.$context['to'].'.xlsx', 'spreadsheet_base64' => app(PaymentWorkbook::class)->encode($sheet, 'Rentabilidad')];
    }
}
