<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemFruitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'shift_item_id' => $this->shift_item_id,
            'user_id'       => $this->user_id,
            'amount'        => $this->amount,
            'entries'       => ShiftItemFruitEntryResource::collection($this->whenLoaded('entries')),
        ];
    }
}
