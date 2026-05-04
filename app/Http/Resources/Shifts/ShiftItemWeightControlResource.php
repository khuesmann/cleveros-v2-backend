<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemWeightControlResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'shift_item_id' => $this->shift_item_id,
            'type'          => $this->type,
            'kg'            => (float) $this->kg,
        ];
    }
}
