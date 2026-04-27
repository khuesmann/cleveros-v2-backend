<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\CustomerAddressResource;
use App\Http\Resources\Settings\HtSenderNameResource;
use App\Http\Resources\Settings\LegalFormResource;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'name'            => $this->name,
            'contact_name'    => $this->contact_name,
            'legal_form_id'   => $this->legal_form_id,
            'legal_form'      => LegalFormResource::make($this->whenLoaded('legalForm')),
            'addresses'       => CustomerAddressResource::collection($this->whenLoaded('addresses')),
            'ht_sender_names' => HtSenderNameResource::collection($this->whenLoaded('htSenderNames')),
        ];
    }
}
