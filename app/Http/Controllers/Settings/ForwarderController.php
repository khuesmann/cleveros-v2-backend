<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ForwarderResource;
use App\Models\Forwarder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ForwarderController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ForwarderResource::collection(Forwarder::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $model = Forwarder::create($validated);
        return response()->json(['data' => new ForwarderResource($model)], 201);
    }

    public function show(Forwarder $forwarder): JsonResponse
    {
        return response()->json(['data' => new ForwarderResource($forwarder)]);
    }

    public function update(Request $request, Forwarder $forwarder): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $forwarder->update($validated);
        return response()->json(['data' => new ForwarderResource($forwarder)]);
    }

    public function destroy(Forwarder $forwarder): JsonResponse
    {
        $forwarder->delete();
        return response()->json(null, 204);
    }
}
