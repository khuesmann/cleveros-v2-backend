<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\RecipeArticleResource;
use App\Http\Resources\Settings\RecipeProductResource;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'recipe_number'   => $this->recipe_number,
            'name'            => $this->name,
            'unit_type'       => $this->unit_type,
            'comment'         => $this->comment,
            'recipe_articles' => RecipeArticleResource::collection($this->whenLoaded('recipeArticles')),
            'recipe_products' => RecipeProductResource::collection($this->whenLoaded('recipeProducts')),
            'has_fruits'          => !is_null($this->fruits_count)          ? (bool) $this->fruits_count          : $this->has_fruits,
            'has_brines'          => !is_null($this->brines_count)          ? (bool) $this->brines_count          : $this->has_brines,
            'has_recipe_products' => !is_null($this->recipe_products_count) ? (bool) $this->recipe_products_count : $this->has_recipe_products,
        ];
    }
}
