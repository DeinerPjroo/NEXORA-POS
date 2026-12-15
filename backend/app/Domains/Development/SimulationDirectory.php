<?php

namespace App\Domains\Development;

use App\Domains\Inventory\InventoryOperations;
use App\Domains\Orders\SaveCustomer;
use App\Domains\Purchasing\SaveSupplier;
use App\Models\User;
use LogicException;

/** Only domain commands, with append-only atomic receipts. No seeds or direct business inserts. */
final class SimulationDirectory
{
    private const INGREDIENTS = [
        'Harina de trigo|kg', 'Levadura|kg', 'Sal|kg', 'Azucar|kg', 'Aceite vegetal|l', 'Aceite de oliva|l',
        'Queso mozzarella|kg', 'Salsa de tomate|kg', 'Jamon|kg', 'Pollo|kg', 'Champinones|kg', 'Pepperoni|kg',
        'Salami|kg', 'Chorizo|kg', 'Anchoas|kg', 'Atun|kg', 'Bocadillo|kg', 'Tocineta|kg', 'Pina|kg', 'Salchicha ranchera|kg',
        'Tomate|kg', 'Cebolla|kg', 'Pimenton|kg', 'Ajo|kg', 'Aceitunas|kg', 'Oregano|kg', 'Albahaca|kg',
        'Carne molida|kg', 'Maiz tierno|kg', 'Pan hamburguesa|unit', 'Pan perro|unit', 'Pan sandwich|unit',
        'Carne hamburguesa|unit', 'Queso cheddar|kg', 'Lechuga|kg', 'Pepinillos|kg', 'Papa francesa|kg', 'Papa criolla|kg',
        'Salchicha suiza|kg', 'Salchicha tradicional|kg', 'Salsa rosada|l', 'Salsa tartara|l', 'Mayonesa|l', 'Mostaza|l',
        'Salsa BBQ|l', 'Lomo de cerdo|kg', 'Costilla de cerdo|kg', 'Chicharron|kg', 'Churrasco|kg', 'Punta gorda|kg',
        'Carne de res|kg', 'Pechuga de pollo|kg', 'Alitas de pollo|kg', 'Pasta lasana|kg', 'Salsa bechamel|l',
        'Leche|l', 'Helado vainilla|kg', 'Helado chocolate|kg', 'Helado fresa|kg', 'Fresa|kg', 'Maracuya|kg',
        'Limon|kg', 'Corozo|kg', 'Zanahoria|kg', 'Mango|kg', 'Banano|kg', 'Crema de leche|l', 'Yogurt|l',
        'Chocolate|kg', 'Cafe|kg', 'Milo|kg', 'Brownie|unit', 'Vaso para llevar|unit', 'Caja pizza|unit', 'Bolsa domicilio|unit', 'Coca Cola 1.5 L|unit', 'Gaseosa 400 ml|unit', 'Kola Roman 1.5 L|unit', 'Soda|unit', 'Cerveza Aguila|unit', 'Club Colombia|unit', 'Coronita|unit', 'Heineken|unit', 'Smirnoff|unit', 'Like|unit', 'Crema de coco|l', 'Hielo|kg', 'Agua potable|l', 'Nuggets|kg', 'Pan shawarma|unit',
    ];

    public function prepare(User $actor, int $customers = 500, int $ingredients = 75, int $suppliers = 12): array
    {
        $scope = HistoricalSimulation::metadata() ?? throw new LogicException('Falta contexto historico.');
        if ($customers < 0 || $customers > 650 || $ingredients < 0 || $ingredients > count(self::INGREDIENTS) || $suppliers < 0 || $suppliers > 15) {
            throw new LogicException('Volumen del directorio fuera del alcance autorizado.');
        }
        $journal = app(SimulationJournal::class);
        $result = ['customers' => [], 'inventory_items' => [], 'suppliers' => []];
        $prefix = strtoupper(substr(hash('sha256', $scope['batch']), 0, 8));
        for ($i = 1; $i <= $customers; $i++) {
            $data = ['branch_id' => $scope['branch_id'], 'name' => 'SIMULADO Cliente '.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                // Deliberately non-dialable synthetic contact; no real person's phone number.
                'phone' => '000'.str_pad((string) $i, 7, '0', STR_PAD_LEFT), 'is_active' => true];
            $result['customers'][] = $journal->step('customer.'.$i, $data, fn ($key, $payload) => app(SaveCustomer::class)->execute($actor, [...$payload, 'idempotency_key' => $key]))->id;
        }
        for ($i = 0; $i < $ingredients; $i++) {
            [$name, $unit] = explode('|', self::INGREDIENTS[$i]);
            $data = ['name' => $name.' (SIMULADO)', 'code' => 'SIM-'.$prefix.'-'.($i + 1), 'unit' => $unit];
            $result['inventory_items'][] = $journal->step('ingredient.'.($i + 1), $data, fn ($key, $payload) => app(InventoryOperations::class)->create($actor, [...$payload, 'idempotency_key' => $key]))->id;
        }
        for ($i = 1; $i <= $suppliers; $i++) {
            $data = ['revision' => 0, 'code' => 'SIM-'.$prefix.'-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'name' => 'SIMULADO Proveedor '.$i,
                'email' => 'supplier-'.$i.'-'.$prefix.'@example.test', 'is_active' => true, 'notes' => 'Datos sinteticos; sin contactos ni obligaciones reales.', 'reason' => 'Simulacion historica autorizada'];
            $result['suppliers'][] = $journal->step('supplier.'.$i, $data, fn ($key, $payload) => app(SaveSupplier::class)->execute($actor, [...$payload, 'idempotency_key' => $key]))->id;
        }

        return $result;
    }
}
