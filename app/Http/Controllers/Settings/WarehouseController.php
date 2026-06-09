<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\WarehouseResource;
use App\Models\Warehouse;
use App\Models\WarehouseColumn;
use App\Models\WarehouseRow;
use App\Models\WarehouseSlot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function index(): JsonResponse
    {
        $query = Warehouse::query()->orderBy('sort_number');

        if (request()->boolean('with_items')) {
            $query->with([
                'rows.columns.slots.items',
                'rows.columns.slots.items.item' => fn ($m) => $m->morphWith([
                    \App\Models\GoodsInArticle::class => ['article.articleName.subType'],
                    \App\Models\OrderProduct::class   => ['shiftItem'],
                ]),
            ]);
        } else {
            $query->with('rows.columns.slots');
        }

        $warehouses = $query->get();

        return response()->json([
            'data' => WarehouseResource::collection($warehouses),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'warehouses'                                          => 'present|array',
            'warehouses.*.id'                                     => 'nullable|integer',
            'warehouses.*.slug'                                   => 'required|string|max:255',
            'warehouses.*.name'                                   => 'required|string|max:255',
            'warehouses.*.sort_number'                            => 'required|integer',
            'warehouses.*.is_external'                            => 'required|boolean',
            'warehouses.*.location'                               => 'nullable|string|max:500',
            'warehouses.*.spacers'                                => 'nullable|array',
            'warehouses.*.spacers.rows'                           => 'nullable|array',
            'warehouses.*.spacers.rows.*'                         => 'integer|min:0',
            'warehouses.*.spacers.cols'                           => 'nullable|array',
            'warehouses.*.spacers.cols.*'                         => 'integer|min:0',
            'warehouses.*.rows'                                   => 'array',
            'warehouses.*.rows.*.id'                              => 'nullable|integer',
            'warehouses.*.rows.*.name'                            => 'required|string|max:255',
            'warehouses.*.rows.*.sort_number'                     => 'required|integer',
            'warehouses.*.rows.*.columns'                         => 'array',
            'warehouses.*.rows.*.columns.*.id'                    => 'nullable|integer',
            'warehouses.*.rows.*.columns.*.name'                  => 'required|string|max:255',
            'warehouses.*.rows.*.columns.*.sort_number'           => 'required|integer',
            'warehouses.*.rows.*.columns.*.slots'                 => 'array',
            'warehouses.*.rows.*.columns.*.slots.*.id'            => 'nullable|integer',
            'warehouses.*.rows.*.columns.*.slots.*.name'          => 'required|string|max:255',
            'warehouses.*.rows.*.columns.*.slots.*.code'          => 'nullable|string|max:50',
        ]);

        $keptWarehouseIds = collect($validated['warehouses'])->pluck('id')->filter()->values()->all();
        Warehouse::whereNotIn('id', $keptWarehouseIds)->delete();

        foreach ($validated['warehouses'] as $wData) {
            $warehouse = $wData['id']
                ? Warehouse::findOrFail($wData['id'])
                : new Warehouse();

            $warehouse->fill([
                'slug'        => $wData['slug'],
                'name'        => $wData['name'],
                'sort_number' => $wData['sort_number'],
                'is_external' => $wData['is_external'],
                'location'    => $wData['location'] ?? null,
                'spacers'     => $wData['spacers'] ?? null,
            ])->save();

            $keptRowIds = collect($wData['rows'] ?? [])->pluck('id')->filter()->values()->all();
            $warehouse->rows()->whereNotIn('id', $keptRowIds)->delete();

            foreach ($wData['rows'] ?? [] as $rData) {
                $row = $rData['id']
                    ? WarehouseRow::findOrFail($rData['id'])
                    : new WarehouseRow();

                $row->fill([
                    'warehouse_id' => $warehouse->id,
                    'name'         => $rData['name'],
                    'sort_number'  => $rData['sort_number'],
                ])->save();

                $keptColIds = collect($rData['columns'] ?? [])->pluck('id')->filter()->values()->all();
                $row->columns()->whereNotIn('id', $keptColIds)->delete();

                foreach ($rData['columns'] ?? [] as $cData) {
                    $col = $cData['id']
                        ? WarehouseColumn::findOrFail($cData['id'])
                        : new WarehouseColumn();

                    $col->fill([
                        'warehouse_row_id' => $row->id,
                        'name'             => $cData['name'],
                        'sort_number'      => $cData['sort_number'],
                    ])->save();

                    $keptSlotIds = collect($cData['slots'] ?? [])->pluck('id')->filter()->values()->all();
                    $col->slots()->whereNotIn('id', $keptSlotIds)->delete();

                    foreach ($cData['slots'] ?? [] as $sData) {
                        $slot = $sData['id']
                            ? WarehouseSlot::findOrFail($sData['id'])
                            : new WarehouseSlot();

                        $slot->fill([
                            'warehouse_column_id' => $col->id,
                            'name'                => $sData['name'],
                            'code'                => $sData['code'] ?? null,
                        ])->save();
                    }
                }
            }
        }

        $warehouses = Warehouse::with([
                'rows.columns.slots.items',
                'rows.columns.slots.items.item' => fn ($m) => $m->morphWith([
                    \App\Models\GoodsInArticle::class => ['article.articleName.subType'],
                    \App\Models\OrderProduct::class   => ['shiftItem'],
                ]),
            ])
            ->orderBy('sort_number')
            ->get();

        return response()->json([
            'data' => WarehouseResource::collection($warehouses),
        ]);
    }
}
