<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeArticle extends Model
{
    protected $fillable = [
        'recipe_id', 'article_name_id', 'supplier_id',
        'usage_type', 'sort_number', 'planned_amount_units',
    ];

    protected $casts = ['planned_amount_units' => 'float'];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class, 'recipe_id');
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class, 'article_name_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
