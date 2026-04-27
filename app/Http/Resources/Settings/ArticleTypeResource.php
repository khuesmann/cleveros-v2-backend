<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ArticleTypeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'base_type_id' => $this->base_type_id,
            'base_type'    => ArticleBaseTypeResource::make($this->whenLoaded('baseType')),
        ];
    }
}
