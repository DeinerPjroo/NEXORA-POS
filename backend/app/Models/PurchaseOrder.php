<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class PurchaseOrder extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected $appends = ['status', 'state_revision'];

    public function events()
    {
        return $this->hasMany(PurchaseOrderEvent::class);
    }

    public function receipts()
    {
        return $this->hasMany(PurchaseReceipt::class);
    }

    public function latestEvent()
    {
        return $this->hasOne(PurchaseOrderEvent::class)->ofMany('revision', 'max');
    }

    public function getStatusAttribute(): string
    {
        return $this->latestEvent?->kind ?? 'registered';
    }

    public function getStateRevisionAttribute(): int
    {
        return $this->latestEvent?->revision ?? $this->revision;
    }

    protected function casts(): array
    {
        return ['supplier_snapshot' => 'array', 'supplier_revision' => 'integer', 'revision' => 'integer', 'base_total' => 'decimal:4', 'created_at' => 'datetime'];
    }

    public function lines()
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('position');
    }
}
