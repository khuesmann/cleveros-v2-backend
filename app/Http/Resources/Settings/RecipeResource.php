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
        ];
    }
}
