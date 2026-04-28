<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'code'          => $this->code,
            'name'          => $this->name,
            'start_time'    => $this->start_time,
            'end_time'      => $this->end_time,
            'break_minutes' => $this->break_minutes,
        ];
    }
}
