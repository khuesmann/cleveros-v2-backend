<?php

namespace App\Http\Resources\GoodsIn;

use Illuminate\Http\Resources\Json\JsonResource;

class GoodsInStatusResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'   => $this->id,
            'code' => $this->code,
            'name' => $this->name,
        ];
    }
}
