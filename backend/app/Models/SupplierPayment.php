<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class SupplierPayment extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'balance_after' => 'decimal:4', 'revision' => 'integer', 'method_revision' => 'integer', 'confirmed_payment' => 'boolean', 'created_at' => 'datetime'];
    }
}
