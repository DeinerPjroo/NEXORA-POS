<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class Coupon extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'is_active' => 'boolean', 'channels' => 'array', 'discount_amount' => 'decimal:4', 'minimum_subtotal' => 'decimal:4'];
    }
}
