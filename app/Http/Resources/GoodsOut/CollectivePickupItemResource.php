<?php

namespace App\Http\Resources\GoodsOut;

use Illuminate\Http\Resources\Json\JsonResource;

class CollectivePickupItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                   => $this->id,
            'collective_pickup_id' => $this->collective_pickup_id,
            'goods_out_id'         => $this->goods_out_id,
            'goods_out'            => GoodsOutResource::make($this->whenLoaded('goodsOut')),
        ];
    }
}
