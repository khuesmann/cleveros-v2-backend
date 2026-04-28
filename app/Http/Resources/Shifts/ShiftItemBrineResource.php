<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemBrineResource extends JsonResource
{
    public function toArray(Request $request): array { return ['id' => $this->id]; }
}
