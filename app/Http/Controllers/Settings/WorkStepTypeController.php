<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\WorkStepTypeResource;
use App\Models\WorkStepType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WorkStepTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return WorkStepTypeResource::collection(WorkStepType::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $model = WorkStepType::create($validated);
        return response()->json(['data' => new WorkStepTypeResource($model)], 201);
    }

    public function show(WorkStepType $workStepType): JsonResponse
    {
        return response()->json(['data' => new WorkStepTypeResource($workStepType)]);
    }

    public function update(Request $request, WorkStepType $workStepType): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $workStepType->update($validated);
        return response()->json(['data' => new WorkStepTypeResource($workStepType)]);
    }

    public function destroy(WorkStepType $workStepType): JsonResponse
    {
        $workStepType->delete();
        return response()->json(null, 204);
    }
}
