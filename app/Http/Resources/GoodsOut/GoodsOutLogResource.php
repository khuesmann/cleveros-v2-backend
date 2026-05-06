<?php

namespace App\Http\Resources\GoodsOut;

use Illuminate\Http\Resources\Json\JsonResource;

class GoodsOutLogResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'action'      => $this->action,
            'description' => $this->description,
            'created_at'  => $this->created_at?->toDateTimeString(),
            'user_name'   => $this->whenLoaded('user', fn () => $this->user?->name),
        ];
    }
}
