<?php

namespace App\Models;

use App\Domains\Cloud\CloudAccess;
use Illuminate\Foundation\Auth\User as Authenticatable;

final class CloudUser extends Authenticatable
{
    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'auth_version', 'mfa_secret', 'mfa_pending_secret', 'mfa_pending_id', 'mfa_pending_expires_at', 'mfa_recovery_hashes', 'mfa_last_step'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean', 'auth_version' => 'integer', 'mfa_secret' => 'encrypted', 'mfa_pending_secret' => 'encrypted', 'mfa_recovery_hashes' => 'encrypted:array', 'mfa_enabled_at' => 'immutable_datetime', 'mfa_pending_expires_at' => 'immutable_datetime', 'mfa_last_step' => 'integer', 'mfa_revision' => 'integer'];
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
