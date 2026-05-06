<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Domain;
use App\Models\Central\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegisterTenantController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name'            => ['required', 'string', 'max:255', Rule::unique('tenants', 'name')],
            'subdomain'               => ['required', 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'admin_email'             => ['required', 'email', 'max:255'],
            'admin_password'          => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $domain = $validated['subdomain'] . '.' . config('app.domain', 'localhost');

        if (Tenant::find($validated['subdomain']) || Domain::where('domain', $domain)->exists()) {
            throw ValidationException::withMessages([
                'subdomain' => ['This subdomain is already taken.'],
            ]);
        }

        $tenant = Tenant::create([
            'id'             => $validated['subdomain'],
            'name'           => $validated['company_name'],
            'admin_email'    => $validated['admin_email'],
            'admin_password' => $validated['admin_password'],
        ]);

        $tenant->domains()->create(['domain' => $domain]);

        unset($tenant->admin_password);
        $tenant->save();

        return response()->json([
            'data' => [
                'id'     => $tenant->id,
                'name'   => $tenant->name,
                'domain' => $domain,
            ],
        ], 201);
    }
}
