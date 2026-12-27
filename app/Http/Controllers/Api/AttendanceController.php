<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AttendanceController extends Controller
{
    private const STATUSES = [1, 2, 3, 4, 5];

    public function capabilities(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'viewAny' => $user->can('attendance.viewAny'),
                'view' => $user->can('attendance.view'),
                'create' => $user->can('attendance.create'),
                'update' => $user->can('attendance.update'),
                'employeeList' => $user->can('employee.list'),
            ],
        ]);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'date' => ['sometimes', 'date'],
            'employee_id' => ['sometimes', 'integer', 'exists:employees,id'],
            'status' => ['sometimes', 'integer', Rule::in(self::STATUSES)],
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Attendance::query()
            ->with('employee:id,employee_code,name');

        if (isset($filters['date'])) {
            $query->whereDate('attendance_date', $filters['date']);
        }

        if (isset($filters['employee_id'])) {
            $query->where('employee_id', $filters['employee_id']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['search'])) {
            $search = $filters['search'];
            $query->whereHas('employee', function (Builder $employeeQuery) use ($search) {
                $employeeQuery
                    ->where('employee_code', 'like', '%' . $search . '%')
                    ->orWhere('name', 'like', '%' . $search . '%');
            });
        }

        $attendances = $query
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return AttendanceResource::collection($attendances);
    }

    public function show(Attendance $attendance): AttendanceResource
    {
        return new AttendanceResource($attendance->load('employee:id,employee_code,name'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->attendanceRules());
        $attendance = Attendance::withTrashed()
            ->where('employee_id', $validated['employee_id'])
            ->whereDate('attendance_date', $validated['attendance_date'])
            ->first();

        if ($attendance && ! $attendance->trashed()) {
            throw ValidationException::withMessages([
                'employee_id' => ['Attendance already exists for this employee and date.'],
            ]);
        }

        $values = array_merge($validated, [
            'is_manual' => 1,
            'corrected_by' => $request->user()->getKey(),
        ]);

        if ($attendance) {
            $attendance->fill($values);
            $attendance->deleted_at = null;
            $attendance->save();
        } else {
            $attendance = Attendance::create($values);
        }

        $attendance->load('employee:id,employee_code,name');

        return (new AttendanceResource($attendance))
            ->response()
            ->setStatusCode($attendance->wasRecentlyCreated ? 201 : 200);
    }

    public function update(Request $request, Attendance $attendance)
    {
        $validated = $request->validate($this->attendanceRules($attendance));

        $attendance->update(array_merge($validated, [
            'is_manual' => 1,
            'corrected_by' => $request->user()->getKey(),
        ]));

        return new AttendanceResource($attendance->load('employee:id,employee_code,name'));
    }

    private function attendanceRules(?Attendance $attendance = null): array
    {
        $employeeRules = [
            'required',
            'integer',
            Rule::exists('employees', 'id')->whereNull('deleted_at'),
        ];

        if ($attendance) {
            $employeeRules[] = Rule::unique('attendances', 'employee_id')
                ->where(fn (QueryBuilder $query) => $query->where(
                    'attendance_date',
                    request()->input('attendance_date')
                ))
                ->ignore($attendance->getKey());
        }

        return [
            'employee_id' => $employeeRules,
            'attendance_date' => ['required', 'date'],
            'check_in' => ['nullable', 'date_format:H:i'],
            'check_out' => ['nullable', 'date_format:H:i'],
            'status' => ['required', 'integer', Rule::in(self::STATUSES)],
            'remarks' => ['nullable', 'string', 'max:255'],
        ];
    }
}
