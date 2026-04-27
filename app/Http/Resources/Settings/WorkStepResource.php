<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WorkStepResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'               => $this->id,
            'name'             => $this->name,
            'work_step_type_id'=> $this->work_step_type_id,
            'type'             => WorkStepTypeResource::make($this->whenLoaded('type')),
        ];
    }
}
