<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $fillable = ['slug', 'name', 'sort_number', 'is_external', 'location', 'spacers'];

    protected $casts = ['is_external' => 'boolean', 'spacers' => 'array'];

    public function rows(): HasMany
    {
        return $this->hasMany(WarehouseRow::class)->orderBy('sort_number');
    }
}
