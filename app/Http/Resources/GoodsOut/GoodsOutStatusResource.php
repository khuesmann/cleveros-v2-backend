<?php

namespace App\Http\Resources\GoodsOut;

use Illuminate\Http\Resources\Json\JsonResource;

class GoodsOutStatusResource extends JsonResource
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
