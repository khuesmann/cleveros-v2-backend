<?php

namespace App\Http\Controllers\GoodsOut;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsOut\CollectivePickupItemResource;
use App\Http\Resources\GoodsOut\CollectivePickupResource;
use App\Http\Resources\GoodsOut\GoodsOutResource;
use App\Models\CollectivePickup;
use App\Models\CollectivePickupItem;
use App\Models\GoodsOut;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CollectivePickupController extends Controller
{
    private function loadedPickup(CollectivePickup $pickup): CollectivePickup
    {
        return $pickup->load([
            'forwarder',
            'items.goodsOut.customerAddress',
            'items.goodsOut.status',
        ]);
    }

    public function index(): AnonymousResourceCollection
    {
        return CollectivePickupResource::collection(
            CollectivePickup::with(['forwarder', 'items'])
                ->where('status', '!=', 'completed')
                ->latest()
                ->paginate(50)
        );
    }

    public function indexCompleted(): AnonymousResourceCollection
    {
        return CollectivePickupResource::collection(
            CollectivePickup::with(['forwarder', 'items'])
                ->where('status', 'completed')
                ->latest()
                ->paginate(50)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'forwarder_id' => 'required|integer|exists:forwarders,id',
        ]);

        $pickup = CollectivePickup::create(array_merge($validated, ['status' => 'open']));

        return response()->json(['data' => new CollectivePickupResource($pickup->load('forwarder'))], 201);
    }

    public function show(CollectivePickup $collectivePickup): JsonResponse
    {
        return response()->json(['data' => new CollectivePickupResource($this->loadedPickup($collectivePickup))]);
    }

    public function complete(CollectivePickup $collectivePickup): JsonResponse
    {
        $newStatus = $collectivePickup->status === 'completed' ? 'open' : 'completed';
        $collectivePickup->update([
            'status'        => $newStatus,
            'collection_at' => $newStatus === 'completed' ? now() : null,
        ]);

        return response()->json(['data' => new CollectivePickupResource($this->loadedPickup($collectivePickup))]);
    }

    public function destroy(CollectivePickup $collectivePickup): JsonResponse
    {
        $collectivePickup->delete();

        return response()->json(null, 204);
    }

    public function availableGoodsOuts(CollectivePickup $collectivePickup): JsonResponse
    {
        $assignedIds = CollectivePickupItem::pluck('goods_out_id');

        $goodsOuts = GoodsOut::with(['customerAddress', 'status'])
            ->where('forwarder_id', $collectivePickup->forwarder_id)
            ->whereNotIn('id', $assignedIds)
            ->whereHas('status', fn($q) => $q->where('code', '!=', 'completed'))
            ->orderByDesc('id')
            ->get();

        return response()->json(['data' => GoodsOutResource::collection($goodsOuts)]);
    }

    public function addItem(Request $request, CollectivePickup $collectivePickup): JsonResponse
    {
        $validated = $request->validate([
            'goods_out_id' => 'required|integer|exists:goods_outs,id',
        ]);

        if (CollectivePickupItem::where('goods_out_id', $validated['goods_out_id'])->exists()) {
            return response()->json(['message' => 'This goods-out is already part of a collective pickup.'], 422);
        }

        $item = CollectivePickupItem::create([
            'collective_pickup_id' => $collectivePickup->id,
            'goods_out_id'         => $validated['goods_out_id'],
        ]);

        $item->load(['goodsOut.customerAddress', 'goodsOut.status']);

        return response()->json(['data' => new CollectivePickupItemResource($item)], 201);
    }

    public function removeItem(CollectivePickup $collectivePickup, CollectivePickupItem $collectivePickupItem): JsonResponse
    {
        abort_if($collectivePickupItem->collective_pickup_id !== $collectivePickup->id, 404);
        $collectivePickupItem->delete();

        return response()->json(null, 204);
    }
}
