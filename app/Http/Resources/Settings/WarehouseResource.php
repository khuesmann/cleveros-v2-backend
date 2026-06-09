<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WarehouseResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'slug'        => $this->slug,
            'name'        => $this->name,
            'sort_number' => $this->sort_number,
            'is_external' => $this->is_external,
            'location'    => $this->location,
            'spacers'     => $this->spacers,
            'rows'        => WarehouseRowResource::collection($this->whenLoaded('rows')),
        ];
    }
}
