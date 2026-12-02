<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class EmployeeAttendanceExit extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'elapsed_seconds' => 'integer', 'confirmed_departure' => 'boolean', 'ended_at' => 'immutable_datetime', 'created_at' => 'datetime'];
    }
}
