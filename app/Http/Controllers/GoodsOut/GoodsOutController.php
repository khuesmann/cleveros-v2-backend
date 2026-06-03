<?php

namespace App\Http\Controllers\GoodsOut;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsOut\GoodsOutResource;
use App\Models\GoodsOut;
use App\Models\GoodsOutLog;
use App\Models\GoodsOutStatus;
use App\Models\TemplateVariable;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

    public function downloadDeliveryNote(GoodsOut $goodsOut): \Symfony\Component\HttpFoundation\Response
    {
        if (! $goodsOut->delivery_note_template_id) {
            return response()->json(['message' => 'No delivery note template assigned.'], 422);
        }

        $goodsOut->load(['deliveryNoteTemplate', 'customerAddress', 'forwarder', 'products.palletType', 'products.saleable']);
        $goodsOut->products->each(function ($gop) {
            if ($gop->saleable instanceof \App\Models\Article) {
                $gop->saleable->load('articleName');
            }
        });

        $template = clone $goodsOut->deliveryNoteTemplate;
        $template->sender_address_line  = TemplateVariable::resolve($template->sender_address_line  ?? '');
        $template->right_column_content = TemplateVariable::resolve($template->right_column_content ?? '');
        $template->info_text            = TemplateVariable::resolve($template->info_text            ?? '');
        $logoPath = $template->logo_path
            ? Storage::disk('public')->path($template->logo_path)
            : null;

        $rows         = [];
        $totalUnits   = 0;
        $totalWeight  = 0.0;
        $totalPallets = 0;

        foreach ($goodsOut->products->sortBy('sequence_number') as $gop) {
            $saleable = $gop->saleable;

            if (! $saleable) {
                continue;
            }

            if ($saleable instanceof \App\Models\Product) {
                $name   = $saleable ? "{$saleable->product_number} — {$saleable->name}" : '—';
                $weight = $gop->ordered_amount * ($saleable?->weight_primary ?? 0);
            } else {
                $name   = $saleable
                    ? "{$saleable->article_number} — " . ($saleable->articleName?->name ?? '?')
                    : '—';
                $weight = $gop->ordered_amount
                    * ($saleable?->weight_primary ?? 0)
                    * ($saleable?->weight_conversion ?? 1);
            }

            $pallets = $gop->units_per_pallet > 0
                ? (int) ceil($gop->ordered_amount / $gop->units_per_pallet)
                : 0;

            $rows[] = [
                'pos'    => $gop->sequence_number,
                'name'   => $name,
                'units'  => $gop->ordered_amount,
                'weight' => round($weight, 2),
            ];

            $totalUnits   += $gop->ordered_amount;
            $totalWeight  += $weight;
            $totalPallets += $pallets;
        }

        $totals = [
            'units'   => $totalUnits,
            'weight'  => round($totalWeight, 2),
            'pallets' => $totalPallets,
        ];

        $pdf = Pdf::loadView('print.delivery-note.index', [
            'goodsOut' => $goodsOut,
            'template' => $template,
            'logoPath' => $logoPath,
            'rows'     => $rows,
            'totals'   => $totals,
        ]);

        if ($goodsOut->delivery_slip) {
            $slip     = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '-', $goodsOut->delivery_slip);
            $filename = "lieferschein-{$slip}.pdf";
        } else {
            $filename = "lieferschein-{$goodsOut->id}.pdf";
        }

        return $pdf->download($filename);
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
