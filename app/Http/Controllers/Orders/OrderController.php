<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Http\Resources\Orders\OrderResource;
use App\Models\Order;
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
}
