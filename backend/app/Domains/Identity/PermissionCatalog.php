<?php

namespace App\Domains\Identity;

use App\Models\Permission;

final class PermissionCatalog
{
    public const ALL = [
        'coupons.redeem' => ['Aplicar cupones al cobro', 'Clientes y cupones'],
        'coupons.view' => ['Consultar cupones', 'Clientes y cupones'],
        'coupons.manage' => ['Gestionar cupones', 'Clientes y cupones'],
        'loyalty.redeem' => ['Canjear puntos en cobro', 'Clientes y fidelizacion'],
        'memberships.view' => ['Consultar membresias de clientes', 'Clientes y membresias'],
        'memberships.manage' => ['Gestionar programas y membresias', 'Clientes y membresias'],
        'loyalty.view' => ['Consultar reglas de fidelizacion', 'Clientes y fidelizacion'],
        'loyalty.manage' => ['Configurar reglas prospectivas de puntos', 'Clientes y fidelizacion'],
        'commissions.view' => ['Consultar reglas de comisiones', 'Empleados y comisiones'],
        'commissions.manage' => ['Configurar reglas prospectivas de comisiones', 'Empleados y comisiones'],
        'attendance.view' => ['Consultar marcas de asistencia de empleados', 'Empleados y asistencia'],
        'attendance.manage' => ['Confirmar entradas y salidas reales de empleados', 'Empleados y asistencia'],
        'shifts.view' => ['Consultar turnos programados de empleados', 'Empleados y turnos'],
        'shifts.manage' => ['Programar y cancelar turnos de empleados', 'Empleados y turnos'],
        'payables.recover' => ['Registrar recuperacion real de pagos a proveedores', 'Proveedores y compras'],
        'payables.adjust' => ['Reducir deuda con notas documentadas de proveedores', 'Proveedores y compras'],
        'payables.pay' => ['Registrar abonos y pagos a proveedores', 'Proveedores y compras'],
        'payables.view' => ['Consultar cuentas por pagar a proveedores', 'Proveedores y compras'],
        'payables.manage' => ['Registrar deuda documentada de proveedores', 'Proveedores y compras'],
        'purchases.receive' => ['Registrar recepciones fisicas de compras', 'Proveedores y compras'],
        'purchases.cancel' => ['Anular ordenes de compra sin operaciones posteriores', 'Proveedores y compras'],
        'purchases.view' => ['Consultar ordenes de compra', 'Proveedores y compras'],
        'purchases.manage' => ['Registrar ordenes de compra', 'Proveedores y compras'],
        'suppliers.view' => ['Consultar proveedores', 'Proveedores y compras'],
        'suppliers.manage' => ['Administrar proveedores', 'Proveedores y compras'],
        'recipes.view' => ['Consultar recetas y versiones', 'Recetas y costos'],
        'recipes.manage' => ['Crear y versionar recetas', 'Recetas y costos'],
        'inventory.view' => ['Consultar inventario y kardex', 'Inventario'],
        'inventory.manage' => ['Registrar insumos y movimientos de inventario', 'Inventario'],
        'deliveries.configure' => ['Configurar tarifas y zonas de domicilio', 'Domicilios'],
        'deliveries.override_fee' => ['Ajustar tarifa de domicilio con motivo', 'Domicilios'],
        'customers.view' => ['Consultar clientes y direcciones', 'Clientes'],
        'customers.manage' => ['Gestionar clientes y direcciones', 'Clientes'],
        'deliveries.operate' => ['Operar entregas a domicilio', 'Domicilios'],
        'kitchen.view' => ['Consultar estaciones de cocina', 'Cocina'],
        'kitchen.manage' => ['Configurar estaciones de cocina', 'Cocina'],
        'kitchen.operate' => ['Operar comandas de cocina', 'Cocina'],
        'dining.view' => ['Consultar salones y mesas', 'Salones y mesas'],
        'dining.manage' => ['Configurar salones y mesas', 'Salones y mesas'],
        'dining.operate' => ['Operar mesas y atenciones', 'Salones y mesas'],
        'dining.reserve' => ['Administrar reservas de mesas', 'Salones y mesas'],
        'dashboard.view' => ['Ver resumen', 'Espacio de trabajo'],
        'branches.view' => ['Consultar sucursales', 'Sucursales'],
        'branches.manage' => ['Administrar sucursales', 'Sucursales'],
        'team.view' => ['Consultar equipo', 'Equipo'],
        'team.manage' => ['Registrar y administrar empleados', 'Equipo'],
        'team.credentials' => ['Restablecer credenciales y revocar sesiones', 'Equipo'],
        'roles.view' => ['Consultar roles', 'Equipo'],
        'roles.manage' => ['Administrar roles', 'Equipo'],
        'settings.view' => ['Consultar configuración', 'Configuración'],
        'settings.manage' => ['Editar empresa', 'Configuración'],
        'studio.view' => ['Ver identidad visual', 'Nexora Studio'],
        'studio.edit' => ['Editar diseños de Terminal', 'Nexora Studio'],
        'studio.publish' => ['Publicar diseños de Terminal', 'Nexora Studio'],
        'studio.manage' => ['Publicar identidad visual', 'Nexora Studio'],
        'audit.view' => ['Consultar actividad', 'Seguridad'],
        'catalog.view' => ['Consultar catálogo', 'Catálogo'],
        'catalog.manage' => ['Administrar catálogo', 'Catálogo'],
        'catalog.costs' => ['Consultar y editar costos del catálogo', 'Catálogo'],
        'cash.view' => ['Consultar caja', 'Caja'],
        'cash.manage' => ['Administrar y abrir/cerrar caja', 'Caja'],
        'cash.movements' => ['Registrar movimientos manuales', 'Caja'],
        'orders.view' => ['Consultar pedidos', 'Pedidos'],
        'orders.manage' => ['Crear y preparar pedidos', 'Pedidos'],
        'orders.cancel' => ['Cancelar pedidos', 'Pedidos'],
        'sales.view' => ['Consultar ventas y recibos', 'Ventas'],
        'payments.evidence.upload' => ['Cargar comprobantes privados', 'Pagos'],
        'payments.evidence.view' => ['Consultar comprobantes privados', 'Pagos'],
        'payments.instruments.view' => ['Consultar cuentas receptoras y datafonos', 'Pagos'],
        'payments.instruments.manage' => ['Configurar cuentas receptoras y datafonos', 'Pagos'],
        'sales.collect' => ['Cobrar pedidos en efectivo', 'Ventas'],
        'sales.configure' => ['Configurar cálculo de ventas', 'Ventas'],
        'sales.discount' => ['Aplicar descuentos', 'Ventas'],
        'sales.refund' => ['Registrar devoluciones parciales y totales', 'Ventas'],
        'sales.tips' => ['Registrar propinas voluntarias', 'Ventas'],
        'sales.reconcile' => ['Revisar pagos no efectivos manualmente', 'Ventas'],
    ];

    public static function seed(): void
    {
        foreach (self::ALL as $key => [$name, $group]) {
            Permission::updateOrCreate(['key' => $key], ['name' => $name, 'group' => $group]);
        }
    }
}
