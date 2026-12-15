<?php

namespace App\Domains\Development;

use App\Domains\Cash\CashOperations;
use App\Domains\Customers\SaveCoupon;
use App\Domains\Customers\SaveLoyaltyPolicy;
use App\Domains\Dining\DiningOccupancy;
use App\Domains\Dining\SaveReservation;
use App\Domains\Employees\PlanEmployeeShift;
use App\Domains\Employees\RecordEmployeeAttendance;
use App\Domains\Employees\SaveCommissionPolicy;
use App\Domains\Identity\Audit;
use App\Domains\Identity\ManageEmployee;
use App\Domains\Inventory\InventoryCosts;
use App\Domains\Inventory\RecipeRequirements;
use App\Domains\Inventory\ResolveConsumption;
use App\Domains\Inventory\SaveConsumptionPolicy;
use App\Domains\Inventory\SaveRecipe;
use App\Domains\Kitchen\KitchenWorkflow;
use App\Domains\Orders\CourierCollections;
use App\Domains\Orders\CreateOrder;
use App\Domains\Orders\DeliveryWorkflow;
use App\Domains\Orders\OrderPlan;
use App\Domains\Orders\TransferCourierCash;
use App\Domains\Purchasing\CreatePurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderPlan;
use App\Domains\Purchasing\ReceivePurchaseOrder;
use App\Domains\Purchasing\RecordSupplierPayment;
use App\Domains\Purchasing\RegisterSupplierPayable;
use App\Domains\Purchasing\SupplierPayableBalance;
use App\Domains\Sales\AddPayments;
use App\Domains\Sales\CollectCash;
use App\Domains\Sales\PartialRefund;
use App\Domains\Sales\PaymentBalance;
use App\Domains\Sales\PaymentEvidenceService;
use App\Domains\Sales\PaymentMethodPolicy;
use App\Domains\Sales\PaymentVerificationService;
use App\Domains\Sales\PrepareSaleQuote;
use App\Domains\Sales\ReviewPayment;
use App\Domains\Sales\SaleBalance;
use App\Domains\Tenancy\BranchAccess;
use App\Http\Controllers\RoleController;
use App\Http\Requests\RoleRequest;
use App\Models\AuditLog;
use App\Models\CashRegister;
use App\Models\CashSession;
use App\Models\CommissionPolicy;
use App\Models\Coupon;
use App\Models\CouponUse;
use App\Models\CourierCashAccount;
use App\Models\CourierCollection;
use App\Models\Customer;
use App\Models\DiningSession;
use App\Models\DiningSessionTable;
use App\Models\DiningTable;
use App\Models\EmployeeAttendance;
use App\Models\InventoryConsumption;
use App\Models\InventoryConsumptionEntry;
use App\Models\InventoryConsumptionPolicy;
use App\Models\InventoryItem;
use App\Models\InventoryItemCost;
use App\Models\KitchenTicket;
use App\Models\LoyaltyPolicy;
use App\Models\OrderDelivery;
use App\Models\PaymentInstrument;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Recipe;
use App\Models\RecipeVersion;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalesSetting;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable as Clock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Ramsey\Uuid\Uuid;

final class RestaurantSimulationEngine
{
    private User $owner;

    private array $plan;

    private array $directory;

    private array $crew = [];

    private array $pool = [];

    private array $tables = [];

    private string $tz;

    private int $branch;

    private int $index = 0;

    private array $requirementsCache = [];

    private string $reason = 'SIMULADO: jornada historica de desarrollo, sin transacciones externas.';

    private function job(string $name, array $payload, callable $operation): Model
    {
        return app(SimulationJournal::class)->step($name, $payload, $operation);
    }

    private function key(string $root, string $suffix): string
    {
        return Uuid::uuid5($root, $suffix)->toString();
    }

    private function time(string $date, string $hour): Clock
    {
        return Clock::parse($date.' '.$hour, $this->tz);
    }

    private function at(Clock $at, callable $call): mixed
    {
        return HistoricalSimulation::at($at, $call);
    }

    private function as(User $user, callable $call): mixed
    {
        $old = Auth::user();
        Auth::setUser($user);
        try {
            return app(BranchAccess::class)->run($user, $call);
        } finally {
            Auth::setUser($old);
        }
    }

    public function execute(User $owner, array $plan, int $maximumDays = 31, ?callable $progress = null): array
    {
        $this->owner = $owner;
        $this->plan = $plan;
        $this->branch = $plan['configuration']['branch_id'];
        $this->tz = $plan['configuration']['timezone'];
        $start = $this->time($plan['configuration']['from'], '08:00');

        return app(HistoricalSimulation::class)->run($owner, $plan, $start, function () use ($plan, $maximumDays, $progress) {
            $this->prepare();
            $this->reviewer();
            foreach ($plan['days'] as $d => $day) {
                if ($d >= $maximumDays) {
                    break;
                }
                $this->day($day, $d);
                if ($progress) {
                    $progress($day['date'], $this->index);
                }
            }

            return app(SimulationIntegrity::class)->inspect($plan['configuration']['batch']);
        });
    }

