<?php

namespace App\Http\Resources\GoodsIn;

use Illuminate\Http\Resources\Json\JsonResource;

class GoodsInLogResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'action'      => $this->action,
            'description' => $this->description,
            'created_at'  => $this->created_at->toDateTimeString(),
        ];
    }
}
