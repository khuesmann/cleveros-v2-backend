<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemWeightControl extends Model
{
    protected $fillable = ['shift_item_id', 'type', 'kg'];

    protected $casts = ['kg' => 'decimal:3'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }
}
