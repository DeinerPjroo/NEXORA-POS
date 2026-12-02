<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class EmployeeAttendance extends Model
{
    use AppendOnly, BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    public function departure()
    {
        return $this->hasOne(EmployeeAttendanceExit::class);
    }

    protected function casts(): array
    {
        return ['revision' => 'integer', 'employee_revision' => 'integer', 'confirmed_present' => 'boolean', 'started_at' => 'immutable_datetime', 'created_at' => 'datetime'];
    }
}
