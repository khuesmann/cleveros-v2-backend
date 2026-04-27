<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'order_email'   => $this->order_email,
            'legal_form_id' => $this->legal_form_id,
            'legal_form'    => LegalFormResource::make($this->whenLoaded('legalForm')),
        ];
    }
}
