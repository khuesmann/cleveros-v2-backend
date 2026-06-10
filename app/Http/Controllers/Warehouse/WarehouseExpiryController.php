<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\GoodsInArticle;
use App\Models\OrderProduct;
use App\Models\WarehouseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class WarehouseExpiryController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $days      = max(0, (int) request('days', 30));
        $today     = Carbon::today();
        $threshold = $today->copy()->addDays($days);

        $items = WarehouseItem::with([
            'slot.column.row.warehouse',
            'item' => fn ($m) => $m->morphWith([
                GoodsInArticle::class => ['article.articleName.subType'],
                OrderProduct::class   => ['shiftItem'],
            ]),
        ])->get();

        $expired  = [];
        $expiring = [];

        foreach ($items as $wi) {
            $mhd = $this->resolveMhd($wi);
            if ($mhd === null) {
                continue;
            }

            $entry = $this->buildEntry($wi, $mhd);

            if ($mhd->lt($today)) {
                $expired[] = $entry;
            } elseif ($mhd->lte($threshold)) {
                $expiring[] = $entry;
            }
        }

        usort($expired,  fn ($a, $b) => $a['mhd'] <=> $b['mhd']);
        usort($expiring, fn ($a, $b) => $a['mhd'] <=> $b['mhd']);

        return response()->json(compact('expired', 'expiring'));
    }

    private function resolveMhd(WarehouseItem $wi): ?Carbon
    {
        if ($wi->item instanceof GoodsInArticle) {
            return $wi->item->mhd instanceof Carbon ? $wi->item->mhd : null;
        }
        if ($wi->item instanceof OrderProduct) {
            $mhd = $wi->item->shiftItem?->mhd;
            return $mhd instanceof Carbon ? $mhd : null;
        }
        return null;
    }

    private function buildEntry(WarehouseItem $wi, Carbon $mhd): array
    {
        $slot      = $wi->slot;
        $warehouse = $slot?->column?->row?->warehouse;

        if ($wi->item instanceof GoodsInArticle) {
            return [
                'id'              => $wi->id,
                'article_name'    => $wi->item->article?->articleName?->name,
                'article_number'  => $wi->item->article?->article_number,
                'lot_number'      => $wi->item->lot_number,
                'mhd'             => $mhd->toDateString(),
                'amount'          => $wi->amount,
                'weight_unit'     => $wi->item->article?->weight_unit,
                'amount_of_units' => $wi->item->amount_of_units,
                'slot_code'       => $slot?->code,
                'slot_name'       => $slot?->name,
                'warehouse_name'  => $warehouse?->name,
                'goods_in_id'     => $wi->item->goods_in_id,
                'order_id'        => null,
                'shift_item_id'   => null,
                'color'           => $wi->item->article?->articleName?->subType?->color,
                'reserved'        => $wi->reserved > 0,
                'blocked'         => $wi->blocked > 0,
            ];
        }

        // OrderProduct
        $shiftItem = $wi->item->shiftItem;
        return [
            'id'              => $wi->id,
            'article_name'    => null,
            'article_number'  => null,
            'lot_number'      => null,
            'mhd'             => $mhd->toDateString(),
            'amount'          => $wi->amount,
            'weight_unit'     => null,
            'amount_of_units' => null,
            'slot_code'       => $slot?->code,
            'slot_name'       => $slot?->name,
            'warehouse_name'  => $warehouse?->name,
            'goods_in_id'     => null,
            'order_id'        => $shiftItem?->order_id,
            'shift_item_id'   => $shiftItem?->id,
            'color'           => null,
            'reserved'        => $wi->reserved > 0,
            'blocked'         => $wi->blocked > 0,
        ];
    }
}
