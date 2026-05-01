<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    protected $fillable = ['recipe_number', 'name', 'unit_type', 'comment'];

    public function recipeArticles(): HasMany
    {
        return $this->hasMany(RecipeArticle::class, 'recipe_id');
    }

    public function recipeProducts(): HasMany
    {
        return $this->hasMany(RecipeProduct::class, 'recipe_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'recipe_id');
    }

    public function fillFruits(): HasMany
    {
        return $this->hasMany(RecipeArticle::class, 'recipe_id')->where('usage_type', 'fruit');
    }

    public function brineArticles(): HasMany
    {
        return $this->hasMany(RecipeArticle::class, 'recipe_id')->where('usage_type', 'brine');
    }

    public function getHasFruitsAttribute(): bool
    {
        return $this->recipeArticles()->where('usage_type', 'fruit')->exists();
    }

    public function getHasBrinesAttribute(): bool
    {
        return $this->recipeArticles()->where('usage_type', 'brine')->exists();
    }

    public function getHasRecipeProductsAttribute(): bool
    {
        return $this->recipeProducts()->exists();
    }
}
