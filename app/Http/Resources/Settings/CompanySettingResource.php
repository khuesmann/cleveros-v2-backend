<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CompanySettingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'company_name' => $this->company_name,
            'street'       => $this->street,
            'city'         => $this->city,
            'zip'          => $this->zip,
            'country'      => $this->country,
            'phone'        => $this->phone,
            'email'        => $this->email,
            'vat_number'   => $this->vat_number,
            'website'      => $this->website,
            'logo_url'     => $this->logo_path
                ? Storage::disk('public')->url($this->logo_path)
                : null,
        ];
    }
}
