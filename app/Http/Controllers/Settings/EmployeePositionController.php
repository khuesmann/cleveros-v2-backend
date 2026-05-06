<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\EmployeePositionResource;
use App\Models\EmployeePosition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EmployeePositionController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return EmployeePositionResource::collection(EmployeePosition::paginate(min((int) request()->query('per_page', 25), 2000)));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'hourly_rate' => 'required|integer|min:0',
        ]);

        $position = EmployeePosition::create($validated);

        return response()->json(['data' => new EmployeePositionResource($position)], 201);
    }

    public function show(EmployeePosition $employeePosition): JsonResponse
    {
        return response()->json(['data' => new EmployeePositionResource($employeePosition)]);
    }

    public function update(Request $request, EmployeePosition $employeePosition): JsonResponse
    {
        $validated = $request->validate([
            'name'        => 'required|string|max:255',
            'hourly_rate' => 'required|integer|min:0',
        ]);

        $employeePosition->update($validated);

        return response()->json(['data' => new EmployeePositionResource($employeePosition)]);
    }

    public function destroy(EmployeePosition $employeePosition): JsonResponse
    {
        $employeePosition->delete();
        return response()->json(null, 204);
    }
}
