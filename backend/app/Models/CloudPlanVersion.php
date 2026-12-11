<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use Illuminate\Database\Eloquent\Model;

final class CloudPlanVersion extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'revision' => 'integer', 'schema_version' => 'integer', 'created_at' => 'datetime'];
    }
}
