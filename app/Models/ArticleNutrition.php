<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleNutrition extends Model
{
    protected $fillable = [
        'article_id',
        'energy_kj',
        'energy_kcal',
        'fat',
        'saturated_fat',
        'carbohydrates',
        'sugar',
        'fiber',
        'protein',
        'salt',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }
}
