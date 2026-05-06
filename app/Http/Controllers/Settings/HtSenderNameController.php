<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\HtSenderNameResource;
use App\Models\HtSenderName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HtSenderNameController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return HtSenderNameResource::collection(HtSenderName::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'name'        => 'required|string|max:255',
        ]);

        $htSenderName = HtSenderName::create($validated);

        return response()->json(['data' => new HtSenderNameResource($htSenderName)], 201);
    }

    public function show(HtSenderName $htSenderName): JsonResponse
    {
        return response()->json(['data' => new HtSenderNameResource($htSenderName)]);
    }

    public function update(Request $request, HtSenderName $htSenderName): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => 'required|integer|exists:customers,id',
            'name'        => 'required|string|max:255',
        ]);

        $htSenderName->update($validated);

        return response()->json(['data' => new HtSenderNameResource($htSenderName)]);
    }

    public function destroy(HtSenderName $htSenderName): JsonResponse
    {
        $htSenderName->delete();
        return response()->json(null, 204);
    }
}
