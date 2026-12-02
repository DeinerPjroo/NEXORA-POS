<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PurchaseReceipt extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'created_at' => 'datetime', 'confirmed_received' => 'boolean', 'accept_unassigned_stock' => 'boolean'];
    }

    public function lines()
    {
        return $this->hasMany(PurchaseReceiptLine::class)->orderBy('id');
    }
}
