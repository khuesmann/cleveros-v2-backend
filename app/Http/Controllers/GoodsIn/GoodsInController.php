<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsIn\GoodsInResource;
use App\Models\ArticlePrice;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInLog;
use App\Models\GoodsInStatus;
use App\Models\WarehouseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class GoodsInController extends Controller
{
    private function loadedGoodsIn(GoodsIn $goodsIn): GoodsIn
    {
        return $goodsIn->load(['supplier', 'status', 'articles.article.articleName', 'logs', 'deliveryNoteTemplate', 'haccp.supplier']);
    }

    private function upsertArticlePrice(GoodsIn $goodsIn, GoodsInArticle $article, float $pricePerUnit): void
    {
        $date = $goodsIn->delivery_date ?? $goodsIn->planned_delivery_date;

        if ($date === null) {
            return;
        }

        ArticlePrice::updateOrCreate(
            ['article_id' => $article->article_id, 'valid_from' => $date],
            ['price_in_cent' => (int) round($pricePerUnit * 100)]
        );
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = GoodsIn::with(['supplier', 'status'])->withCount('articles')->latest();

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                  ->orWhere('delivery_slip', 'like', "%{$search}%")
                  ->orWhereHas('status', fn ($s) => $s->where('name', 'like', "%{$search}%"));
            });
        }

        return GoodsInResource::collection($query->paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id'                       => 'required|integer|exists:suppliers,id',
            'delivery_note_template_id'         => 'nullable|integer|exists:delivery_note_templates,id',
            'planned_delivery_date'             => 'nullable|date',
            'delivery_date'                     => 'nullable|date',
            'delivery_slip'                     => 'nullable|string|max:255',
            'comment'                           => 'nullable|string',
            'articles'                          => 'nullable|array',
            'articles.*.article_id'             => 'required|integer|exists:articles,id',
            'articles.*.lot_number'             => 'nullable|string|max:100',
            'articles.*.mhd'                    => 'nullable|date',
            'articles.*.delivered_quantity'     => 'required|numeric|min:0',
            'articles.*.amount_of_units'        => 'required|integer|min:0',
            'articles.*.units_per_storage_area' => 'required|integer|min:1',
        ]);

        $openStatus = GoodsInStatus::where('code', 'open')->firstOrFail();

        $goodsIn = DB::transaction(function () use ($validated, $openStatus, $request) {
            $goodsIn = GoodsIn::create([
                'supplier_id'               => $validated['supplier_id'],
                'status_id'                 => $openStatus->id,
                'planned_delivery_date'     => $validated['planned_delivery_date'] ?? null,
                'delivery_date'             => $validated['delivery_date'] ?? null,
                'delivery_slip'             => $validated['delivery_slip'] ?? null,
                'comment'                   => $validated['comment'] ?? null,
                'delivery_note_template_id' => $validated['delivery_note_template_id'] ?? null,
            ]);

            foreach ($validated['articles'] ?? [] as $item) {
                GoodsInArticle::create([
                    'goods_in_id'            => $goodsIn->id,
                    'article_id'             => $item['article_id'],
                    'lot_number'             => $item['lot_number'] ?? null,
                    'mhd'                    => $item['mhd'] ?? null,
                    'delivered_quantity'     => $item['delivered_quantity'],
                    'amount_of_units'        => $item['amount_of_units'],
                    'units_per_storage_area' => $item['units_per_storage_area'],
                ]);
            }

            GoodsInLog::create([
                'goods_in_id' => $goodsIn->id,
                'user_id'     => $request->user()->id,
                'action'      => 'created',
                'description' => 'Goods in created',
            ]);

            return $goodsIn;
        });

        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))], 201);
    }

    public function show(GoodsIn $goodsIn): JsonResponse
    {
        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))]);
    }

    public function update(Request $request, GoodsIn $goodsIn): JsonResponse
    {
        $validated = $request->validate([
            'delivery_note_template_id' => 'nullable|integer|exists:delivery_note_templates,id',
            'planned_delivery_date'     => 'nullable|date',
            'delivery_date'             => 'nullable|date',
            'delivery_slip'             => 'nullable|string|max:255',
            'comment'                   => 'nullable|string',
        ]);

        $goodsIn->update($validated);

        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))]);
    }

    public function destroy(GoodsIn $goodsIn): JsonResponse
    {
        $goodsIn->delete();
        return response()->json(null, 204);
    }

    public function addArticle(Request $request, GoodsIn $goodsIn): JsonResponse
    {
        $validated = $request->validate([
            'article_id'             => 'required|integer|exists:articles,id',
            'lot_number'             => 'nullable|string|max:100',
            'mhd'                    => 'nullable|date',
            'delivered_quantity'     => 'required|numeric|min:0',
            'amount_of_units'        => 'required|integer|min:0',
            'units_per_storage_area' => 'required|integer|min:1',
            'price_per_unit'         => 'nullable|numeric|min:0',
        ]);

        $article = GoodsInArticle::create(array_merge(
            ['goods_in_id' => $goodsIn->id],
            collect($validated)->except('price_per_unit')->toArray()
        ));

        if (isset($validated['price_per_unit']) && $validated['price_per_unit'] !== null) {
            $this->upsertArticlePrice($goodsIn, $article, (float) $validated['price_per_unit']);
        }

        GoodsInLog::create([
            'goods_in_id' => $goodsIn->id,
            'user_id'     => $request->user()->id,
            'action'      => 'article_added',
            'description' => 'Article added',
        ]);

        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))]);
    }

    public function updateArticle(Request $request, GoodsIn $goodsIn, GoodsInArticle $article): JsonResponse
    {
        abort_if($article->goods_in_id !== $goodsIn->id, 404);

        $validated = $request->validate([
            'lot_number'             => 'nullable|string|max:100',
            'mhd'                    => 'nullable|date',
            'delivered_quantity'     => 'required|numeric|min:0',
            'amount_of_units'        => 'required|integer|min:0',
            'units_per_storage_area' => 'required|integer|min:1',
            'price_per_unit'         => 'nullable|numeric|min:0',
        ]);

        $article->update(collect($validated)->except('price_per_unit')->toArray());

        if (isset($validated['price_per_unit']) && $validated['price_per_unit'] !== null) {
            $this->upsertArticlePrice($goodsIn, $article, (float) $validated['price_per_unit']);
        }

        GoodsInLog::create([
            'goods_in_id' => $goodsIn->id,
            'user_id'     => $request->user()->id,
            'action'      => 'article_updated',
            'description' => 'Article updated',
        ]);

        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))]);
    }

    public function removeArticle(Request $request, GoodsIn $goodsIn, GoodsInArticle $article): JsonResponse
    {
        abort_if($article->goods_in_id !== $goodsIn->id, 404);

        $article->delete();

        GoodsInLog::create([
            'goods_in_id' => $goodsIn->id,
            'user_id'     => $request->user()->id,
            'action'      => 'article_removed',
            'description' => 'Article removed',
        ]);

        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))]);
    }

    public function assignSlots(Request $request, GoodsIn $goodsIn): JsonResponse
    {
        $validated = $request->validate([
            'assignments'                       => 'required|array|min:1',
            'assignments.*.goods_in_article_id' => 'required|integer|exists:goods_in_articles,id',
            'assignments.*.warehouse_slot_id'   => 'required|integer|exists:warehouse_slots,id',
        ]);

        DB::transaction(function () use ($validated, $goodsIn, $request) {
            foreach ($validated['assignments'] as $assignment) {
                $article = GoodsInArticle::findOrFail($assignment['goods_in_article_id']);
                abort_if($article->goods_in_id !== $goodsIn->id, 422, 'Article does not belong to this goods-in.');

                WarehouseItem::create([
                    'warehouse_slot_id' => $assignment['warehouse_slot_id'],
                    'item_type'         => GoodsInArticle::class,
                    'item_id'           => $article->id,
                    'amount'            => $article->delivered_quantity,
                ]);

                $article->update(['is_warehoused' => true]);
            }

            $allWarehoused = $goodsIn->articles()->where('is_warehoused', false)->doesntExist();
            if ($allWarehoused && $goodsIn->status->code === 'open') {
                $warehousedStatus = GoodsInStatus::where('code', 'warehoused')->firstOrFail();
                $goodsIn->update(['status_id' => $warehousedStatus->id]);

                GoodsInLog::create([
                    'goods_in_id' => $goodsIn->id,
                    'user_id'     => $request->user()->id,
                    'action'      => 'status_changed',
                    'description' => "Status changed to {$warehousedStatus->name}",
                ]);
            }

            GoodsInLog::create([
                'goods_in_id' => $goodsIn->id,
                'user_id'     => $request->user()->id,
                'action'      => 'articles_warehoused',
                'description' => count($validated['assignments']) . ' article(s) assigned to warehouse slots.',
            ]);
        });

        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))]);
    }

    public function advance(Request $request, GoodsIn $goodsIn): JsonResponse
    {
        $transitions = ['open' => 'warehoused', 'warehoused' => 'completed'];
        $currentCode = $goodsIn->status->code;

        if (!isset($transitions[$currentCode])) {
            return response()->json(['message' => 'No further status transition available.'], 422);
        }

        $nextStatus = GoodsInStatus::where('code', $transitions[$currentCode])->firstOrFail();
        $goodsIn->update(['status_id' => $nextStatus->id]);

        GoodsInLog::create([
            'goods_in_id' => $goodsIn->id,
            'user_id'     => $request->user()->id,
            'action'      => 'status_changed',
            'description' => "Status changed to {$nextStatus->name}",
        ]);

        return response()->json(['data' => new GoodsInResource($this->loadedGoodsIn($goodsIn))]);
    }
}
