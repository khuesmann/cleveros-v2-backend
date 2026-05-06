<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\PalletTypeResource;
use App\Http\Resources\Settings\ProductionLineResource;
use App\Http\Resources\Settings\ProductWorkStepResource;
use App\Http\Resources\Settings\RecipeResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                     => $this->id,
            'product_number'         => $this->product_number,
            'name'                   => $this->name,
            'recipe_id'              => $this->recipe_id,
            'production_line_id'     => $this->production_line_id,
            'pallet_type_id'         => $this->pallet_type_id,
            'article_sub_type_id'    => $this->article_sub_type_id,
            'mhd_days'               => $this->mhd_days,
            'work_shift_capacity'    => $this->work_shift_capacity,
            'weight_primary'         => $this->weight_primary,
            'price_per_kg_in_cent'   => $this->price_per_kg_in_cent,
            'is_archived'            => $this->is_archived,
            'default_loss_mixture'   => $this->default_loss_mixture,
            'default_loss_fruits'    => $this->default_loss_fruits,
            'default_loss_packaging' => $this->default_loss_packaging,
            'recipe'                 => RecipeResource::make($this->whenLoaded('recipe')),
            'production_line'        => ProductionLineResource::make($this->whenLoaded('productionLine')),
            'pallet_type'            => PalletTypeResource::make($this->whenLoaded('palletType')),
            'article_sub_type'       => $this->when($this->relationLoaded('articleSubType'), fn() => $this->articleSubType ? ['id' => $this->articleSubType->id, 'name' => $this->articleSubType->name] : null),
            'work_steps'             => ProductWorkStepResource::collection($this->whenLoaded('workSteps')),
        ];
    }
}
