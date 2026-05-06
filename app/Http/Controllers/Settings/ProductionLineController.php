<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ProductionLineResource;
use App\Models\ProductionLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductionLineController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ProductionLineResource::collection(ProductionLine::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $line = ProductionLine::create($validated);
        return response()->json(['data' => new ProductionLineResource($line)], 201);
    }

    public function show(ProductionLine $productionLine): JsonResponse
    {
        return response()->json(['data' => new ProductionLineResource($productionLine)]);
    }

    public function update(Request $request, ProductionLine $productionLine): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $productionLine->update($validated);
        return response()->json(['data' => new ProductionLineResource($productionLine)]);
    }

    public function destroy(ProductionLine $productionLine): JsonResponse
    {
        $productionLine->delete();
        return response()->json(null, 204);
    }
}
