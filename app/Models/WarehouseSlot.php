<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseSlot extends Model
{
    protected $fillable = ['warehouse_column_id', 'name', 'code'];

    public function column(): BelongsTo
    {
        return $this->belongsTo(WarehouseColumn::class, 'warehouse_column_id');
    }
}
