<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class EmployeeShift extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    public function cancellation()
    {
        return $this->hasOne(EmployeeShiftCancellation::class);
    }

    public function attendance()
    {
        return $this->hasOne(EmployeeAttendance::class);
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'employee_revision' => 'integer', 'starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime', 'created_at' => 'datetime'];
    }
}
