<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\DeliveryNoteTemplateResource;
use App\Models\DeliveryNoteTemplate;
use App\Models\TemplateVariable;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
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

    public function preview(DeliveryNoteTemplate $deliveryNoteTemplate): \Symfony\Component\HttpFoundation\Response
    {
        $logoPath = $deliveryNoteTemplate->logo_path
            ? Storage::disk('public')->path($deliveryNoteTemplate->logo_path)
            : null;

        $today = Carbon::today();

        $fake = [
            'delivery_slip'     => 'LS-2026-0001',
            'collection_at'     => $today->format('d.m.Y'),
            'delivery_at'       => $today->copy()->addDays(3)->format('d.m.Y'),
            'recipient_name'    => 'Max Mustermann GmbH',
            'recipient_street'  => 'Musterstraße 1',
            'recipient_city'    => '12345 Musterstadt',
            'recipient_country' => 'Deutschland',
            'products'          => [
                ['pos' => 1, 'name' => 'Erdbeer-Konfitüre 380g',   'units' => 48, 'weight' => 96.00],
                ['pos' => 2, 'name' => 'Himbeer-Konfitüre 380g',   'units' => 24, 'weight' => 48.00],
                ['pos' => 3, 'name' => 'Aprikosen-Konfitüre 450g', 'units' => 36, 'weight' => 81.00],
            ],
            'total_weight' => 225.00,
            'pallets'      => 1,
        ];

        $resolved = clone $deliveryNoteTemplate;
        $resolved->sender_address_line  = TemplateVariable::resolve($deliveryNoteTemplate->sender_address_line  ?? '');
        $resolved->right_column_content = TemplateVariable::resolve($deliveryNoteTemplate->right_column_content ?? '');
        $resolved->info_text            = TemplateVariable::resolve($deliveryNoteTemplate->info_text            ?? '');

        $pdf = Pdf::loadView('print.delivery-note-preview.index', [
            'template' => $resolved,
            'logoPath' => $logoPath,
            'fake'     => $fake,
        ]);

        return $pdf->stream('delivery-note-preview.pdf');
    }
}
