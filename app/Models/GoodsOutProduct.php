<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class GoodsOutProduct extends Model
{
    protected $fillable = [
        'goods_out_id', 'saleable_type', 'saleable_id',
        'pallet_type_id', 'ordered_amount', 'units_per_pallet',
        'is_external', 'sequence_number',
    ];

    protected $casts = ['ordered_amount' => 'float', 'is_external' => 'boolean'];

    public function goodsOut(): BelongsTo { return $this->belongsTo(GoodsOut::class, 'goods_out_id'); }
    public function palletType(): BelongsTo { return $this->belongsTo(PalletType::class, 'pallet_type_id'); }
    public function saleable(): MorphTo { return $this->morphTo(); }
}
