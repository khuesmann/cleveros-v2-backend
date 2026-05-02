<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class CustomerAddressResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'customer_id' => $this->customer_id,
            'name'        => $this->name,
            'street'      => $this->street,
            'city'        => $this->city,
            'postal_code' => $this->postal_code,
            'country'     => $this->country,
            'type'        => $this->type,
        ];
    }
}
