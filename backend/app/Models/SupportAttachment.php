<?php

namespace App\Models;

use App\Domains\Operations\AppendOnly;
use Illuminate\Database\Eloquent\Model;

final class SupportAttachment extends Model
{
    use AppendOnly;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['stored_path', 'sha256'];

    protected function casts(): array
    {
        return ['byte_size' => 'integer', 'created_at' => 'immutable_datetime'];
    }
}
