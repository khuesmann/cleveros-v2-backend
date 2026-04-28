<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\ProductResource;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                   => $this->id,
            'recipe_id'            => $this->recipe_id,
            'product_id'           => $this->product_id,
            'planned_amount_units' => $this->planned_amount_units,
            'product'              => ProductResource::make($this->whenLoaded('product')),
        ];
    }
}
