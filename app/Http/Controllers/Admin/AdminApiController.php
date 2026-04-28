<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\ShiftItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminApiController extends Controller
{
    public function stats(): JsonResponse
    {
        return response()->json([
            'total_tenants'  => Tenant::count(),
            'new_this_month' => Tenant::where('created_at', '>=', now()->startOfMonth())->count(),
        ]);
    }

    public function tenants(): JsonResponse
    {
        $tenants = Tenant::with('domains')->get()->map(fn (Tenant $tenant) => [
            'id'         => $tenant->id,
            'name'       => $tenant->name,
            'domain'     => $tenant->domains->first()?->domain,
            'created_at' => $tenant->created_at,
            'db_ok'      => file_exists(database_path(config('tenancy.database.prefix', 'tenant') . $tenant->id . config('tenancy.database.suffix', ''))),
        ]);

        return response()->json($tenants);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'   => 'required|string|max:255',
            'domain' => ['required', 'string', Rule::unique('domains', 'domain')],
        ]);

        $id = Str::slug($validated['name']);

        if (Tenant::find($id)) {
            return response()->json(['errors' => ['name' => ['A tenant with this name already exists.']]], 422);
        }

        $tenant = Tenant::create(['id' => $id, 'name' => $validated['name']]);
        $tenant->domains()->create(['domain' => $validated['domain']]);

        return response()->json([
            'id'         => $tenant->id,
            'name'       => $tenant->name,
            'domain'     => $validated['domain'],
            'created_at' => $tenant->created_at,
            'db_ok'      => file_exists(database_path(config('tenancy.database.prefix', 'tenant') . $tenant->id . config('tenancy.database.suffix', ''))),
        ], 201);
    }

    public function destroy(string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);
        $tenant->delete();
        return response()->json(null, 204);
    }

    public function token(string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);
        $token  = null;

        $tenant->run(function () use (&$token) {
            $admin = User::whereHas('roles', fn ($q) => $q->where('code', 'admin'))->first();
            if ($admin) {
                $token = $admin->createToken('admin-panel')->plainTextToken;
            }
        });

        if (!$token) {
            return response()->json(['message' => 'No admin user found in this tenant.'], 422);
        }

        return response()->json(['token' => $token]);
    }

    public function tenantStats(string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);
        $stats  = [];

        $tenant->run(function () use (&$stats) {
            $stats = [
                'users'  => User::count(),
                'orders' => Order::count(),
                'shifts' => ShiftItem::count(),
            ];
        });

        return response()->json($stats);
    }
}
