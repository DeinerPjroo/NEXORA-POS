<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class SaleCommissionSnapshot extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['policy_revision' => 'integer', 'schema_version' => 'integer', 'percentage' => 'decimal:4', 'base_amount' => 'decimal:4', 'commission_amount' => 'decimal:4', 'captured_at' => 'immutable_datetime'];
    }
}
