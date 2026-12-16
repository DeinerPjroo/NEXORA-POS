<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use Illuminate\Database\Eloquent\Model;

final class CloudBillingEntry extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'revision' => 'integer', 'created_at' => 'immutable_datetime', 'target_entry_id' => 'integer'];
    }
}
