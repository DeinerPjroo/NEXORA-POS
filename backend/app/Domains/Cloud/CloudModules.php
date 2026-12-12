<?php

namespace App\Domains\Cloud;

final class CloudModules
{
    // Closed commercial registry shared by plan terms and entitlement checks; never grants user permissions.
    public const AVAILABLE = [
        'pos' => 'Terminal POS', 'dining' => 'Mesas y salones', 'cash' => 'Caja', 'pickup' => 'Para llevar', 'kitchen' => 'Nexora Kitchen', 'deliveries' => 'Nexora Domicilios', 'reservations' => 'Reservas', 'inventory' => 'Inventario', 'recipes' => 'Recetas y subrecetas', 'costs' => 'Costos de produccion', 'purchasing' => 'Compras y proveedores', 'payables' => 'Cuentas por pagar', 'employees' => 'Empleados', 'attendance' => 'Turnos y asistencia', 'commissions' => 'Comisiones', 'customers' => 'Clientes', 'loyalty' => 'Fidelizacion', 'memberships' => 'Membresias', 'coupons' => 'Cupones', 'analytics' => 'Nexora Analytics', 'studio' => 'Nexora Studio', 'multi_branch' => 'Multiples sucursales'];
}
