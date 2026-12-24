<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $user = $this->resolveUser($validated['identifier']);

        if (
            ! $user
            || ! Hash::check($validated['password'], $user->password)
            || $this->employeeMappings($user)->count() > 1
        ) {
            throw ValidationException::withMessages([
                'identifier' => ['The provided credentials are incorrect.'],
            ])->status(401);
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return response()->json([
            'user' => $this->userPayload($user),
        ]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    private function resolveUser(string $identifier): ?User
    {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return User::query()->where('email', $identifier)->first();
        }

        $employees = Employee::query()
            ->where('employee_code', $identifier)
            ->limit(2)
            ->get(['id', 'user_id']);

        if ($employees->count() !== 1 || ! $employees->first()->user_id) {
            return null;
        }

        $user = User::query()->find($employees->first()->user_id);

        if (! $user) {
            return null;
        }

        $mappings = $this->employeeMappings($user);

        if ($mappings->count() !== 1 || $mappings->first()->id !== $employees->first()->id) {
            return null;
        }

        return $user;
    }

    private function employeeMappings(User $user): Collection
    {
        return Employee::query()
            ->where('user_id', $user->getKey())
            ->get(['id', 'employee_code']);
    }

    private function userPayload(User $user): array
    {
        $employees = $this->employeeMappings($user);

        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'email' => $user->email,
            'employee_code' => $employees->count() === 1
                ? $employees->first()->employee_code
                : null,
        ];
    }
}
