<?php

namespace App\Http\Resources\GoodsOut;

use App\Http\Resources\Settings\ForwarderResource;
use Illuminate\Http\Resources\Json\JsonResource;

class CollectivePickupResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'forwarder_id'  => $this->forwarder_id,
            'status'        => $this->status,
            'is_completed'  => $this->status === 'completed',
            'collection_at' => $this->collection_at?->toDateTimeString(),
            'created_at'    => $this->created_at->toDateTimeString(),
            'updated_at'    => $this->updated_at->toDateTimeString(),
            'forwarder'     => ForwarderResource::make($this->whenLoaded('forwarder')),
            'items'         => CollectivePickupItemResource::collection($this->whenLoaded('items')),
            'items_count'   => $this->when($this->relationLoaded('items'), fn() => $this->items->count()),
        ];
    }
}
