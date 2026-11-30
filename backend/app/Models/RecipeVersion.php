<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class RecipeVersion extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'yield_quantity' => 'decimal:4', 'waste_percent' => 'decimal:2'];
    }

    public function ingredients()
    {
        return $this->hasMany(RecipeIngredient::class);
    }

    public function components()
    {
        return $this->hasMany(RecipeComponent::class);
    }

    public function modifierRules()
    {
        return $this->hasMany(RecipeModifierRule::class);
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        self::updating(fn () => throw new \LogicException('Version inmutable.'));
        self::deleting(fn () => throw new \LogicException('Conservar historia.'));
    }
}
