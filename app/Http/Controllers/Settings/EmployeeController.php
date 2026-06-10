<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\EmployeeResource;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return EmployeeResource::collection(
            Employee::with('position', 'user')->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'                => 'required|string|max:255',
            'employee_position_id'=> 'required|integer|exists:employee_positions,id',
            'user_id'             => 'nullable|integer|exists:users,id',
            'user_email'          => 'nullable|email|unique:users,email',
            'user_password'       => 'nullable|string|min:8|required_with:user_email',
        ]);

        $employee = Employee::create([
            'name'             => $validated['name'],
            'shift_position_id'=> $validated['employee_position_id'],
            'user_id'          => $validated['user_id'] ?? null,
        ]);

        if (!empty($validated['user_email'])) {
            $user = \App\Models\User::create([
                'name'      => $validated['name'],
                'email'     => $validated['user_email'],
                'password'  => $validated['user_password'],
                'is_active' => true,
            ]);
            $employee->update(['user_id' => $user->id]);
            $employee->setRelation('user', $user);
        }

        return response()->json(['data' => new EmployeeResource($employee->load('position'))], 201);
    }

    public function show(Employee $employee): JsonResponse
    {
        return response()->json(['data' => new EmployeeResource($employee->load('position', 'user'))]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'name'                => 'required|string|max:255',
            'employee_position_id'=> 'required|integer|exists:employee_positions,id',
            'user_id'             => 'nullable|integer|exists:users,id',
            'user_email'          => [
                'nullable', 'email',
                Rule::unique('users', 'email')->ignore($employee->user_id),
            ],
            'user_password'       => 'nullable|string|min:8',
        ]);

        $employee->update([
            'name'             => $validated['name'],
            'shift_position_id'=> $validated['employee_position_id'],
            'user_id'          => $validated['user_id'] ?? $employee->user_id,
        ]);

        if (!empty($validated['user_email'])) {
            if ($employee->user_id) {
                $employee->user->update(array_filter([
                    'email'    => $validated['user_email'],
                    'password' => $validated['user_password'] ?? null,
                ], fn ($v) => $v !== null));
            } else {
                if (empty($validated['user_password'])) {
                    abort(422, 'Password required when creating a login account.');
                }
                $user = \App\Models\User::create([
                    'name'      => $validated['name'],
                    'email'     => $validated['user_email'],
                    'password'  => $validated['user_password'],
                    'is_active' => true,
                ]);
                $employee->update(['user_id' => $user->id]);
                $employee->setRelation('user', $user);
            }
        }

        return response()->json(['data' => new EmployeeResource($employee->load('position', 'user'))]);
    }

    public function destroy(Employee $employee): JsonResponse
    {
        $employee->delete();
        return response()->json(null, 204);
    }
}
