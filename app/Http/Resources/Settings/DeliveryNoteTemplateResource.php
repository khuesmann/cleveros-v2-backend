<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class DeliveryNoteTemplateResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                   => $this->id,
            'name'                 => $this->name,
            'is_default'           => $this->is_default,
            'logo_url'             => $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null,
            'sender_address_line'  => $this->sender_address_line,
            'right_column_content' => $this->right_column_content,
            'info_text'            => $this->info_text,
        ];
    }
}
