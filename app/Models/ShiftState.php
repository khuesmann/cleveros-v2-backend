<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftState extends Model
{
    protected $fillable = ['code', 'name'];

    public function shiftItems(): HasMany
    {
        return $this->hasMany(ShiftItem::class, 'shift_state_id');
    }
}
