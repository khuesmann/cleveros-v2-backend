<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ArticleNameResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'weight_unit' => $this->weight_unit,
            'is_rework'   => $this->is_rework,
            'sub_type_id' => $this->sub_type_id,
            'sub_type'    => ArticleSubTypeResource::make($this->whenLoaded('subType')),
        ];
    }
}
