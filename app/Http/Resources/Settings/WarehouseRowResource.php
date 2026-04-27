<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WarehouseRowResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'sort_number' => $this->sort_number,
            'columns'     => WarehouseColumnResource::collection($this->whenLoaded('columns')),
        ];
    }
}
