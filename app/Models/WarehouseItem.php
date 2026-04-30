<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WarehouseItem extends Model
{
    protected $fillable = [
        'warehouse_slot_id', 'item_type', 'item_id',
        'amount', 'reserved', 'blocked',
    ];

    protected $casts = [
        'amount'   => 'decimal:3',
        'reserved' => 'decimal:3',
        'blocked'  => 'decimal:3',
    ];

    public function slot(): BelongsTo
    {
        return $this->belongsTo(WarehouseSlot::class, 'warehouse_slot_id');
    }

    public function item(): MorphTo
    {
        return $this->morphTo();
    }
}
