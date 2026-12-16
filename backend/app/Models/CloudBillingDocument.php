<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use Illuminate\Database\Eloquent\Model;

final class CloudBillingDocument extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'contract_snapshot' => 'array', 'period_from' => 'immutable_datetime', 'period_to' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
