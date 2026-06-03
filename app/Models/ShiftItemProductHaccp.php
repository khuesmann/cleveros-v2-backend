<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemProductHaccp extends Model
{
    protected $fillable = [
        'shift_item_id', 'user_id',
        'weighing_amount', 'weighing_value', 'weighing_packaging',
        'weighing_breading', 'weighing_cheese', 'weighing_fruit',
        'temperature', 'fritteuse_temperature', 'froster_temperature',
        'is_damaged',
        'metal_fe', 'metal_fe2', 'metal_nonfe', 'metal_sis',
        'ph', 'oxigen',
        'length', 'width', 'height', 'diameter',
        'deep_fryer_polarity',
        'time', 'comment',
    ];

    protected $casts = [
        'is_damaged' => 'boolean',
        'time'       => 'datetime',
    ];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
