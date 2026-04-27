<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkStep extends Model
{
    protected $fillable = ['name', 'work_step_type_id'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(WorkStepType::class, 'work_step_type_id');
    }
}
