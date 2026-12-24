<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Http\Resources\EmployeeProfileResource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MyProfileController extends Controller
{
    // 16,383 four-byte characters fit within MySQL's 65,535-byte utf8mb4 TEXT limit.
    private const MAX_TEXT_FIELD_LENGTH = 16_383;

    public function show(Request $request)
    {
        $employee = $this->employeeForUser($request);

        if (! $employee) {
            return response()->json([
                'message' => 'No employee profile is linked to this account.',
            ], 404);
        }

        return EmployeeProfileResource::make($employee);
    }

    public function update(Request $request)
    {
        $employee = $this->employeeForUser($request);

        if (! $employee) {
            return response()->json([
                'message' => 'No employee profile is linked to this account.',
            ], 404);
        }

        $validated = $request->validate([
            'father_name' => ['nullable', 'string', 'max:255'],
            'mother_name' => ['nullable', 'string', 'max:255'],
            'marital_status' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(['single', 'married', 'divorced', 'widowed']),
            ],
            'blood_group' => [
                'nullable',
                'string',
                'max:255',
                Rule::in(['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']),
            ],
            'present_address' => [
                'nullable',
                'string',
                'max:' . self::MAX_TEXT_FIELD_LENGTH,
            ],
            'permanent_address' => [
                'nullable',
                'string',
                'max:' . self::MAX_TEXT_FIELD_LENGTH,
            ],
        ]);

        $employee->fill($validated)->save();
        $employee->load(['department', 'designation', 'user']);

        return EmployeeProfileResource::make($employee);
    }

    private function employeeForUser(Request $request): ?Employee
    {
        return $request->user()
            ->employee()
            ->with(['department', 'designation', 'user'])
            ->first();
    }
}
