<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryNoteTemplate extends Model
{
    protected $fillable = [
        'name',
        'is_default',
        'logo_path',
        'sender_address_line',
        'right_column_content',
        'info_text',
    ];

    protected $casts = ['is_default' => 'boolean'];
}
