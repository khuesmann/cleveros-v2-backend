<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\WorkStepResource;
use App\Models\WorkStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WorkStepController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return WorkStepResource::collection(
            WorkStep::with('type')->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'             => 'required|string|max:255',
            'work_step_type_id'=> 'required|integer|exists:work_step_types,id',
        ]);
        $model = WorkStep::create($validated);
        return response()->json(['data' => new WorkStepResource($model->load('type'))], 201);
    }

    public function show(WorkStep $workStep): JsonResponse
    {
        return response()->json(['data' => new WorkStepResource($workStep->load('type'))]);
    }

    public function update(Request $request, WorkStep $workStep): JsonResponse
    {
        $validated = $request->validate([
            'name'             => 'required|string|max:255',
            'work_step_type_id'=> 'required|integer|exists:work_step_types,id',
        ]);
        $workStep->update($validated);
        return response()->json(['data' => new WorkStepResource($workStep->load('type'))]);
    }

    public function destroy(WorkStep $workStep): JsonResponse
    {
        $workStep->delete();
        return response()->json(null, 204);
    }
}
