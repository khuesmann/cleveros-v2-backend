<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\ArticleNameResource;
use App\Http\Resources\Settings\SupplierResource;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeArticleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                   => $this->id,
            'recipe_id'            => $this->recipe_id,
            'article_name_id'      => $this->article_name_id,
            'supplier_id'          => $this->supplier_id,
            'usage_type'           => $this->usage_type,
            'sort_number'          => $this->sort_number,
            'planned_amount_units' => $this->planned_amount_units,
            'article_name'         => ArticleNameResource::make($this->whenLoaded('articleName')),
            'supplier'             => SupplierResource::make($this->whenLoaded('supplier')),
        ];
    }
}
