<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Models\CompanySetting;
use App\Models\DeliveryNoteTemplate;
use App\Models\GoodsIn;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class GoodsInBestellungController extends Controller
{
    public function print(GoodsIn $goodsIn): Response|JsonResponse
    {
        $goodsIn->load([
            'deliveryNoteTemplate',
            'supplier',
            'articles.article.packagingName',
            'articles.article.articleName',
        ]);

        $template = $goodsIn->deliveryNoteTemplate
            ?? DeliveryNoteTemplate::where('is_default', true)->first();

        if (! $template) {
            return response()->json(['message' => 'No delivery note template assigned.'], 422);
        }

        $companySetting = CompanySetting::getInstance();
        $logoPath = $companySetting->logo_path
            ? Storage::disk('public')->path($companySetting->logo_path)
            : null;

        $rows = $goodsIn->articles->values()->map(function ($item, $index) {
            return [
                'pos'            => $index + 1,
                'article_number' => $item->article->article_number,
                'name'           => $item->article->articleName->name,
                'amount'         => $item->amount_of_units
                    . ($item->article->packagingName ? ' ' . $item->article->packagingName->name : ''),
            ];
        })->all();

        $pdf = Pdf::loadView('print.goods-in-bestellung.index', [
            'goodsIn'  => $goodsIn,
            'template' => $template,
            'logoPath' => $logoPath,
            'rows'     => $rows,
            'today'    => Carbon::today()->format('d.m.Y'),
        ]);

        return $pdf->download("bestellung-{$goodsIn->id}.pdf");
    }
}
