<?php

namespace App\Domains\Development\IdentitySandbox;

use Illuminate\Support\Facades\DB;
use LogicException;

/** Closed inventory: no table/column names are accepted from transport. */
final class ResourceCatalog
{
    public const RESOURCES = [
        'tenant' => ['tenants', 'platform', null, 'public_id'],
        'branch' => ['branches', 'enterprise'],
        'user' => ['users', 'enterprise'],
        'category' => ['categories', 'enterprise'],
        'product' => ['products', 'enterprise'],
        'variant' => ['product_variants', 'enterprise'],
        'recipe' => ['recipes', 'enterprise'],
        'recipe_version' => ['recipe_versions', 'enterprise'],
        'ingredient' => ['inventory_items', 'enterprise'],
        'room' => ['dining_rooms', 'branch_writer', 'branch_id'],
        'table' => ['dining_tables', 'branch_writer', 'branch_id'],
        'attention' => ['dining_sessions', 'branch_writer', 'branch_id'],
        'order' => ['orders', 'branch_writer', 'branch_id', 'public_id'],
        'order_line' => ['order_items', 'branch_writer', ['orders', 'order_id']],
        'order_change' => ['order_item_changes', 'branch_writer', ['orders', 'order_id']],
        'kitchen_ticket' => ['kitchen_tickets', 'branch_writer', 'branch_id'],
        'kitchen_line' => ['kitchen_ticket_lines', 'branch_writer', ['orders', 'order_id']],
        'sale' => ['sales', 'branch_writer', 'branch_id'],
        'sale_account' => ['sale_accounts', 'branch_writer', ['sales', 'sale_id']],
        'payment' => ['payments', 'branch_writer', 'branch_id'],
        'refund' => ['sale_refunds', 'branch_writer', 'branch_id'],
        'cash_register' => ['cash_registers', 'branch_writer', 'branch_id'],
        'cash_session' => ['cash_sessions', 'branch_writer', 'branch_id'],
        'cash_movement' => ['cash_movements', 'branch_writer', ['cash_sessions', 'cash_session_id']],
        'inventory_movement' => ['inventory_movements', 'branch_writer', 'branch_id'],
        'consumption' => ['inventory_consumptions', 'branch_writer', 'branch_id'],
        'consumption_entry' => ['inventory_consumption_entries', 'branch_writer', 'branch_id'],
        'lot_receipt' => ['inventory_lot_receipts', 'branch_writer', 'branch_id'],
        'purchase' => ['purchase_orders', 'branch_writer', 'branch_id'],
        'purchase_line' => ['purchase_order_lines', 'branch_writer', 'branch_id'],
        'purchase_receipt' => ['purchase_receipts', 'branch_writer', 'branch_id'],
        'supplier' => ['suppliers', 'enterprise'],
        'supplier_payable' => ['supplier_payables', 'branch_writer', 'branch_id'],
        'supplier_payment' => ['supplier_payments', 'branch_writer', 'branch_id'],
        'supplier_recovery' => ['supplier_recoveries', 'branch_writer', 'branch_id'],
        'customer' => ['customers', 'branch_writer', 'branch_id'],
        'customer_address' => ['customer_addresses', 'branch_writer', 'branch_id'],
        'reservation' => ['dining_reservations', 'branch_writer', 'branch_id'],
        'delivery' => ['order_deliveries', 'branch_writer', 'branch_id'],
        'evidence' => ['payment_evidence', 'branch_writer', 'branch_id'],
        'capture' => ['payment_captures', 'branch_writer', 'branch_id', 'public_id'],
        'verification' => ['payment_verification_requests', 'branch_writer', 'branch_id', 'public_id'],
        'terminal_device' => ['pos_terminals', 'branch_writer', 'branch_id', 'public_id'],
        'capture_device' => ['payment_capture_devices', 'branch_writer', 'branch_id', 'public_id'],
        'studio_layout' => ['studio_layouts', 'enterprise', 'branch_id'],
        'studio_version' => ['studio_layout_versions', 'enterprise', ['studio_layouts', 'studio_layout_id']],
        'audit_event' => ['audit_logs', 'enterprise'],
    ];

    public static function definition(string $kind): array
    {
        return self::RESOURCES[$kind] ?? throw new LogicException('Tipo de recurso no autorizado.');
    }

    public static function source(string $kind, int $tenant, int $branch, string $id): object
    {
        [$table, $authority] = self::definition($kind);
        $row = DB::table($table)->where('id', $id)->where($kind === 'tenant' ? 'id' : 'tenant_id', $tenant)->first();
        if (! $row) {
            throw new LogicException('Recurso fuera de empresa o ausente.');
        }
        $scope = self::RESOURCES[$kind][2] ?? null;
        $actualBranch = $kind === 'branch' ? (int) $row->id : null;
        if (is_string($scope)) {
            $actualBranch = $row->{$scope} === null ? null : (int) $row->{$scope};
        } elseif (is_array($scope)) {
            $parent = DB::table($scope[0])->where('tenant_id', $tenant)->where('id', $row->{$scope[1]})->first();
            if (! $parent) {
                throw new LogicException('Procedencia referencial inconsistente.');
            }
            $actualBranch = $parent->branch_id === null ? null : (int) $parent->branch_id;
        }
        if (($actualBranch !== null && $actualBranch !== $branch) || ($kind === 'branch' && (string) $branch !== $id)) {
            throw new LogicException('Recurso fuera de sucursal.');
        }

        return (object) ['row' => $row, 'branch_id' => $actualBranch, 'authority' => $authority, 'existing_uuid' => isset(self::RESOURCES[$kind][3]) ? $row->{self::RESOURCES[$kind][3]} : null];
    }
}
