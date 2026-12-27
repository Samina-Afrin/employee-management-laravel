<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MyAttendanceController extends Controller
{
    private const STATUSES = [1, 2, 3, 4, 5];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'employee_id' => ['prohibited'],
            'date' => ['sometimes', 'date'],
            'status' => ['sometimes', 'integer', Rule::in(self::STATUSES)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $employee = $request->user()->employee()->first();
        abort_unless($employee, 404, 'No employee profile is linked to this account.');

        $query = Attendance::query()
            ->where('employee_id', $employee->getKey())
            ->with('employee:id,employee_code,name');

        if (isset($filters['date'])) {
            $query->whereDate('attendance_date', $filters['date']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $attendances = $query
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return AttendanceResource::collection($attendances);
    }

    public function show(Request $request, int $attendance)
    {
        $employee = $request->user()->employee()->first();
        abort_unless($employee, 404, 'No employee profile is linked to this account.');

        $record = Attendance::query()
            ->where('employee_id', $employee->getKey())
            ->with('employee:id,employee_code,name')
            ->findOrFail($attendance);

        return new AttendanceResource($record);
    }
}
