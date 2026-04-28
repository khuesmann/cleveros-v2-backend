<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\WorkStepResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductWorkStepResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'           => $this->id,
            'product_id'   => $this->product_id,
            'work_step_id' => $this->work_step_id,
            'sort_number'  => $this->sort_number,
            'work_step'    => WorkStepResource::make($this->whenLoaded('workStep')),
        ];
    }
}
