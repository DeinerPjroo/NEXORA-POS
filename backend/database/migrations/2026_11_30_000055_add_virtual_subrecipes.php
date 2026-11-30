<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $t) {
            $t->unsignedBigInteger('product_id')->nullable()->change();
            $t->string('kind', 10)->default('product');
        });
        Schema::create('recipe_components', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'recipe_version_id', 'subrecipe_version_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->string('name', 120);
            $t->decimal('quantity', 15, 4);
            $t->string('unit', 10);
            $t->decimal('base_quantity', 15, 4);
            $t->string('base_unit', 10);
            $t->unique(['tenant_id', 'recipe_version_id', 'subrecipe_version_id'], 'recipe_component_unique');
            $t->foreign(['tenant_id', 'recipe_version_id'])->references(['tenant_id', 'id'])->on('recipe_versions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'subrecipe_version_id'])->references(['tenant_id', 'id'])->on('recipe_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar subrecetas y versiones.');
    }
};
