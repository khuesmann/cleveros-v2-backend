<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Tenant::with('domains')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'             => 'required|string|unique:tenants,id|alpha_dash',
            'name'           => 'required|string|max:255',
            'subdomain'      => 'required|string|alpha_dash',
            'admin_email'    => 'required|email',
            'admin_password' => 'required|string|min:8',
        ]);

        $tenant = Tenant::create([
            'id'   => $validated['id'],
            'name' => $validated['name'],
        ]);

        $tenant->domains()->create([
            'domain' => $validated['subdomain'] . '.' . config('app.domain', 'localhost'),
        ]);

        // Store admin credentials to seed into the tenant DB
        $tenant->update([
            'data' => [
                'admin_email'    => $validated['admin_email'],
                'admin_password' => $validated['admin_password'],
            ],
        ]);

        return response()->json(['data' => $tenant->fresh('domains')], 201);
    }

    public function destroy(Tenant $tenant): JsonResponse
    {
        $tenant->delete();
        return response()->json(null, 204);
    }
}
