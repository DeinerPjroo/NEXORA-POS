<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class RecipeIngredient extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'base_quantity' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Ingrediente historico inmutable.'));
        self::deleting(fn () => throw new \LogicException('Conservar historia.'));
    }
}
