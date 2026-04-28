<?php

namespace App\Models;

use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'product_number', 'name', 'recipe_id', 'production_line_id',
        'pallet_type_id', 'article_sub_type_id', 'mhd_days',
        'work_shift_capacity', 'weight_primary', 'price_per_kg_in_cent',
        'is_archived', 'photo_path', 'default_loss_mixture',
        'default_loss_fruits', 'default_loss_packaging',
    ];

    protected $casts = [
        'is_archived'            => 'boolean',
        'weight_primary'         => 'float',
        'default_loss_mixture'   => 'float',
        'default_loss_fruits'    => 'float',
        'default_loss_packaging' => 'float',
    ];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class, 'recipe_id');
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class, 'production_line_id');
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class, 'pallet_type_id');
    }

    public function articleSubType(): BelongsTo
    {
        return $this->belongsTo(ArticleSubType::class, 'article_sub_type_id');
    }

    public function workSteps(): HasMany
    {
        return $this->hasMany(ProductWorkStep::class, 'product_id')->orderBy('sort_number');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'product_id');
    }
}
