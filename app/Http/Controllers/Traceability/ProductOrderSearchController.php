<?php

namespace App\Http\Controllers\Traceability;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductOrderSearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('orders as o')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->where(function ($query) use ($q) {
                $query->where('p.name', 'like', "%{$q}%")
                      ->orWhere('p.product_number', 'like', "%{$q}%");
            })
            ->select(
                'o.id as order_id',
                'o.order_number',
                'p.id as product_id',
                'p.name as product_name',
                'p.product_number'
            )
            ->orderByDesc('o.id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $rows]);
    }
}
