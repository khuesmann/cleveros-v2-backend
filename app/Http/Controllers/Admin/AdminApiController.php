<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class AdminApiController extends Controller
{
    public function stats(): JsonResponse       { return response()->json([]); }
    public function tenants(): JsonResponse     { return response()->json([]); }
    public function store(): JsonResponse       { return response()->json([], 201); }
    public function destroy(string $id): JsonResponse { return response()->json(null, 204); }
    public function token(string $id): JsonResponse   { return response()->json([]); }
    public function tenantStats(string $id): JsonResponse { return response()->json([]); }
}
