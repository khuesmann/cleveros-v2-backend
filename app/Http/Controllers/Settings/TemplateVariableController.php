<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\TemplateVariableResource;
use App\Models\TemplateVariable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TemplateVariableController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return TemplateVariableResource::collection(
            TemplateVariable::orderBy('key')
                ->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key'   => 'required|regex:/^[a-z0-9_]+$/|max:100|unique:template_variables',
            'value' => 'required|string',
        ]);

        $variable = TemplateVariable::create($validated);

        return response()->json(['data' => new TemplateVariableResource($variable)], 201);
    }

    public function update(Request $request, TemplateVariable $templateVariable): JsonResponse
    {
        $validated = $request->validate([
            'key'   => 'required|regex:/^[a-z0-9_]+$/|max:100|unique:template_variables,key,'.$templateVariable->id,
            'value' => 'required|string',
        ]);

        $templateVariable->update($validated);

        return response()->json(['data' => new TemplateVariableResource($templateVariable->fresh())]);
    }

    public function destroy(TemplateVariable $templateVariable): JsonResponse
    {
        $templateVariable->delete();

        return response()->json(null, 204);
    }
}
