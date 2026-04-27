<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ArticleSubTypeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'       => $this->id,
            'name'     => $this->name,
            'type_id'  => $this->type_id,
            'is_brine' => $this->is_brine,
            'type'     => ArticleTypeResource::make($this->whenLoaded('type')),
        ];
    }
}
