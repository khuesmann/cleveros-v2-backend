<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderProduct extends Model
{
    protected $fillable = ['shift_item_id', 'pallet_type_id', 'amount', 'creator_id'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class);
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class);
    }
}
