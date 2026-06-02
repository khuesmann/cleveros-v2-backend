<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftItem extends Model
{
    protected $fillable = [
        'order_id', 'shift_type_id', 'shift_state_id', 'shift_date',
        'mhd', 'charge', 'amount', 'planned_quantity_units',
        'planned_quantity_kg', 'waste_mixture', 'waste_fruits',
        'gas', 'start_time', 'total_costs', 'labor_cost',
    ];

    protected $casts = [
        'shift_date'          => 'date',
        'mhd'                 => 'date',
        'total_costs'         => 'array',
        'amount'              => 'float',
        'planned_quantity_kg' => 'float',
        'waste_mixture'       => 'float',
        'waste_fruits'        => 'float',
        'gas'                 => 'float',
        'labor_cost'          => 'integer',
    ];

    public function order(): BelongsTo { return $this->belongsTo(Order::class, 'order_id'); }
    public function shiftType(): BelongsTo { return $this->belongsTo(ShiftType::class, 'shift_type_id'); }
    public function shiftState(): BelongsTo { return $this->belongsTo(ShiftState::class, 'shift_state_id'); }
    public function mixtures(): HasMany { return $this->hasMany(ShiftItemMixture::class, 'shift_item_id'); }
    public function fruits(): HasMany { return $this->hasMany(ShiftItemFruit::class, 'shift_item_id'); }
    public function brines(): HasMany { return $this->hasMany(ShiftItemBrine::class, 'shift_item_id'); }
    public function packagings(): HasMany { return $this->hasMany(ShiftItemPackaging::class, 'shift_item_id'); }
    public function orderProducts(): HasMany { return $this->hasMany(OrderProduct::class, 'shift_item_id'); }
    public function employees(): HasMany { return $this->hasMany(ShiftEmployee::class, 'shift_item_id'); }
    public function sfMixtures(): HasMany { return $this->hasMany(ShiftItemSemiFinishedProductMixture::class, 'shift_item_id'); }
    public function storedProducts(): HasMany { return $this->hasMany(ShiftItemStoredProduct::class, 'shift_item_id'); }
    public function weightControls(): HasMany { return $this->hasMany(ShiftItemWeightControl::class, 'shift_item_id')->orderBy('id'); }
    public function productHaccps(): HasMany { return $this->hasMany(ShiftItemProductHaccp::class, 'shift_item_id')->orderBy('time'); }
}

