<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftEmployee extends Model
{
    protected $table = 'shift_employees';
    protected $fillable = ['shift_item_id', 'employee_id', 'work_step_id', 'start_time', 'end_time', 'break_minutes'];

    public function shiftItem(): BelongsTo { return $this->belongsTo(ShiftItem::class, 'shift_item_id'); }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class, 'employee_id'); }
    public function workStep(): BelongsTo { return $this->belongsTo(WorkStep::class, 'work_step_id'); }
}
