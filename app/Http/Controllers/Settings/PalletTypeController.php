<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\PalletTypeResource;
use App\Models\PalletType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PalletTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return PalletTypeResource::collection(PalletType::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'       => 'required|string|max:255',
            'is_mixable' => 'boolean',
            'color'      => 'nullable|string|max:50',
        ]);
        $model = PalletType::create($validated);
        return response()->json(['data' => new PalletTypeResource($model)], 201);
    }

    public function show(PalletType $palletType): JsonResponse
    {
        return response()->json(['data' => new PalletTypeResource($palletType)]);
    }

    public function update(Request $request, PalletType $palletType): JsonResponse
    {
        $validated = $request->validate([
            'name'       => 'required|string|max:255',
            'is_mixable' => 'boolean',
            'color'      => 'nullable|string|max:50',
        ]);
        $palletType->update($validated);
        return response()->json(['data' => new PalletTypeResource($palletType)]);
    }

    public function destroy(PalletType $palletType): JsonResponse
    {
        $palletType->delete();
        return response()->json(null, 204);
    }
}
