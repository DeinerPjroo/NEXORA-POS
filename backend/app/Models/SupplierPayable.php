<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class SupplierPayable extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['document_key'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'order_revision' => 'integer', 'amount' => 'decimal:4', 'supplier_snapshot' => 'array', 'confirmed_document' => 'boolean', 'created_at' => 'datetime'];
    }
}
