<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminUserController extends Controller
{
    public function index(): JsonResponse
    {
        $users = User::query()
            ->withCount(['rides', 'bookings'])
            ->latest()
            ->get([
                'id',
                'name',
                'email',
                'phone',
                'role',
                'is_active',
                'destination_city',
                'pickup_point',
                'created_at',
            ]);

        return response()->json([
            'users' => $users,
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $targetUser = User::find($id);
        if (! $targetUser) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:180', Rule::unique('users', 'email')->ignore($targetUser->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in([User::ROLE_DRIVER, User::ROLE_PASSENGER, User::ROLE_ADMIN])],
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
        ]);

        if ($targetUser->id === $request->user()->id) {
            if ($validated['role'] !== User::ROLE_ADMIN) {
                return response()->json(['message' => 'You cannot remove your own admin role.'], 422);
            }
            if (! $validated['is_active']) {
                return response()->json(['message' => 'You cannot deactivate your own admin account.'], 422);
            }
        }

        $payload = [
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            'role' => $validated['role'],
            'is_active' => (bool) $validated['is_active'],
        ];

        if (! empty($validated['password'])) {
            $payload['password'] = $validated['password'];
        }

        $targetUser->update($payload);
        $targetUser->loadCount(['rides', 'bookings']);

        return response()->json([
            'message' => 'User updated successfully.',
            'user' => $targetUser,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $targetUser = User::find($id);
        if (! $targetUser) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        if ($targetUser->id === $request->user()->id) {
            return response()->json(['message' => 'You cannot delete your own admin account.'], 422);
        }

        $targetUser->delete();

        return response()->json([
            'message' => 'User deleted successfully.',
        ]);
    }
}
