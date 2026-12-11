<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CloudPlan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['revision' => 'integer'];
    }

    protected static function booted(): void
    {
        self::deleting(fn () => throw new \LogicException('Los planes se conservan.'));
    }
}
