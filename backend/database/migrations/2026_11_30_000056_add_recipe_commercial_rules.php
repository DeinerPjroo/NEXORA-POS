<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recipes', function (Blueprint $t) {
            $t->unsignedBigInteger('variant_id')->nullable();
            $scope = $t->unsignedBigInteger('variant_scope');
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $scope->virtualAs('coalesce(variant_id, 0)');
            } else {
                $scope->storedAs('coalesce(variant_id, 0)');
            }
            $t->unique(['tenant_id', 'product_id', 'variant_scope'], 'recipes_commercial_unique');
            $t->unique(['tenant_id', 'product_id', 'id'], 'recipes_product_identity');
            $t->foreign(['tenant_id', 'product_id', 'variant_id'], 'recipes_variant_fk')->references(['tenant_id', 'product_id', 'id'])->on('product_variants')->restrictOnDelete();
        });
        Schema::table('recipes', fn (Blueprint $t) => $t->dropUnique(['tenant_id', 'product_id']));
        Schema::table('recipe_versions', fn (Blueprint $t) => $t->unique(['tenant_id', 'recipe_id', 'id'], 'recipe_versions_root_identity'));
        Schema::table('product_modifier_options', fn (Blueprint $t) => $t->unique(['tenant_id', 'product_id', 'id'], 'modifier_options_product_identity'));
        Schema::create('recipe_modifier_rules', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'recipe_id', 'recipe_version_id', 'product_id', 'modifier_option_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->string('option_name', 80);
            $t->string('mode', 10);
            $t->unique(['tenant_id', 'id']);
            $t->unique(['tenant_id', 'recipe_version_id', 'modifier_option_id'], 'recipe_option_rule_unique');
            $t->foreign(['tenant_id', 'recipe_id', 'recipe_version_id'], 'recipe_rule_version_fk')->references(['tenant_id', 'recipe_id', 'id'])->on('recipe_versions')->restrictOnDelete();
            $t->foreign(['tenant_id', 'product_id', 'recipe_id'], 'recipe_rule_product_fk')->references(['tenant_id', 'product_id', 'id'])->on('recipes')->restrictOnDelete();
            $t->foreign(['tenant_id', 'product_id', 'modifier_option_id'], 'recipe_rule_option_fk')->references(['tenant_id', 'product_id', 'id'])->on('product_modifier_options')->restrictOnDelete();
        });
        Schema::create('recipe_modifier_effects', function (Blueprint $t) {
            $t->id();
            foreach (['tenant_id', 'recipe_modifier_rule_id', 'inventory_item_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->string('item_name', 120);
            $t->string('direction', 10);
            $t->decimal('quantity', 15, 4);
            $t->string('unit', 10);
            $t->decimal('base_quantity', 15, 4);
            $t->string('base_unit', 10);
            $t->unique(['tenant_id', 'recipe_modifier_rule_id', 'inventory_item_id', 'direction'], 'recipe_modifier_effect_unique');
            $t->foreign(['tenant_id', 'recipe_modifier_rule_id'], 'recipe_effect_rule_fk')->references(['tenant_id', 'id'])->on('recipe_modifier_rules')->restrictOnDelete();
            $t->foreign(['tenant_id', 'inventory_item_id'], 'recipe_effect_item_fk')->references(['tenant_id', 'id'])->on('inventory_items')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('Conservar reglas historicas de recetas.');
    }
};
