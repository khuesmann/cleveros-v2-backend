<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseColumn extends Model
{
    protected $fillable = ['warehouse_row_id', 'name', 'sort_number'];

    public function row(): BelongsTo
    {
        return $this->belongsTo(WarehouseRow::class, 'warehouse_row_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(WarehouseSlot::class, 'warehouse_column_id');
    }
}
