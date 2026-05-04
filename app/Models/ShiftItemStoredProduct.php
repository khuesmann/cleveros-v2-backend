<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ShiftItemStoredProduct extends Model
{
    protected $fillable = [
        'shift_item_id', 'units', 'kg_per_unit',
        'products_per_pallet', 'pallets', 'pallet_type_id',
    ];

    // Always eager-load 'warehouseItems' before serializing to avoid N+1 from the warehoused accessor.
    protected $appends = ['warehoused'];

    protected $casts = [
        'kg_per_unit' => 'decimal:3',
    ];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class, 'pallet_type_id');
    }

    public function warehouseItems(): MorphMany
    {
        return $this->morphMany(WarehouseItem::class, 'item');
    }

    public function getWarehousedAttribute(): bool
    {
        if ($this->relationLoaded('warehouseItems')) {
            return $this->warehouseItems->count() >= $this->pallets;
        }
        return $this->warehouseItems()->count() >= $this->pallets;
    }
}
