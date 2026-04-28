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
        return response()->json([], 201);
    }

    public function destroy(string $id): JsonResponse
    {
        return response()->json(null, 204);
    }

    public function token(string $id): JsonResponse
    {
        return response()->json([]);
    }

    public function tenantStats(string $id): JsonResponse
    {
        return response()->json([]);
    }
}
