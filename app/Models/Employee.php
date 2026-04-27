<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Employee extends Model
{
    protected $fillable = ['name', 'shift_position_id', 'user_id'];

    public function position(): BelongsTo
    {
        return $this->belongsTo(EmployeePosition::class, 'shift_position_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
