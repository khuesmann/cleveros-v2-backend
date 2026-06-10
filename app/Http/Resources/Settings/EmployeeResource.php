<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                  => $this->id,
            'name'                => $this->name,
            'employee_position_id'=> $this->shift_position_id,
            'user_id'             => $this->user_id,
            'user_email'          => $this->whenLoaded('user', fn () => $this->user->email),
            'position'            => EmployeePositionResource::make($this->whenLoaded('position')),
        ];
    }
}
