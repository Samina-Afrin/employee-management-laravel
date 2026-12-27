<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeaveResource;
use App\Models\Employee;
use App\Models\Leave;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MyLeaveController extends Controller
{
    private const LEAVE_TYPES = [1, 2, 3, 4, 5, 6, 7, 8];

    private const STATUSES = [1, 2, 3];

    public function options(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'employee_id' => ['prohibited'],
            'year' => ['sometimes', 'integer'],
        ]);

        $employee = $this->employeeFor($request);
        $year = (int) ($filters['year'] ?? now()->year);

        $balances = Leave::query()
            ->where('employee_id', $employee->getKey())
            ->where('leave_year', $year)
            ->where('status', 2)
            ->whereNotNull('remaining_balance')
            ->orderByDesc('updated_at')
            ->get(['leave_type', 'remaining_balance'])
            ->unique('leave_type')
            ->keyBy('leave_type');

        $leaveTypes = array_map(function (int $leaveType) use ($balances): array {
            $leave = new Leave(['leave_type' => $leaveType]);
            $lastBalance = $balances->get($leaveType);

            return [
                'value' => $leaveType,
                'label' => $leave->leave_type_label,
                'default_limit_days' => (float) Leave::defaultLimit($leaveType),
                'last_recorded_remaining_days' => $lastBalance
                    ? (float) $lastBalance->remaining_balance
                    : null,
            ];
        }, self::LEAVE_TYPES);

        $statuses = array_map(function (int $status): array {
            $leave = new Leave(['status' => $status]);

            return [
                'value' => $status,
                'label' => $leave->status_label,
            ];
        }, self::STATUSES);

        return response()->json([
            'data' => [
                'leave_year' => $year,
                'leave_types' => $leaveTypes,
                'statuses' => $statuses,
            ],
        ]);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'employee_id' => ['prohibited'],
            'leave_type' => ['sometimes', 'integer', Rule::in(self::LEAVE_TYPES)],
            'status' => ['sometimes', 'integer', Rule::in(self::STATUSES)],
            'year' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $employee = $this->employeeFor($request);
        $query = Leave::query()
            ->where('employee_id', $employee->getKey())
            ->with('approver:id,name');

        if (isset($filters['leave_type'])) {
            $query->where('leave_type', $filters['leave_type']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['year'])) {
            $query->where('leave_year', $filters['year']);
        }

        $leaves = $query
            ->latest()
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return LeaveResource::collection($leaves);
    }

    public function show(Request $request, int $leave): LeaveResource
    {
        $employee = $this->employeeFor($request);
        $record = Leave::query()
            ->where('employee_id', $employee->getKey())
            ->with('approver:id,name')
            ->findOrFail($leave);

        return new LeaveResource($record);
    }

    public function store(Request $request)
    {
        $employee = $this->employeeFor($request);
        $validated = $request->validate([
            'employee_id' => ['prohibited'],
            'leave_year' => ['prohibited'],
            'yearly_limit_days' => ['prohibited'],
            'total_days' => ['prohibited'],
            'status' => ['prohibited'],
            'approved_by' => ['prohibited'],
            'decision_note' => ['prohibited'],
            'remaining_balance' => ['prohibited'],
            'leave_type' => ['required', 'integer', Rule::in(self::LEAVE_TYPES)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $startDate = \Carbon\Carbon::parse($validated['start_date']);
        $endDate = \Carbon\Carbon::parse($validated['end_date']);

        $record = Leave::create([
            'employee_id' => $employee->getKey(),
            'leave_type' => $validated['leave_type'],
            'leave_year' => $startDate->year,
            'yearly_limit_days' => Leave::defaultLimit($validated['leave_type']),
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_days' => $startDate->diffInDays($endDate) + 1,
            'reason' => $validated['reason'] ?? null,
            'status' => 1,
        ]);

        return (new LeaveResource($record->load('approver:id,name')))
            ->response()
            ->setStatusCode(201);
    }

    private function employeeFor(Request $request): Employee
    {
        $employee = $request->user()->employee()->first();
        abort_unless($employee, 404, 'No employee profile is linked to this account.');

        return $employee;
    }
}
