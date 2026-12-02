<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class SupplierRecovery extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'recoverable_after' => 'decimal:4', 'revision' => 'integer', 'method_revision' => 'integer', 'confirmed_received' => 'boolean', 'created_at' => 'datetime'];
    }
}
