<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\LegalFormResource;
use App\Models\LegalForm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class LegalFormController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return LegalFormResource::collection(LegalForm::orderBy('name')->paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $model = LegalForm::create($validated);
        return response()->json(['data' => new LegalFormResource($model)], 201);
    }

    public function show(LegalForm $legalForm): JsonResponse
    {
        return response()->json(['data' => new LegalFormResource($legalForm)]);
    }

    public function update(Request $request, LegalForm $legalForm): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $legalForm->update($validated);
        return response()->json(['data' => new LegalFormResource($legalForm)]);
    }

    public function destroy(LegalForm $legalForm): JsonResponse
    {
        $legalForm->delete();
        return response()->json(null, 204);
    }
}
