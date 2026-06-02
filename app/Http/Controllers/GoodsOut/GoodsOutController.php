<?php

namespace App\Http\Controllers\GoodsOut;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsOut\GoodsOutResource;
use App\Models\GoodsOut;
use App\Models\GoodsOutLog;
use App\Models\GoodsOutStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class GoodsOutController extends Controller
{
    private function loadedGoodsOut(GoodsOut $goodsOut): GoodsOut
    {
        $goodsOut->load(['customerAddress', 'forwarder', 'status', 'deliveryNoteTemplate', 'logs.user', 'products.saleable', 'products.palletType']);

        $goodsOut->products->each(function ($product) {
            if ($product->saleable instanceof \App\Models\Article) {
                $product->saleable->load('articleName');
            }
        });

        return $goodsOut;
    }

    public function index(): AnonymousResourceCollection
    {
        return GoodsOutResource::collection(
            GoodsOut::with(['customerAddress', 'forwarder', 'deliveryNoteTemplate', 'status', 'products'])
                ->latest()
                ->paginate(25)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_address_id'   => 'required|integer|exists:customer_addresses,id',
            'forwarder_id'          => 'nullable|integer|exists:forwarders,id',
            'delivery_note_template_id' => 'nullable|integer|exists:delivery_note_templates,id',
            'delivery_slip'             => 'nullable|string|max:255',
            'collection_at'             => 'nullable|date',
            'delivery_at'               => 'nullable|date',
            'customer_order_number'     => 'nullable|string|max:255',
        ]);

        $openStatus = GoodsOutStatus::where('code', 'open')->firstOrFail();

        $goodsOut = DB::transaction(function () use ($validated, $openStatus, $request) {
            $goodsOut = GoodsOut::create([
                'customer_address_id'   => $validated['customer_address_id'],
                'forwarder_id'              => $validated['forwarder_id'] ?? null,
                'goods_out_status_id'       => $openStatus->id,
                'delivery_note_template_id' => $validated['delivery_note_template_id'] ?? null,
                'delivery_slip'         => $validated['delivery_slip'] ?? null,
                'collection_at'         => $validated['collection_at'] ?? null,
                'delivery_at'           => $validated['delivery_at'] ?? null,
                'customer_order_number' => $validated['customer_order_number'] ?? null,
            ]);

            GoodsOutLog::create([
                'goods_out_id' => $goodsOut->id,
                'user_id'      => $request->user()->id,
                'action'       => 'created',
                'description'  => 'Goods out created',
            ]);

            return $goodsOut;
        });

        return response()->json(['data' => new GoodsOutResource($this->loadedGoodsOut($goodsOut))], 201);
    }

    public function show(GoodsOut $goodsOut): JsonResponse
    {
        return response()->json(['data' => new GoodsOutResource($this->loadedGoodsOut($goodsOut))]);
    }

    public function update(Request $request, GoodsOut $goodsOut): JsonResponse
    {
        $validated = $request->validate([
            'forwarder_id'              => 'nullable|integer|exists:forwarders,id',
            'delivery_note_template_id' => 'nullable|integer|exists:delivery_note_templates,id',
            'delivery_slip'         => 'nullable|string|max:255',
            'collection_at'         => 'nullable|date',
            'delivery_at'           => 'nullable|date',
            'customer_order_number' => 'nullable|string|max:255',
        ]);

        $goodsOut->update($validated);

        return response()->json(['data' => new GoodsOutResource($this->loadedGoodsOut($goodsOut))]);
    }

    public function destroy(GoodsOut $goodsOut): JsonResponse
    {
        $goodsOut->delete();
        return response()->json(null, 204);
    }

    public function advance(Request $request, GoodsOut $goodsOut): JsonResponse
    {
        $transitions = ['open' => 'packed', 'packed' => 'completed'];
        $goodsOut->load('status');
        $currentCode = $goodsOut->status->code;

        if (!isset($transitions[$currentCode])) {
            return response()->json(['message' => 'No further status transition available.'], 422);
        }

        $nextStatus = GoodsOutStatus::where('code', $transitions[$currentCode])->firstOrFail();

        $goodsOut->update(['goods_out_status_id' => $nextStatus->id]);

        GoodsOutLog::create([
            'goods_out_id' => $goodsOut->id,
            'user_id'      => $request->user()->id,
            'action'       => 'status_changed',
            'description'  => "Status changed to {$nextStatus->name}",
        ]);

        return response()->json(['data' => new GoodsOutResource($this->loadedGoodsOut($goodsOut))]);
    }
}
