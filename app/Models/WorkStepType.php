<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkStepType extends Model
{
    protected $fillable = ['name'];

    public function workSteps(): HasMany
    {
        return $this->hasMany(WorkStep::class, 'work_step_type_id');
    }
}
