<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PayrollResource;
use App\Models\Employee;
use App\Models\Payroll;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MyPayrollController extends Controller
{
    private const STATUSES = ['pending', 'paid', 'cancelled'];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'employee_id' => ['prohibited'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'year' => ['sometimes', 'integer', 'digits:4'],
            'status' => ['sometimes', 'string', Rule::in(self::STATUSES)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $employee = $this->employeeFor($request);
        $query = Payroll::query()
            ->where('employee_id', $employee->getKey());

        if (isset($filters['month'])) {
            $query->where('month', $filters['month']);
        }

        if (isset($filters['year'])) {
            $query->where('year', $filters['year']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $payrolls = $query
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return PayrollResource::collection($payrolls);
    }

    public function show(Request $request, int $payroll): PayrollResource
    {
        $employee = $this->employeeFor($request);
        $record = Payroll::query()
            ->where('employee_id', $employee->getKey())
            ->with([
                'employee:id,employee_code,name,department_id,designation_id,joining_date',
                'employee.department:id,department_name',
                'employee.designation:id,designation_name',
                'details:id,payroll_id,type,title,amount',
            ])
            ->findOrFail($payroll);

        return new PayrollResource($record);
    }

    private function employeeFor(Request $request): Employee
    {
        $employee = $request->user()->employee()->first();
        abort_unless($employee, 404, 'No employee profile is linked to this account.');

        return $employee;
    }
}
