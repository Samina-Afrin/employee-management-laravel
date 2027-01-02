<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LoanResource;
use App\Models\Employee;
use App\Models\Loan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MyLoanController extends Controller
{
    public function capabilities(Request $request): JsonResponse
    {
        $user = $request->user();
        $manage = $user->can('loan.manage');

        if (method_exists($user, 'getRoleNames')) {
            $roles = $user->getRoleNames()
                ->map(fn ($role) => preg_replace('/[\s_\-]+/', '', strtolower((string) $role)))
                ->all();
            $manage = $manage || array_intersect($roles, ['admin', 'administrator', 'hr']);
        }

        return response()->json([
            'data' => [
                'manage' => (bool) $manage,
                'loan_types' => [
                    ['value' => 'short_term', 'label' => 'Short Term'],
                    ['value' => 'long_term', 'label' => 'Long Term'],
                ],
                'statuses' => [
                    ['value' => 'pending', 'label' => 'Pending'],
                    ['value' => 'approved', 'label' => 'Approved'],
                    ['value' => 'rejected', 'label' => 'Rejected'],
                    ['value' => 'paid', 'label' => 'Paid'],
                ],
            ],
        ]);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'employee_id' => ['prohibited'],
            'loan_type' => ['sometimes', Rule::in(['long_term', 'short_term'])],
            'status' => ['sometimes', Rule::in(['pending', 'approved', 'rejected', 'paid'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $employee = $this->employeeFor($request);
        $query = Loan::query()
            ->where('employee_id', $employee->getKey())
            ->with('employee:id,employee_code,name');

        if (isset($filters['loan_type'])) {
            $query->where('loan_type', $filters['loan_type']);
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $loans = $query->latest('loan_date')->latest('id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return LoanResource::collection($loans);
    }

    public function show(Request $request, int $loan): LoanResource
    {
        $employee = $this->employeeFor($request);
        $record = Loan::query()
            ->where('employee_id', $employee->getKey())
            ->with('employee:id,employee_code,name')
            ->findOrFail($loan);

        return new LoanResource($record);
    }

    public function store(Request $request)
    {
        $employee = $this->employeeFor($request);
        $validated = $request->validate([
            'employee_id' => ['prohibited'],
            'status' => ['prohibited'],
            'remarks' => ['prohibited'],
            'loan_type' => ['required', Rule::in(['long_term', 'short_term'])],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'loan_date' => ['required', 'date'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'lender_name' => ['required_if:loan_type,long_term', 'nullable', 'string', 'max:255'],
            'total_installments' => ['required_if:loan_type,long_term', 'nullable', 'integer', 'min:1'],
            'emi_amount' => ['nullable', 'numeric', 'min:0'],
            'month' => ['required_if:loan_type,short_term', 'nullable', 'integer', 'between:1,12'],
            'year' => ['required_if:loan_type,short_term', 'nullable', 'integer', 'digits:4'],
        ]);

        if ($validated['loan_type'] === 'long_term' && empty($validated['emi_amount']) && !empty($validated['total_installments'])) {
            $validated['emi_amount'] = round((float) $validated['amount'] / (int) $validated['total_installments'], 2);
        }

        $record = Loan::create([
            ...$validated,
            'employee_id' => $employee->getKey(),
            'status' => 'pending',
        ]);

        return (new LoanResource($record->load('employee:id,employee_code,name')))
            ->response()
            ->setStatusCode(201);
    }

    public function approve(Request $request, int $loan): LoanResource
    {
        $this->authorizeDecision($request);
        $record = $this->ownedPendingLoan($request, $loan);
        $record->update(['status' => 'approved']);

        return new LoanResource($record->load('employee:id,employee_code,name'));
    }

    public function reject(Request $request, int $loan): LoanResource
    {
        $this->authorizeDecision($request);
        $record = $this->ownedPendingLoan($request, $loan);
        $remarks = trim((string) $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ])['remarks'] ?? '');
        $record->update([
            'status' => 'rejected',
            'remarks' => $remarks ?: $record->remarks,
        ]);

        return new LoanResource($record->load('employee:id,employee_code,name'));
    }

    private function authorizeDecision(Request $request): void
    {
        $user = $request->user();
        $manage = $user->can('loan.manage');

        if (method_exists($user, 'getRoleNames')) {
            $roles = $user->getRoleNames()
                ->map(fn ($role) => preg_replace('/[\s_\-]+/', '', strtolower((string) $role)))
                ->all();
            $manage = $manage || (bool) array_intersect($roles, ['admin', 'administrator', 'hr']);
        }

        abort_unless($manage, 403, 'You do not have permission to manage loan applications.');
    }

    private function ownedPendingLoan(Request $request, int $loan): Loan
    {
        $employee = $this->employeeFor($request);
        $record = Loan::query()
            ->where('employee_id', $employee->getKey())
            ->findOrFail($loan);

        if ($record->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => ['Only pending loan applications can be approved or rejected.'],
            ]);
        }

        return $record;
    }

    private function employeeFor(Request $request): Employee
    {
        $employee = $request->user()->employee()->first();
        abort_unless($employee, 404, 'No employee profile is linked to this account.');

        return $employee;
    }
}
