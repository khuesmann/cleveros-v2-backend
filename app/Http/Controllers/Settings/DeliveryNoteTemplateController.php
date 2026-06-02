<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\DeliveryNoteTemplateResource;
use App\Models\DeliveryNoteTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;

class DeliveryNoteTemplateController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return DeliveryNoteTemplateResource::collection(
            DeliveryNoteTemplate::paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'                 => 'required|string|max:255',
            'is_default'           => 'boolean',
            'logo'                 => 'nullable|file|mimes:jpg,jpeg,png,svg|max:2048',
            'sender_address_line'  => 'nullable|string|max:500',
            'right_column_content' => 'nullable|string',
            'info_text'            => 'nullable|string',
        ]);

        if ($validated['is_default'] ?? false) {
            DeliveryNoteTemplate::where('is_default', true)->update(['is_default' => false]);
        }

        // 'logo' key is not in $fillable — Eloquent silently ignores it
        $template = DeliveryNoteTemplate::create($validated);

        if ($request->hasFile('logo')) {
            $ext  = $request->file('logo')->getClientOriginalExtension();
            $dir  = 'tenants/' . tenant('id') . "/delivery-note-templates/{$template->id}";
            $path = Storage::disk('public')->putFileAs($dir, $request->file('logo'), "logo.{$ext}");
            $template->update(['logo_path' => $path]);
        }

        return response()->json(['data' => new DeliveryNoteTemplateResource($template->fresh())], 201);
    }

    public function show(DeliveryNoteTemplate $deliveryNoteTemplate): JsonResponse
    {
        return response()->json(['data' => new DeliveryNoteTemplateResource($deliveryNoteTemplate)]);
    }

    public function update(Request $request, DeliveryNoteTemplate $deliveryNoteTemplate): JsonResponse
    {
        $validated = $request->validate([
            'name'                 => 'required|string|max:255',
            'is_default'           => 'boolean',
            'logo'                 => 'nullable|file|mimes:jpg,jpeg,png,svg|max:2048',
            'sender_address_line'  => 'nullable|string|max:500',
            'right_column_content' => 'nullable|string',
            'info_text'            => 'nullable|string',
        ]);

        if ($validated['is_default'] ?? false) {
            DeliveryNoteTemplate::where('id', '!=', $deliveryNoteTemplate->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);
        }

        if ($request->hasFile('logo')) {
            if ($deliveryNoteTemplate->logo_path) {
                Storage::disk('public')->delete($deliveryNoteTemplate->logo_path);
            }
            $ext  = $request->file('logo')->getClientOriginalExtension();
            $dir  = 'tenants/' . tenant('id') . "/delivery-note-templates/{$deliveryNoteTemplate->id}";
            $validated['logo_path'] = Storage::disk('public')->putFileAs($dir, $request->file('logo'), "logo.{$ext}");
        }

        $deliveryNoteTemplate->update($validated);

        return response()->json(['data' => new DeliveryNoteTemplateResource($deliveryNoteTemplate->fresh())]);
    }

    public function destroy(DeliveryNoteTemplate $deliveryNoteTemplate): JsonResponse
    {
        if ($deliveryNoteTemplate->logo_path) {
            Storage::disk('public')->delete($deliveryNoteTemplate->logo_path);
        }

        $deliveryNoteTemplate->delete();

        return response()->json(null, 204);
    }
}
