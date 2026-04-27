<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class PalletTypeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'is_mixable'=> $this->is_mixable,
            'color'     => $this->color,
        ];
    }
}
