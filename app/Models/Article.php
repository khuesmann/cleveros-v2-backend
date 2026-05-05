<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\ArticlePrice;

class Article extends Model
{
    protected $fillable = [
        'article_number', 'supplier_id', 'article_name_id',
        'packaging_name_id', 'sub_type_id', 'weight_primary',
        'weight_unit', 'weight_conversion', 'allergenics',
    ];

    protected $casts = [
        'allergenics'       => 'array',
        'weight_primary'    => 'decimal:3',
        'weight_conversion' => 'decimal:6',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class, 'article_name_id');
    }

    public function packagingName(): BelongsTo
    {
        return $this->belongsTo(ArticlePackagingName::class, 'packaging_name_id');
    }

    public function subType(): BelongsTo
    {
        return $this->belongsTo(ArticleSubType::class, 'sub_type_id');
    }

    public function goodsInArticles(): HasMany
    {
        return $this->hasMany(GoodsInArticle::class, 'article_id');
    }

    public function articlePrices(): HasMany
    {
        return $this->hasMany(ArticlePrice::class, 'article_id');
    }
}
