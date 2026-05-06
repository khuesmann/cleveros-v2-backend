<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\UserResource;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(
            User::with('roles')->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'is_active'=> 'boolean',
            'roles'    => 'array',
            'roles.*'  => 'string|exists:roles,code',
        ]);

        $user = User::create([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'password'  => $validated['password'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        if (!empty($validated['roles'])) {
            $ids = Role::whereIn('code', $validated['roles'])->pluck('id');
            $user->roles()->attach($ids);
        }

        return response()->json(['data' => new UserResource($user->load('roles'))], 201);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => new UserResource($user->load('roles'))]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => ['required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password'  => 'nullable|string|min:8',
            'is_active' => 'boolean',
            'roles'     => 'array',
            'roles.*'   => 'string|exists:roles,code',
        ]);

        $user->update(array_filter([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'password'  => $validated['password'] ?? null,
            'is_active' => $validated['is_active'] ?? $user->is_active,
        ], fn ($v) => $v !== null));

        if (array_key_exists('roles', $validated)) {
            $ids = Role::whereIn('code', $validated['roles'])->pluck('id');
            $user->roles()->sync($ids);
        }

        return response()->json(['data' => new UserResource($user->load('roles'))]);
    }

    public function destroy(User $user): JsonResponse
    {
        $user->delete();
        return response()->json(null, 204);
    }
}
