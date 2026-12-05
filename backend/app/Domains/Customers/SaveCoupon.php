<?php

namespace App\Domains\Customers;

use App\Domains\Identity\Audit;
use App\Domains\Operations\IdempotentOperation;
use App\Domains\Operations\Money;
use App\Models\Branch;
use App\Models\Coupon;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

final class SaveCoupon
{
    public static function authorize(bool $manage = false): void
    {
        Gate::authorize('coupons.view');
        if ($manage) {
            Gate::authorize('coupons.manage');
        }
    }

    public function execute(User $actor, array $data, ?Coupon $coupon = null): Coupon
    {
        self::authorize(true);
        $branch = $coupon?->branch_id ?? $data['branch_id'];
        Branch::findOrFail($branch);

        return app(IdempotentOperation::class)->run($actor, 'coupon.save.'.($coupon?->id ?? 'new'), $data, Coupon::class, function ($data) use ($actor, $branch, $coupon) {
            abort_unless(Branch::findOrFail($branch)->is_active, 409, 'La sucursal está inactiva.');
            if ($coupon) {
                $coupon = Coupon::whereKey($coupon->id)->lockForUpdate()->firstOrFail();
                abort_unless($coupon->revision === (int) $data['revision'], 409, 'El cupón cambió. Actualiza sus datos.');
                $coupon->revision++;
            } else {
                $company = $actor->tenant()->firstOrFail();
                abort_unless($data['expected_currency'] === $company->currency && $data['expected_timezone'] === $company->timezone, 409, 'La moneda o zona horaria cambió. Actualiza el formulario.');
                abort_if(Coupon::where('branch_id', $branch)->where('code', $data['code'])->exists(), 422, 'El código ya existe, incluso si está archivado.');
                abort_unless(bccomp($data['discount_amount'], '0', 4) > 0 && bccomp($data['minimum_subtotal'], $data['discount_amount'], 4) > 0, 422, 'La compra mínima debe superar el descuento positivo.');
                abort_unless($data['starts_on'] >= CarbonImmutable::now($company->timezone)->toDateString() && $data['ends_on'] >= $data['starts_on'], 422, 'Confirma una vigencia válida desde hoy o una fecha futura.');
                $coupon = new Coupon(['branch_id' => $branch, 'code' => $data['code'], 'revision' => 1, 'currency' => $company->currency, 'timezone' => $company->timezone, 'discount_amount' => Money::normalize($data['discount_amount']), 'minimum_subtotal' => Money::normalize($data['minimum_subtotal']), 'maximum_uses' => $data['maximum_uses'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'channels' => $data['channels']]);
            }
            if ($data['is_active'] && (! $coupon->exists || ! $coupon->is_active)) {
                abort_if(Coupon::where('branch_id', $branch)->where('is_active', true)->count() >= 100, 422, 'Máximo 100 cupones activos por sucursal.');
            }
            $coupon->fill(['name' => $data['name'], 'description' => $data['description'] ?? null, 'is_active' => $data['is_active'], 'actor_id' => $actor->id]);
            $coupon->save();
            Audit::record('customer.coupon.saved', 'Se guardó un cupón sin aplicar descuentos ni registrar usos.', $actor, ['coupon_id' => $coupon->id, 'revision' => $coupon->revision, 'reason' => $data['reason']]);

            return $coupon;
        });
    }
}
