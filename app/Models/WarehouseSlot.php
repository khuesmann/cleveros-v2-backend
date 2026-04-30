<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseSlot extends Model
{
    protected $fillable = ['warehouse_column_id', 'name', 'code'];

    public function column(): BelongsTo
    {
        return $this->belongsTo(WarehouseColumn::class, 'warehouse_column_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(WarehouseItem::class, 'warehouse_slot_id');
    }
}
