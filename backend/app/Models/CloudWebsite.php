<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class CloudWebsite extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['draft' => 'array', 'published' => 'array', 'revision' => 'integer', 'published_at' => 'immutable_datetime'];
    }
}
