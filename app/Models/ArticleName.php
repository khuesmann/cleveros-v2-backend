<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ArticleName extends Model
{
    protected $fillable = ['name', 'weight_unit', 'is_rework', 'sub_type_id'];

    protected $casts = ['is_rework' => 'boolean'];

    public function subType(): BelongsTo
    {
        return $this->belongsTo(ArticleSubType::class, 'sub_type_id');
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'article_name_id');
    }
}
