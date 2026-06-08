<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\CompanySettingResource;
use App\Models\CompanySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CompanySettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => new CompanySettingResource(CompanySetting::getInstance())]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => 'nullable|string|max:255',
            'street'       => 'nullable|string|max:255',
            'city'         => 'nullable|string|max:255',
            'zip'          => 'nullable|string|max:20',
            'country'      => 'nullable|string|max:255',
            'phone'        => 'nullable|string|max:100',
            'email'        => 'nullable|string|max:255',
            'vat_number'   => 'nullable|string|max:100',
            'website'      => 'nullable|string|max:255',
            'logo'         => 'nullable|file|mimes:jpg,jpeg,png,svg|max:2048',
        ]);

        $setting = CompanySetting::getInstance();
        $setting->update(collect($validated)->except('logo')->all());

        if ($request->hasFile('logo')) {
            if ($setting->logo_path) {
                Storage::disk('public')->delete($setting->logo_path);
            }
            $ext  = $request->file('logo')->getClientOriginalExtension();
            $dir  = 'tenants/' . tenant('id') . '/company';
            $name = 'logo_' . uniqid() . ".{$ext}";
            $path = Storage::disk('public')->putFileAs($dir, $request->file('logo'), $name);
            $setting->update(['logo_path' => $path]);
        }

        return response()->json(['data' => new CompanySettingResource($setting->fresh())]);
    }
}
