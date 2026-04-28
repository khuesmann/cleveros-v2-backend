<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftType extends Model
{
    protected $fillable = ['code', 'name', 'start_time', 'end_time', 'break_minutes'];

    public function shiftItems(): HasMany
    {
        return $this->hasMany(ShiftItem::class, 'shift_type_id');
    }
}
