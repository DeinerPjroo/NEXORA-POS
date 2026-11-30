<?php

namespace App\Models;

use App\Domains\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

final class Recipe extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id', 'tenant_id'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function current()
    {
        return $this->hasOne(RecipeVersion::class)->ofMany('version', 'max');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
