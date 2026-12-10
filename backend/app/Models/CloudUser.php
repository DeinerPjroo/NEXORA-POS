<?php

namespace App\Models;

use App\Domains\Cloud\CloudAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class CloudUser extends Authenticatable
{
    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'auth_version'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'auth_version' => 'integer'];
    }

    public function permissions(): array
    {
        return CloudAccess::permissions($this->role);
    }

    public function canAccess(string $permission): bool
    {
        return $this->is_active && in_array($permission, $this->permissions(), true);
    }
}
