<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Http\Resources\Orders\OrderResource;
use App\Models\GoodsInArticle;
use App\Models\Order;
use App\Models\WarehouseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    private function loadedOrder(Order $order): Order
    {
        return $order->load(['product', 'productionLine', 'palletType', 'shiftItems.shiftState']);
    }

    public function index(): AnonymousResourceCollection
    {
        return OrderResource::collection(
            Order::with(['product', 'productionLine', 'palletType'])
                ->withCount('shiftItems')
                ->orderBy('sort_number')
                ->paginate(25)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number'           => 'required|string|max:100|unique:orders,order_number',
            'product_id'             => 'required|integer|exists:products,id',
            'production_line_id'     => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'         => 'nullable|integer|exists:pallet_types,id',
            'planned_quantity_units' => 'nullable|integer|min:0',
            'planned_quantity_kg'    => 'nullable|numeric|min:0',
            'completion_date'        => 'nullable|date',
            'customer_order_number'  => 'nullable|string|max:255',
            'sort_number'            => 'nullable|integer|min:0',
        ]);

        $order = Order::create($validated);
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))], 201);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))]);
    }

    public function update(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'order_number'           => ['required', 'string', 'max:100', Rule::unique('orders', 'order_number')->ignore($order->id)],
            'production_line_id'     => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'         => 'nullable|integer|exists:pallet_types,id',
            'planned_quantity_units' => 'nullable|integer|min:0',
            'planned_quantity_kg'    => 'nullable|numeric|min:0',
            'completion_date'        => 'nullable|date',
            'customer_order_number'  => 'nullable|string|max:255',
            'sort_number'            => 'nullable|integer|min:0',
        ]);

        $order->update($validated);
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))]);
    }

    public function destroy(Order $order): JsonResponse
    {
        if ($order->shiftItems()->exists()) {
            return response()->json(['message' => 'Cannot delete an order that has shifts.'], 422);
        }
        $order->delete();
        return response()->json(null, 204);
    }

    public function confirm(Order $order): JsonResponse
    {
        DB::table('orders')->where('id', $order->id)->update(['confirmed' => DB::raw('NOT confirmed')]);
        $order->refresh();
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))]);
    }

    public function needs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from' => 'required|date',
            'to'   => 'required|date|after_or_equal:from',
        ]);

        $orders = Order::query()
            ->where('confirmed', true)
            ->where('current_order_state', '<', 3) // states: 1 = Planned, 2 = In Production; exclude 3 = Completed
            ->whereBetween('completion_date', [$validated['from'], $validated['to']])
            ->with(['shiftItems', 'product.recipe.recipeArticles.articleName'])
            ->get();

        // Accumulate needs keyed by article_name_id
        $needs = collect(); // article_name_id => [ article_name, weight_unit, needed, orders[] ]

        foreach ($orders as $order) {
            if (! $order->product?->recipe) {
                continue;
            }

            $committedUnits  = $order->shiftItems->sum('planned_quantity_units');
            $remainingUnits  = max(0, $order->planned_quantity_units - $committedUnits);

            foreach ($order->product->recipe->recipeArticles as $ra) {
                $nameId = $ra->article_name_id;
                if (! $needs->has($nameId)) {
                    $needs->put($nameId, [
                        'article_name_id' => $nameId,
                        'article_name'    => $ra->articleName->name,
                        'weight_unit'     => $ra->articleName->weight_unit,
                        'needed'          => 0.0,
                        'in_stock'        => 0.0,
                        'diff'            => 0.0,
                        'orders'          => [],
                    ]);
                }

                $needed = $remainingUnits * $ra->planned_amount_units;
                $entry  = $needs->get($nameId);
                $entry['needed'] += $needed;
                $entry['orders'][] = [
                    'order_id'        => $order->id,
                    'order_number'    => $order->order_number,
                    'product_name'    => $order->product->name,
                    'completion_date' => $order->completion_date?->toDateString(),
                    'needed'          => $needed,
                ];
                $needs->put($nameId, $entry);
            }
        }

        // Fetch warehouse stock for all article names in one query
        if ($needs->isNotEmpty()) {
            $stockRows = WarehouseItem::query()
                ->where('item_type', GoodsInArticle::class)
                ->whereHasMorph('item', [GoodsInArticle::class], function ($q) use ($needs) {
                    $q->whereHas('article', fn ($aq) =>
                        $aq->whereIn('article_name_id', $needs->keys())
                    );
                })
                ->with(['item.article'])
                ->get()
                ->groupBy(fn ($wi) => $wi->item->article->article_name_id);

            foreach ($stockRows as $nameId => $items) {
                if ($needs->has($nameId)) {
                    $entry             = $needs->get($nameId);
                    $entry['in_stock'] = $items->sum(fn ($wi) => max(0.0, (float) $wi->amount - (float) $wi->reserved - (float) $wi->blocked));
                    $needs->put($nameId, $entry);
                }
            }
        }

        // Compute diff for all rows in one pass
        $needs->transform(function ($entry) {
            $entry['diff'] = $entry['in_stock'] - $entry['needed'];
            return $entry;
        });

        // Sort: shortfalls first (diff ascending), then by article name
        $sorted = $needs->values()->sortBy([
            fn ($a, $b) => $a['diff'] <=> $b['diff'],
            fn ($a, $b) => $a['article_name'] <=> $b['article_name'],
        ])->values();

        return response()->json([
            'data' => $sorted,
            'meta' => [
                'order_count'    => $orders->count(),
                'article_count'  => $sorted->count(),
                'shortfall_count'=> $sorted->where('diff', '<', 0)->count(),
            ],
        ]);
    }
}
