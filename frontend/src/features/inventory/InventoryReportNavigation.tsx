import { NavLink } from 'react-router-dom'
import { useCan } from '../auth/SessionProvider'
export function InventoryReportNavigation() {
  const can = useCan()
  return (
    <nav className="catalog-toolbar" aria-label="Reportes de inventario">
      <NavLink className="button" to="/admin/inventario/reportes">
        Existencias actuales
      </NavLink>
      <NavLink className="button" to="/admin/inventario/movimientos">
        Movimientos y kardex consolidado
      </NavLink>
      <NavLink className="button" to="/admin/inventario/lotes">
        Lotes y vencimientos
      </NavLink>
      {can('recipes.view') && can('inventory.view') && (
        <NavLink className="button" to="/admin/recetas/reporte-consumos">
          Consumos, mermas y recuperaciones
        </NavLink>
      )}
    </nav>
  )
}
