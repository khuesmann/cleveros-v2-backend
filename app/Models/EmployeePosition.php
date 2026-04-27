<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmployeePosition extends Model
{
    protected $fillable = ['name', 'hourly_rate'];

    protected $casts = ['hourly_rate' => 'integer'];

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'shift_position_id');
    }
}
