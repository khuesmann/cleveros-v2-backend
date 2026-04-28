<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number', 'product_id', 'production_line_id', 'pallet_type_id',
        'planned_quantity_units', 'planned_quantity_kg', 'completion_date',
        'confirmed', 'customer_order_number', 'current_order_state', 'sort_number',
    ];

    protected $attributes = [
        'confirmed'           => false,
        'current_order_state' => 1,
        'sort_number'         => 0,
    ];

    protected $casts = [
        'completion_date'        => 'date',
        'confirmed'              => 'boolean',
        'planned_quantity_kg'    => 'float',
        'planned_quantity_units' => 'integer',
        'current_order_state'    => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class, 'production_line_id');
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class, 'pallet_type_id');
    }

    public function shiftItems(): HasMany
    {
        return $this->hasMany(ShiftItem::class, 'order_id');
    }
}
