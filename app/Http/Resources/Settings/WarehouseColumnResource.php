<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WarehouseColumnResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'sort_number' => $this->sort_number,
            'slots'       => WarehouseSlotResource::collection($this->whenLoaded('slots')),
        ];
    }
}
