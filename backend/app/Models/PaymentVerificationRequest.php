<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PaymentVerificationRequest extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['command', 'financial_key', 'commercial_context'];

    protected function casts(): array
    {
        return ['command' => 'encrypted:array', 'summary' => 'array', 'commercial_context' => 'array', 'amount' => 'decimal:4', 'revision' => 'integer', 'order_revision' => 'integer', 'actor_mfa_version' => 'integer', 'sale_id' => 'integer', 'resolved_sale_id' => 'integer', 'resolved_by' => 'integer', 'resolved_at' => 'datetime'];
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentVerificationEvent::class, 'request_id')->orderBy('revision');
    }
}