    private function prepare(): void
    {
        $saved = AuditLog::where('action', 'simulation.setup')->where('metadata->plan_hash', $this->plan['plan_hash'])->first();
        if ($saved) {
            $m = $saved->metadata;
            $this->directory = $m['directory'];
            $this->pool = $m['pool'];
            $this->tables = $m['tables'];
            foreach ($m['crew'] as $role => $ids) {
                $this->crew[$role] = User::where('tenant_id', 1)->whereIn('id', $ids)->orderBy('id')->get()->all();
            }

            return;
        }
        $this->directory = DB::transaction(fn () => app(SimulationDirectory::class)->prepare($this->owner, 500, 90, 12));
        $roleNames = ['Mesero', 'Mesero', 'Mesero', 'Mesero', 'Mesero', 'Cajero', 'Cajero', 'Cajero', 'Cocinero', 'Cocinero', 'Cocinero', 'Repartidor', 'Repartidor', 'Supervisor', 'Administrador', 'Encargado de inventario'];
        foreach ($roleNames as $i => $roleName) {
            $role = Role::where('name', $roleName)->firstOrFail();
            $employee = $this->job('staff.'.$i, ['role' => $role->id], function ($key) use ($i, $role) {
                return app(ManageEmployee::class)->execute($this->owner, ['idempotency_key' => $key, 'name' => 'SIMULADO '.$role->name.' '.($i + 1), 'email' => 'sim-'.substr($this->plan['plan_hash'], 0, 8).'-'.$i.'@example.test', 'password' => bin2hex(random_bytes(24)), 'pin' => null, 'role_id' => $role->id, 'branch_ids' => [$this->branch], 'is_active' => true]);
            });
            $this->crew[$roleName][] = $employee->fresh();
        }
        $register = $this->job('register', [], fn ($key) => app(CashOperations::class)->createRegister($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'name' => 'SIMULADO Caja mensual', 'code' => 'SIM-'.substr($this->plan['plan_hash'], 0, 8)]));
        $this->directory['register'] = $register->id;
        // Freeze the eligible original table list in the batch. Existing open services are excluded.
        $manifest = AuditLog::where('action', 'simulation.tables')->where('metadata->batch', $this->plan['configuration']['batch'])->first();
        if ($manifest) {
            $this->tables = $manifest->metadata['ids'];
        } else {
            $this->tables = DiningTable::where('branch_id', $this->branch)->where('is_active', true)->whereNotIn('id', DiningSessionTable::whereNull('released_at')->select('dining_table_id'))->orderBy('id')->pluck('id')->all();
            if (count($this->tables) < 8) {
                throw new LogicException('No hay suficientes mesas libres sin intervenir atenciones existentes.');
            }
            Audit::record('simulation.tables', $this->reason, $this->owner, ['batch' => $this->plan['configuration']['batch'], 'ids' => $this->tables]);
        }
        $this->job('commission.policy', [], fn ($key) => app(SaveCommissionPolicy::class)->execute($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'revision' => CommissionPolicy::where('branch_id', $this->branch)->max('revision') ?? 0, 'currency' => 'COP', 'expected_timezone' => $this->tz, 'is_enabled' => true, 'percentage' => '2', 'attribution' => 'initial_waiter', 'reason' => $this->reason]));
        $this->job('loyalty.policy', [], fn ($key) => app(SaveLoyaltyPolicy::class)->execute($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'revision' => LoyaltyPolicy::where('branch_id', $this->branch)->max('revision') ?? 0, 'currency' => 'COP', 'expected_timezone' => $this->tz, 'is_enabled' => true, 'step_amount' => '10000', 'points_per_step' => 1, 'redemption_enabled' => false, 'reason' => $this->reason]));
        $coupon = $this->job('coupon', [], fn ($key) => app(SaveCoupon::class)->execute($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'expected_currency' => 'COP', 'expected_timezone' => $this->tz, 'code' => 'SIM'.substr($this->plan['plan_hash'], 0, 8), 'name' => 'SIMULADO descuento mensual', 'discount_amount' => '2000', 'minimum_subtotal' => '20000', 'maximum_uses' => 200, 'starts_on' => $this->plan['configuration']['from'], 'ends_on' => $this->plan['configuration']['to'], 'channels' => ['dine_in', 'takeaway', 'delivery'], 'is_active' => true, 'reason' => $this->reason]));
        $this->directory['coupon'] = $coupon->id;
        DB::transaction(fn () => $this->recipes());
        $this->job('consumption.policy', [], fn ($key) => app(SaveConsumptionPolicy::class)->save($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'revision' => InventoryConsumptionPolicy::where('branch_id', $this->branch)->value('revision') ?? 0, 'is_enabled' => true, 'allow_unassigned' => false, 'allow_fefo' => true, 'consume_without_kitchen' => false, 'dispatch_stock_check' => 'block', 'reason' => $this->reason]));
        Audit::record('simulation.setup', $this->reason, $this->owner, ['plan_hash' => $this->plan['plan_hash'], 'directory' => $this->directory, 'pool' => $this->pool, 'tables' => $this->tables, 'crew' => array_map(fn ($users) => array_map(fn ($u) => $u->id, $users), $this->crew)]);
    }

    private function reviewer(): void
    {
        $file = base_path('../.runtime/sim-review-'.DB::getDatabaseName().'.private.json');
        if (is_file($file)) {
            $credentials = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        } else {
            $credentials = ['email' => 'sim-review-'.substr($this->plan['plan_hash'], 0, 8).'@example.test', 'password' => bin2hex(random_bytes(24))];
            file_put_contents($file, json_encode($credentials, JSON_THROW_ON_ERROR));
            chmod($file, 0600);
        }
        $role = $this->job('review.role', [], function () {
            $permissions = Permission::all()->pluck('key')->filter(fn ($key) => str_ends_with($key, '.view') || str_ends_with($key, '.export') || in_array($key, ['catalog.costs', 'orders.manage', 'dining.operate'], true))->values()->all();
            $request = RoleRequest::create('/api/v1/roles', 'POST', ['name' => 'SIMULADO Supervisor de verificacion', 'permissions' => $permissions]);
            $request->setUserResolver(fn () => $this->owner);
            $request->setContainer(app());
            $request->setRedirector(app('redirect'));
            $request->validateResolved();

            return app(RoleController::class)->store($request)->getOriginalContent();
        });
        $this->job('review.role.scope-v3', ['role_id' => $role->id], function () use ($role) {
            $role = $role->fresh('permissions');
            if ($role->permissions->contains('key', 'dining.reserve') && $role->permissions->contains('key', 'roles.view') && $role->permissions->contains('key', 'sales.collect')) {
                return $role;
            }
            $permissions = $role->permissions->pluck('key')->push('dining.reserve')->push('roles.view')->push('sales.collect')->unique()->values()->all();
            $request = RoleRequest::create('/api/v1/roles/'.$role->id, 'PUT', ['revision' => $role->revision, 'name' => $role->name, 'permissions' => $permissions]);
            $route = new Route('PUT', 'api/v1/roles/{role}', fn () => null);
            $route->bind($request);
            $route->setParameter('role', $role);
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => $this->owner);
            $request->setContainer(app());
            $request->setRedirector(app('redirect'));
            $request->validateResolved();

            return app(RoleController::class)->update($request, $role);
        });
        $this->job('review.user', ['role_id' => $role->id, 'email' => $credentials['email']], fn ($key) => app(ManageEmployee::class)->execute($this->owner, ['idempotency_key' => $key, 'name' => 'SIMULADO Supervisor de verificacion', 'email' => $credentials['email'], 'password' => $credentials['password'], 'role_id' => $role->id, 'branch_ids' => [$this->branch], 'is_active' => true]));
    }

    private function recipes(): void
    {
        $items = InventoryItem::whereIn('id', $this->directory['inventory_items'])->orderBy('id')->get()->values();
        $ingredient = fn (int $i, string $q) => ['inventory_item_id' => $items[$i]->id, 'quantity' => $q, 'unit' => $items[$i]->unit];
        $subs = [];
        foreach ([['Masa pizza', [$ingredient(0, '1'), $ingredient(1, '0.015'), $ingredient(2, '0.015'), $ingredient(4, '0.025')]], ['Salsa pizza', [$ingredient(7, '0.9'), $ingredient(25, '0.01'), $ingredient(23, '0.01')]], ['Salsa hamburguesa', [$ingredient(40, '0.5'), $ingredient(42, '0.5')]], ['Base heladeria', [$ingredient(55, '0.5'), $ingredient(56, '0.5')]], ['Base vegetales', [$ingredient(20, '0.5'), $ingredient(21, '0.3'), $ingredient(22, '0.2')]]] as $i => [$name,$lines]) {
            $subs[$i] = $this->job('subrecipe.'.$i, [], fn ($key) => app(SaveRecipe::class)->execute($this->owner, ['idempotency_key' => $key, 'revision' => 0, 'kind' => 'virtual', 'name' => 'SIMULADO '.$name, 'description' => $this->reason, 'yield_quantity' => '1', 'yield_unit' => $i === 2 ? 'l' : 'kg', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => $this->reason, 'ingredients' => $lines, 'components' => []]));
        }
        $products = Product::with('variants', 'modifierGroups.options')->where('is_active', true)->where('kind', 'regular')->orderBy('id')->get();
        foreach ($products as $product) {
            $variants = $product->variants->count() ? $product->variants->where('is_active', true)->where('is_available', true) : collect([null]);
            foreach ($variants as $variant) {
                if (count($this->pool) >= 145) {
                    break;
                }
                if (bccomp($variant?->sale_price ?? $product->sale_price, '0', 4) <= 0) {
                    continue;
                }
                $name = Str::ascii(mb_strtolower($product->name));
                $components = [];
                if (str_contains($name, 'pizza')) {
                    $factor = $variant && preg_match('/xl|familiar/i', $variant->name) ? '2' : ($variant && preg_match('/\bL\b|grande/i', $variant->name) ? '1.4' : '1');
                    $lines = [$ingredient(6, bcmul('0.16', $factor, 4)), $ingredient(str_contains($name, 'pollo') ? 9 : (str_contains($name, 'pepper') ? 11 : (str_contains($name, 'champ') ? 10 : (str_contains($name, 'choriz') ? 13 : 8))), bcmul('0.06', $factor, 4))];
                    $components = [['subrecipe_version_id' => $subs[0]->id, 'quantity' => bcmul('0.3', $factor, 4), 'unit' => 'kg'], ['subrecipe_version_id' => $subs[1]->id, 'quantity' => bcmul('0.08', $factor, 4), 'unit' => 'kg']];
                } elseif (preg_match('/hamburg|sandwich|perro/', $name)) {
                    $lines = [$ingredient(str_contains($name, 'perro') ? 30 : 29, '1'), $ingredient(32, '1'), $ingredient(33, '0.035'), $ingredient(34, '0.03')];
                    $components = [['subrecipe_version_id' => $subs[2]->id, 'quantity' => '0.025', 'unit' => 'l']];
                } elseif (preg_match('/jugo|graniz|frapp|limonada/', $name)) {
                    $fruit = str_contains($name, 'fresa') ? 59 : (str_contains($name, 'marac') ? 60 : (str_contains($name, 'zanahoria') ? 63 : 61));
                    $lines = [$ingredient($fruit, '0.18'), $ingredient(3, '0.025'), $ingredient(72, '1')];
                } elseif (preg_match('/helad|brownie|split|capu|cholad|ensalada.*frut|maltead|payas/', $name)) {
                    $lines = [$ingredient(65, '0.1'), $ingredient(68, '0.025')];
                    $components = [['subrecipe_version_id' => $subs[3]->id, 'quantity' => '0.25', 'unit' => 'kg']];
                } elseif (preg_match('/salchi|picada|papas|choripapa|mazorca|carne|pollo|pechuga|churrasco|costill|pincho|chicharr/', $name)) {
                    $lines = [$ingredient(36, '0.25'), $ingredient(38, '0.15'), $ingredient(6, '0.05')];
                    $components = [['subrecipe_version_id' => $subs[4]->id, 'quantity' => '0.05', 'unit' => 'kg']];
                } elseif (preg_match('/coca|gaseosa|kola|soda|aguila|club|coron|heineken|smirnoff|like/', $name)) {
                    $n = str_contains($name, 'coca') ? 75 : (str_contains($name, 'gaseosa') ? 76 : (str_contains($name, 'kola') ? 77 : (str_contains($name, 'soda') ? 78 : (str_contains($name, 'aguila') ? 79 : (str_contains($name, 'club') ? 80 : (str_contains($name, 'coron') ? 81 : (str_contains($name, 'heineken') ? 82 : (str_contains($name, 'smirnoff') ? 83 : 84))))))));
                    $lines = [$ingredient($n, '1')];
                } else {
                    $lines = [$ingredient(55, '0.2'), $ingredient(3, '0.02'), $ingredient(72, '1')];
                }
                $selections = [];
                $modifierRules = [];
                foreach ($product->modifierGroups->where('is_active', true) as $group) {
                    $active = $group->options->where('is_active', true)->sortBy('id');
                    if ($group->min_select > 0) {
                        $selections[] = ['group_id' => $group->id, 'option_ids' => $active->take($group->min_select)->pluck('id')->all()];
                    }
                    foreach ($active as $option) {
                        $label = Str::ascii(mb_strtolower($option->name));
                        $map = ['jamon' => 8, 'pollo' => 9, 'champ' => 10, 'pepper' => 11, 'salami' => 12, 'choriz' => 13, 'anchoa' => 14, 'atun' => 15, 'bocadillo' => 16, 'tocineta' => 17, 'pina' => 18, 'ranch' => 19, 'tomate' => 20];
                        $index = null;
                        foreach ($map as $word => $n) {
                            if (str_contains($label, $word)) {
                                $index = $n;
                                break;
                            }
                        }$modifierRules[] = ['modifier_option_id' => $option->id, 'mode' => $index === null ? 'none' : 'effects', 'effects' => $index === null ? [] : [['inventory_item_id' => $items[$index]->id, 'direction' => 'add', 'quantity' => '0.05', 'unit' => $items[$index]->unit]]];
                    }
                }
                $version = $this->job('recipe.'.$product->id.'.'.($variant?->id ?? 0), [], function ($key) use ($product, $variant, $lines, $components, $modifierRules) {
                    $old = Recipe::where('product_id', $product->id)->where('variant_id', $variant?->id)->first();
                    if ($old) {
                        return $old->current;
                    }

                    return app(SaveRecipe::class)->execute($this->owner, ['idempotency_key' => $key, 'revision' => 0, 'kind' => 'product', 'product_id' => $product->id, 'product_revision' => $product->fresh()->revision, 'variant_id' => $variant?->id, 'name' => 'SIMULADO '.$product->name.' '.($variant?->name ?? ''), 'description' => $this->reason, 'yield_quantity' => '1', 'yield_unit' => 'unit', 'portions' => 1, 'waste_percent' => '0', 'is_active' => true, 'reason' => $this->reason, 'ingredients' => $lines, 'components' => $components, 'modifier_rules' => $modifierRules]);
                });
                $this->pool[] = ['product_id' => $product->id, 'variant_id' => $variant?->id, 'recipe_version_id' => $version->id, 'modifiers' => $selections];
            }
        }
        if (! $this->pool) {
            throw new LogicException('No hay catalogo vendible con recetas.');
        }
        foreach (InventoryItem::whereIn('id', $this->directory['inventory_items'])->get() as $i => $item) {
            $this->job('cost.'.$item->id, [], fn ($key) => app(InventoryCosts::class)->save($this->owner, $item, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'revision' => 0, 'currency' => 'COP', 'expected_timezone' => $this->tz, 'effective_on' => $this->plan['configuration']['from'], 'unit_cost' => $item->unit === 'unit' ? '700' : (string) (3000 + ($i % 12) * 900), 'source' => 'Cotizacion SIMULADA de desarrollo', 'reason' => $this->reason]));
        }
    }

    private function template(int $index, string $channel): array
    {
        $offset = hexdec(substr(hash('sha256', $this->plan['configuration']['seed'].':'.$index), 0, 6));
        $a = $this->pool[$offset % count($this->pool)];
        $b = $this->pool[($offset + 37) % count($this->pool)];

        return ['channel' => $channel, 'items' => [...[$a + ['quantity' => 1 + ($index % 5 === 0 ? 1 : 0)]], ...($a['product_id'] === $b['product_id'] && $a['variant_id'] === $b['variant_id'] ? [] : [$b + ['quantity' => 1]])]];
    }

    private function day(array $day, int $number): void
    {
        $date = $day['date'];
        $completedKey = Uuid::uuid5(Uuid::NAMESPACE_URL, 'nexora-simulation:'.$this->plan['configuration']['batch'].':cash.close.'.$date)->toString();
        $checkpoint = AuditLog::where('simulation_step_key', $completedKey)->first();
        if ($checkpoint && hash_equals($checkpoint->metadata['simulation']['plan_hash'], $this->plan['plan_hash'])) {
            $closed = CashSession::findOrFail($checkpoint->metadata['resource_id']);
            if ($closed->status !== 'closed' || bccomp($closed->difference, '0', 4) !== 0) {
                throw new LogicException('Checkpoint de jornada no integro.');
            }
            $this->index += $day['orders'];

            return;
        }
        $jobs = [];
        foreach ($day['channels'] as $channel => $count) {
            for ($i = 0; $i < $count; $i++) {
                $jobs[] = $this->template(++$this->index, $channel) + ['index' => $this->index];
            }
        }
        $this->at($this->time($date, '09:00'), fn () => $this->purchases($jobs, $date));
        $this->at($this->time($date, '10:00'), function () use ($date) {
            foreach (array_merge(...array_values($this->crew)) as $employee) {
                $shift = $this->job('shift.'.$date.'.'.$employee->id, [], fn ($key) => app(PlanEmployeeShift::class)->create($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'employee_id' => $employee->id, 'employee_revision' => $employee->employee_revision, 'expected_timezone' => $this->tz, 'starts_at' => $this->time($date, '10:30')->format('Y-m-d\TH:i:sP'), 'ends_at' => $this->time($date, '23:30')->format('Y-m-d\TH:i:sP'), 'reason' => $this->reason]));
                $this->at($this->time($date, '10:30'), fn () => $this->job('entry.'.$date.'.'.$employee->id, [], fn ($key) => app(RecordEmployeeAttendance::class)->enter($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'employee_id' => $employee->id, 'employee_revision' => $employee->employee_revision, 'employee_shift_id' => $shift->id, 'shift_revision' => 1, 'expected_timezone' => $this->tz, 'confirmed_present' => true, 'reason' => $this->reason])));
            }
        });
        $cash = $this->at($this->time($date, '11:00'), fn () => $this->job('cash.open.'.$date, [], fn ($key) => app(CashOperations::class)->open($this->owner, CashRegister::findOrFail($this->directory['register']), ['idempotency_key' => $key, 'currency' => 'COP', 'opening_amount' => '300000'])));
        $this->at($this->time($date, '11:01'), fn () => $this->courierFunds($cash, $date, 'advance'));
        foreach ($jobs as $position => $job) {
            $at = $this->time($date, '11:30')->addSeconds((int) floor($position * 36000 / max(1, count($jobs))));
            $this->order($job, $cash, $at);
        }
        $this->at($this->time($date, '22:40'), fn () => $this->reservations($date));
        $this->at($this->time($date, '23:28'), fn () => $this->courierFunds($cash, $date, 'return'));
        $this->at($this->time($date, '23:30'), function () use ($date, $cash) {
            foreach (array_merge(...array_values($this->crew)) as $employee) {
                $entry = EmployeeAttendance::where('employee_id', $employee->id)->whereDate('started_at', $date)->first();
                if ($entry) {
                    $this->job('exit.'.$date.'.'.$employee->id, [], fn ($key) => app(RecordEmployeeAttendance::class)->leave($this->owner, $entry, ['idempotency_key' => $key, 'revision' => 1, 'confirmed_departure' => true, 'reason' => $this->reason]));
                }
            }
            $this->job('expense.'.$date, [], fn ($key) => app(CashOperations::class)->movement($this->owner, $cash->fresh(), ['idempotency_key' => $key, 'revision' => $cash->fresh()->revision, 'type' => 'expense', 'amount' => '20000', 'reason' => 'SIMULADO limpieza y servicio de jornada']));
            $this->job('cash.close.'.$date, [], fn ($key) => app(CashOperations::class)->close($this->owner, $cash->fresh(), ['idempotency_key' => $key, 'revision' => $cash->fresh()->revision, 'counted_amount' => $cash->fresh()->expected_amount, 'closing_note' => $this->reason]));
        });
    }

    private function courierFunds(CashSession $cash, string $date, string $kind): void
    {
        foreach ($this->crew['Repartidor'] as $courier) {
            $this->job('courier.'.$kind.'.'.$date.'.'.$courier->id, [], function ($key) use ($cash, $courier, $kind) {
                $account = CourierCashAccount::where('branch_id', $this->branch)->where('courier_id', $courier->id)->first();

                return app(TransferCourierCash::class)->execute($this->owner, $courier->id, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'cash_session_id' => $cash->id, 'cash_revision' => $cash->fresh()->revision, 'account_revision' => $account?->revision ?? 0, 'expected_balance' => $account?->balance ?? '0', 'kind' => $kind, 'amount' => $kind === 'advance' ? '20000' : $account->balance, 'confirmed_handover' => true, 'reason' => $this->reason]);
            });
        }
    }

    private function purchases(array $jobs, string $date): void
    {
        $requirements = [];
        foreach ($jobs as $job) {
            foreach ($job['items'] as $line) {
                $cacheKey = $line['recipe_version_id'].':'.$line['quantity'];
                $r = $this->requirementsCache[$cacheKey] ??= app(RecipeRequirements::class)->line(RecipeVersion::findOrFail($line['recipe_version_id']), $line['quantity'], collect($line['modifiers'] ?? [])->pluck('option_ids')->flatten()->all(), true);
                foreach ($r['ingredients'] as $item) {
                    $id = $item['inventory_item_id'];
                    $requirements[$id] = bcadd($requirements[$id] ?? '0', $item['quantity'], 4);
                }
            }
        }
        $buckets = array_chunk($requirements, (int) ceil(count($requirements) / 3), true);
        foreach ($buckets as $part => $quantities) {
            $receipt = $this->job('purchase.'.$date.'.'.$part, ['requirements' => $quantities], function ($key) use ($date, $part, $quantities) {
                $supplier = Supplier::findOrFail($this->directory['suppliers'][($part + (int) substr($date, -2)) % count($this->directory['suppliers'])]);
                $lines = [];
                foreach ($quantities as $id => $quantity) {
                    $item = InventoryItem::findOrFail($id);
                    $q = bcmul($quantity, '1.25', 4);
                    $q = $item->unit === 'unit' ? bcadd($q, '0.9999', 0) : bcadd($q, '0.1', 4);
                    $lines[] = ['inventory_item_id' => $id, 'quantity' => $q, 'unit_cost' => InventoryItemCost::where('inventory_item_id', $id)->value('unit_cost')];
                }
                $data = ['branch_id' => $this->branch, 'supplier_id' => $supplier->id, 'supplier_revision' => $supplier->revision, 'currency' => 'COP', 'items' => $lines, 'reference' => 'SIM-'.$date.'-'.$part, 'notes' => $this->reason, 'reason' => $this->reason];
                $quote = app(PurchaseOrderPlan::class)->build($this->owner, $data);
                $purchase = app(CreatePurchaseOrder::class)->execute($this->owner, [...$data, 'idempotency_key' => $this->key($key, 'purchase'), 'expected_base_total' => $quote['base_total']]);
                $receiver = app(ReceivePurchaseOrder::class);
                $context = $receiver->context($purchase);
                $rows = [];
                foreach ($context['lines'] as $line) {
                    $rows[] = ['purchase_order_line_id' => $line['id'], 'quantity' => $line['remaining_quantity'], 'expected_remaining' => $line['remaining_quantity'], 'stock_revision' => $line['stock_revision'], 'expected_stock_quantity' => $line['stock_quantity'], 'lot' => ['code' => 'SIM-'.$date.'-'.$part.'-'.$line['inventory_item_id'], 'expires_on' => $this->time($date, '09:00')->addDays(4)->toDateString(), 'assign_verified' => true]];
                }

                return $receiver->execute($this->owner, $purchase, ['idempotency_key' => $this->key($key, 'receive'), 'revision' => $context['revision'], 'confirmed_received' => true, 'accept_unassigned_stock' => false, 'reference' => 'SIM-'.$date.'-'.$part, 'reason' => $this->reason, 'expected_timezone' => $this->tz, 'items' => $rows]);
            });
            $payable = $this->job('payable.'.$date.'.'.$part, [], function ($key) use ($receipt, $date, $part) {
                $purchase = PurchaseOrder::findOrFail($receipt->purchase_order_id);

                return app(RegisterSupplierPayable::class)->execute($this->owner, $purchase, ['idempotency_key' => $key, 'revision' => $purchase->state_revision, 'currency' => 'COP', 'expected_timezone' => $this->tz, 'confirmed_document' => true, 'document_number' => 'SIM-'.substr($this->plan['plan_hash'], 0, 8).'-'.$date.'-'.$part, 'document_date' => $date, 'due_on' => $this->time($date, '09:00')->addDays(15)->toDateString(), 'amount' => $purchase->base_total, 'reason' => $this->reason]);
            });
            $this->job('supplier.payment.'.$date.'.'.$part, [], function ($key) use ($payable, $part) {
                $method = PaymentMethod::where('code', 'transfer')->firstOrFail();
                $state = app(SupplierPayableBalance::class)->calculate($payable);

                return app(RecordSupplierPayment::class)->execute($this->owner, $payable, ['idempotency_key' => $key, 'revision' => $state['revision'], 'expected_due' => $state['due'], 'currency' => 'COP', 'amount' => $part === 0 ? $state['due'] : bcdiv($state['due'], '2', 2), 'payment_method_id' => $method->id, 'method_revision' => $method->revision, 'reference' => 'SIMULADO PAGO PROVEEDOR', 'confirmed_payment' => true, 'reason' => $this->reason]);
            });
        }
    }

    private function instrument(PaymentMethod $method): array
    {
        if ($method->kind === 'cash') {
            return [];
        }
        $policy = PaymentMethodPolicy::effective($method);
        if (($policy['instrument_requirement'] ?? 'off') === 'off') {
            return [];
        }
        $instrument = PaymentInstrument::where('kind', $policy['instrument_kind'])->where('is_active', true)->orderBy('id')->get()->first(fn ($v) => $v->currency === 'COP' && $v->permitsBranch($this->branch));

        return $instrument ? ['instrument_id' => $instrument->id, 'instrument_revision' => $instrument->revision] : [];
    }

    private function order(array $job, CashSession $cash, Clock $at): void
    {
        $i = $job['index'];
        $prefix = 'order.'.$i;
        $waiter = $this->crew['Mesero'][$i % 5];
        $session = null;
        DB::beginTransaction();
        try {
            if ($job['channel'] === 'dine_in') {
                $session = $this->at($at, fn () => $this->job($prefix.'.table', [], function ($key) use ($i, $waiter) {
                    $eligible = array_slice($this->tables, 0, -4);
                    $free = DiningTable::whereIn('id', $eligible)->whereNotIn('id', DiningSessionTable::whereNull('released_at')->select('dining_table_id'))->orderBy('id')->get();
                    if ($free->isEmpty()) {
                        throw new LogicException('No hay mesa libre para continuar sin tocar atenciones abiertas.');
                    }$table = $free[$i % $free->count()];

                    return app(DiningOccupancy::class)->save($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'guest_count' => null, 'waiter_id' => $waiter->id, 'notes' => $this->reason, 'tables' => [['id' => $table->id, 'revision' => $table->revision]]]);
                }));
            }
            $order = $this->at($at, fn () => $this->job($prefix, $job, function ($key) use ($job, $session, $waiter, $i) {
                $customer = Customer::findOrFail($this->directory['customers'][$i % count($this->directory['customers'])]);
                $data = ['branch_id' => $this->branch, 'channel' => $job['channel'], 'currency' => 'COP', 'reference' => 'SIMULADO #'.$i, 'customer_name' => $customer->name, 'notes' => $this->reason, 'items' => $job['items']];
                if ($session) {
                    $data['dining_session_id'] = $session->id;
                    $data['dining_session_revision'] = $session->fresh()->revision;
                }
                if ($job['channel'] === 'delivery') {
                    $data['delivery'] = ['recipient_name' => $customer->name, 'phone' => $customer->phone, 'address' => 'SIMULADO Calle '.($i % 40 + 1).' # '.($i % 20 + 1).'-10', 'neighborhood' => 'SIMULADO Centro', 'location_reference' => 'Direccion ficticia de desarrollo', 'instructions' => 'SIN ENVIO REAL', 'customer_id' => $customer->id, 'customer_revision' => $customer->revision];
                } else {
                    $data['customer_id'] = $customer->id;
                    $data['customer_revision'] = $customer->revision;
                }

                return $this->as($waiter, function () use ($waiter, $data, $key) {
                    $quote = app(OrderPlan::class)->build($waiter, $data, false);

                    return app(CreateOrder::class)->execute($waiter, [...$data, 'items' => $quote['preview_items'], 'idempotency_key' => $key]);
                });
            }));
            $this->at($at->addMinutes(2), fn () => $this->job($prefix.'.kitchen', [], function ($key) use ($order, $at) {
                $fresh = $order->fresh();
                app(KitchenWorkflow::class)->dispatch($this->owner, $fresh, ['idempotency_key' => $this->key($key, 'dispatch'), 'order_revision' => $fresh->revision, 'stock_policy_revision' => InventoryConsumptionPolicy::where('branch_id', $this->branch)->value('revision')]);
                foreach (KitchenTicket::where('order_id', $order->id)->get() as $ticket) {
                    foreach (['preparing' => 3, 'ready' => 15] as $status => $minutes) {
                        $this->at($at->addMinutes($minutes), fn () => $this->as($this->crew['Cocinero'][0], fn () => app(KitchenWorkflow::class)->transition($this->crew['Cocinero'][0], $ticket->fresh(), ['idempotency_key' => $this->key($key, $ticket->id.$status), 'revision' => $ticket->fresh()->revision, 'status' => $status])));
                    }
                }

                return $order->fresh();
            }));
            if ($at->setTimezone($this->tz)->toDateString() === $this->plan['configuration']['to'] && $i % 19 === 0) {
                DB::commit();

                return;
            }
            if ($job['channel'] === 'delivery') {
                $this->at($at->addMinutes(18), fn () => $this->job($prefix.'.delivery', [], function ($key) use ($order, $i, $at) {
                    $delivery = OrderDelivery::where('order_id', $order->id)->firstOrFail();
                    foreach (['assigned', 'out_for_delivery', 'delivered'] as $n => $status) {
                        $this->at($at->addMinutes(18 + $n * 10), fn () => app(DeliveryWorkflow::class)->change($this->owner, $delivery->fresh(), ['idempotency_key' => $this->key($key, $status), 'revision' => $delivery->fresh()->revision, 'status' => $status, 'courier_id' => $this->crew['Repartidor'][$i % 2]->id, 'reason' => $this->reason]));
                    }

                    return $delivery->fresh();
                }));
            } else {
                $this->at($at->addMinutes(18), fn () => $this->job($prefix.'.served', [], function ($key) use ($order) {
                    foreach (KitchenTicket::where('order_id', $order->id)->get() as $ticket) {
                        app(KitchenWorkflow::class)->transition($this->owner, $ticket, ['idempotency_key' => $this->key($key, (string) $ticket->id), 'revision' => $ticket->revision, 'status' => 'delivered']);
                    }

                    return $order->fresh();
                }));
            }
            DB::commit();
        } catch (\Throwable $error) {
            DB::rollBack();
            throw $error;
        }
        $code = $i % 20 < 7 ? 'cash' : ($i % 20 < 15 ? 'transfer' : 'card');
        $method = PaymentMethod::where('code', $code)->firstOrFail();
        $mixed = $i % 13 === 0;
        $tip = $i % 4 === 0 ? '3000' : '0';
        $custody = $job['channel'] === 'delivery' && $code === 'cash' && ! $mixed && $tip === '0' && $i % 3 === 0;
        $evidence = null;
        if ($code !== 'cash' && $i % 3 === 0) {
            $evidence = $this->at($at->addMinutes(40), fn () => $this->job($prefix.'.evidence', [], function ($key) use ($order, $method, $cash, $tip, $mixed, $i) {
                $quote = app(PrepareSaleQuote::class)->calculate($order->fresh(), SalesSetting::firstOrFail(), ['discount_amount' => '0', 'tip_amount' => $tip, 'tip_confirmed' => true]);
                $amount = $mixed ? bcdiv($quote['totals']['total'], '2', 2) : $quote['totals']['total'];
                $capture = app(PaymentEvidenceService::class)->start($this->owner, ['idempotency_key' => $this->key($key, 'capture'), 'order_id' => $order->id, 'order_revision' => $order->fresh()->revision, 'cash_session_id' => $cash->id, 'payment_method_id' => $method->id, 'method_revision' => $method->revision, 'amount' => $amount, ...$this->instrument($method)]);
                $file = base_path('../.runtime/sim-proof-'.substr($this->plan['plan_hash'], 0, 8).'-'.$i.'.png');
                $im = imagecreatetruecolor(780, 380);
                $bg = imagecolorallocate($im, 245, 250, 255);
                imagefill($im, 0, 0, $bg);
                $ink = imagecolorallocate($im, 10, 55, 95);
                imagestring($im, 5, 40, 35, 'COMPROBANTE SIMULADO - NEXORA POS', $ink);
                imagestring($im, 5, 40, 90, 'SIN VALIDEZ BANCARIA NI FISCAL', $ink);
                imagestring($im, 5, 40, 145, 'LOTE '.substr($this->plan['plan_hash'], 0, 16).' / PEDIDO '.$i, $ink);
                imagestring($im, 5, 40, 200, 'COP '.$amount.' / '.now()->toDateString(), $ink);
                imagepng($im, $file);
                imagedestroy($im);

                return app(PaymentEvidenceService::class)->upload($this->owner, $capture, new UploadedFile($file, 'SIMULADO-'.$i.'.png', 'image/png', null, true), ['idempotency_key' => $this->key($key, 'upload')]);
            }));
        }
        DB::transaction(function () use ($at, $prefix, $order, $cash, $method, $mixed, $tip, $evidence, $i, $code, $session, $custody) {
            $sale = $this->at($at->addMinutes(41), fn () => $this->job($prefix.'.collect', [], function ($key) use ($order, $cash, $method, $mixed, $tip, $evidence, $i, $custody) {
                $settings = SalesSetting::firstOrFail();
                $fresh = $order->fresh();
                $adjust = ['discount_amount' => '0', 'tip_amount' => $tip, 'tip_confirmed' => true];
                if (! $evidence && $i % 29 === 0 && bccomp($fresh->subtotal, '20000', 4) >= 0) {
                    $coupon = Coupon::findOrFail($this->directory['coupon']);
                    $adjust += ['coupon_code' => $coupon->code, 'coupon_revision' => $coupon->revision, 'expected_coupon_uses' => CouponUse::where('coupon_id', $coupon->id)->count()];
                }$quote = app(PrepareSaleQuote::class)->calculate($fresh, $settings, $adjust);
                $total = $quote['totals']['total'];
                $amount = $mixed ? bcdiv($total, '2', 2) : $total;
                $data = [...$adjust, 'idempotency_key' => $this->key($key, 'collect'), 'cash_session_id' => $cash->id, 'cash_revision' => $cash->fresh()->revision, 'order_revision' => $fresh->revision, 'settings_revision' => $settings->revision, 'expected_total' => $total, 'payment_amount' => $amount, 'received_amount' => $method->kind === 'cash' ? bcadd($amount, '5000', 2) : $amount, 'payment_method_id' => $method->id, 'method_revision' => $method->revision, 'payment_reference' => 'SIMULADO-'.$i, 'tip_allocation_enabled' => true, 'tip_allocation_amount' => $mixed ? '0' : $tip];
                $data = [...$data, ...$this->instrument($method)];
                if ($evidence) {
                    $data['evidence_id'] = $evidence->id;
                }
                if ($method->code === 'transfer' && $i % 5 === 0) {
                    $request = app(PaymentVerificationService::class)->create($this->owner, $fresh, [...$data, 'idempotency_key' => $this->key($key, 'request')]);
                    if ($i % 10 === 0) {
                        app(PaymentVerificationService::class)->resolve($this->owner, $request, ['idempotency_key' => $this->key($key, 'reject'), 'revision' => 1, 'action' => 'reject', 'reason' => $this->reason]);
                        $request = app(PaymentVerificationService::class)->create($this->owner, $fresh, [...$data, 'idempotency_key' => $this->key($key, 'new-request')]);
                    }
                    $this->at(Clock::now()->addMinute(), fn () => app(PaymentVerificationService::class)->resolve($this->owner, $request, ['idempotency_key' => $this->key($key, 'approve'), 'revision' => 1, 'action' => 'approve', 'reason' => $this->reason]));
                    $sale = Sale::findOrFail($request->fresh()->resolved_sale_id);
                } else {
                    if ($custody) {
                        $delivery = OrderDelivery::where('order_id', $fresh->id)->firstOrFail();
                        $data += ['delivery_revision' => $delivery->revision, 'confirmed_received' => true, 'reason' => $this->reason];
                    }$operator = $tip === '0' && ! $evidence && ! isset($adjust['coupon_code']) ? $this->crew['Cajero'][$i % 3] : $this->owner;
                    $sale = $this->as($operator, fn () => app(CollectCash::class)->execute($operator, $fresh, $data, $custody ? $delivery->id : null));
                }
                if ($mixed) {
                    $balance = app(SaleBalance::class)->amounts($sale)['balance_due'];
                    $other = PaymentMethod::where('code', $method->code === 'cash' ? 'transfer' : 'cash')->firstOrFail();
                    $sale = app(AddPayments::class)->execute($this->owner, $sale, ['idempotency_key' => $this->key($key, 'remaining'), 'sale_revision' => $sale->revision, 'expected_balance' => $balance, 'cash_session_id' => $cash->id, 'cash_revision' => $cash->fresh()->revision, 'payments' => [['payment_method_id' => $other->id, 'method_revision' => $other->revision, 'amount' => $balance, 'received_amount' => $balance, 'reference' => 'SIMULADO-MIXTO-'.$i, 'tip_allocation_amount' => $tip, ...$this->instrument($other)]]]);
                }

                return $sale;
            }));
            if ($custody) {
                $this->at($at->addMinutes(49), fn () => $this->job($prefix.'.settlement', [], function ($key) use ($sale, $cash) {
                    $collection = CourierCollection::where('sale_id', $sale->id)->firstOrFail();

                    return app(CourierCollections::class)->settle($this->owner, $collection, ['idempotency_key' => $key, 'collection_revision' => $collection->revision(), 'expected_pending' => $collection->pending(), 'amount' => $collection->pending(), 'cash_session_id' => $cash->id, 'cash_revision' => $cash->fresh()->revision, 'confirmed_handover' => true, 'reason' => $this->reason]);
                }));
            }
            if ($i % 31 === 0 && ! $custody) {
                $this->at($at->addMinutes(50), fn () => $this->job($prefix.'.refund', [], function ($key) use ($sale, $cash) {
                    $fresh = $sale->fresh();
                    $payment = $fresh->payments()->firstOrFail();

                    return app(PartialRefund::class)->execute($this->owner, $fresh, ['idempotency_key' => $key, 'sale_revision' => $fresh->revision, 'expected_refundable' => app(SaleBalance::class)->amounts($fresh)['net_paid_amount'], 'cash_session_id' => $cash->id, 'cash_revision' => $cash->fresh()->revision, 'reason' => $this->reason, 'refunds' => [['payment_id' => $payment->id, 'amount' => '1000', 'tip_allocation_amount' => bccomp($payment->tip_allocation_amount ?? '0', '0', 4) > 0 ? '100' : '0', 'reference' => 'SIMULADO DEVOLUCION']]]);
                }));
            }
            if ($code !== 'cash' && $i % 7 === 0) {
                $this->at($at->addMinutes(52), fn () => $this->job($prefix.'.review', [], function ($key) use ($sale, $i) {
                    $payment = $sale->payments()->where('method_kind', 'non_cash')->firstOrFail();
                    $net = app(PaymentBalance::class)->amounts($payment)['net_paid_amount'];

                    return app(ReviewPayment::class)->execute($this->owner, $payment, ['idempotency_key' => $key, 'sale_revision' => $sale->fresh()->revision, 'review_revision' => 0, 'expected_net_amount' => $net, 'status' => $i % 3 === 0 ? 'difference' : 'matched', 'observed_amount' => $i % 3 === 0 ? bcsub($net, '300', 2) : $net, 'reference' => 'SIMULADO CONCILIACION', 'notes' => $this->reason, 'review_confirmed' => true]);
                }));
            }
            if ($i % 23 === 0) {
                $this->at($at->addMinutes(53), fn () => $this->job($prefix.'.waste', [], function ($key) use ($order, $i) {
                    $entry = InventoryConsumptionEntry::whereIn('inventory_consumption_id', InventoryConsumption::where('order_id', $order->id)->select('id'))->firstOrFail();
                    $state = app(ResolveConsumption::class)->summary($entry);
                    $qty = InventoryItem::findOrFail($entry->inventory_item_id)->unit === 'unit' ? '1' : bcdiv($state['remaining_quantity'], '10', 4);

                    return app(ResolveConsumption::class)->execute($this->owner, $entry, ['idempotency_key' => $key, 'revision' => $state['revision'], 'expected_remaining' => $state['remaining_quantity'], 'quantity' => $qty, 'kind' => $i % 46 === 0 ? 'recover' : 'waste', 'reason' => $this->reason, 'confirmed_quantity' => true]);
                }));
            }
            if ($session) {
                $this->at($at->addMinutes(55), fn () => $this->job($prefix.'.release', [], fn ($key) => app(DiningOccupancy::class)->close($this->owner, $session->fresh(), ['idempotency_key' => $key, 'revision' => $session->fresh()->revision])));
            }
        });
    }

    private function reservations(string $date): void
    {
        for ($i = 0; $i < 3; $i++) {
            $r = $this->job('reservation.'.$date.'.'.$i, [], function ($key) use ($date, $i) {
                $table = DiningTable::findOrFail($this->tables[count($this->tables) - 1 - $i]);

                return app(SaveReservation::class)->save($this->owner, ['idempotency_key' => $key, 'branch_id' => $this->branch, 'expected_timezone' => $this->tz, 'starts_at' => $this->time($date, '23:00')->format('Y-m-d\TH:i:sP'), 'ends_at' => $this->time($date, '23:20')->format('Y-m-d\TH:i:sP'), 'guest_name' => 'SIMULADO Reserva '.$i, 'phone' => '0000000000', 'guest_count' => 2, 'notes' => $this->reason, 'tables' => [['id' => $table->id, 'revision' => $table->revision]]]);
            });
            $this->at($this->time($date, $i === 0 ? '22:50' : '23:21'), fn () => $this->job('reservation.state.'.$date.'.'.$i, [], fn ($key) => app(SaveReservation::class)->state($this->owner, $r->fresh(), ['idempotency_key' => $key, 'revision' => $r->fresh()->revision, 'status' => $i === 0 ? 'arrived' : ($i === 1 ? 'cancelled' : 'no_show'), 'waiter_id' => $this->crew['Mesero'][0]->id, 'reason' => $this->reason])));
            if ($i === 0) {
                $this->at($this->time($date, '23:25'), fn () => $this->job('reservation.close.'.$date, [], fn ($key) => app(DiningOccupancy::class)->close($this->owner, DiningSession::findOrFail($r->fresh()->dining_session_id), ['idempotency_key' => $key, 'revision' => DiningSession::findOrFail($r->fresh()->dining_session_id)->revision])));
            }
        }
    }
}
