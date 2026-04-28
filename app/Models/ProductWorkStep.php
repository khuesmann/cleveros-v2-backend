<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductWorkStep extends Model
{
    protected $fillable = ['product_id', 'work_step_id', 'sort_number'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function workStep(): BelongsTo
    {
        return $this->belongsTo(WorkStep::class, 'work_step_id');
    }
}
