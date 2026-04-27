<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseRow extends Model
{
    protected $fillable = ['warehouse_id', 'name', 'sort_number'];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function columns(): HasMany
    {
        return $this->hasMany(WarehouseColumn::class, 'warehouse_row_id')->orderBy('sort_number');
    }
}
