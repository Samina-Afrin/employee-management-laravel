<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TrainingResource;
use App\Models\Employee;
use App\Models\Training;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MyTrainingController extends Controller
{
    public function capabilities(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                'manage' => $this->canManage($request),
                'statuses' => [
                    ['value' => Training::STATUS_ONGOING, 'label' => 'Ongoing'],
                    ['value' => Training::STATUS_COMPLETED, 'label' => 'Completed'],
                    ['value' => Training::STATUS_CANCELLED, 'label' => 'Cancelled'],
                ],
            ],
        ]);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'employee_id' => ['prohibited'],
            'search' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'integer', Rule::in([1, 2, 3])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $employee = $this->employeeFor($request);
        $query = Training::query()
            ->where('employee_id', $employee->getKey())
            ->with('employee:id,employee_code,name');

        if (isset($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($query) use ($search) {
                $query->where('training_title', 'like', '%' . $search . '%')
                    ->orWhere('institute_name', 'like', '%' . $search . '%')
                    ->orWhere('training_type', 'like', '%' . $search . '%');
            });
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $trainings = $query
            ->latest('start_date')
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15)
            ->withQueryString();

        return TrainingResource::collection($trainings);
    }

    public function show(Request $request, int $training): TrainingResource
    {
        $employee = $this->employeeFor($request);
        $record = Training::query()
            ->where('employee_id', $employee->getKey())
            ->with('employee:id,employee_code,name')
            ->findOrFail($training);

        return new TrainingResource($record);
    }

    public function store(Request $request)
    {
        $this->authorizeManage($request);
        $employee = $this->employeeFor($request);
        $validated = $this->validatedTraining($request);
        $record = Training::create([...$validated, 'employee_id' => $employee->getKey()]);

        return (new TrainingResource($record->load('employee:id,employee_code,name')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, int $training): TrainingResource
    {
        $this->authorizeManage($request);
        $record = $this->ownedTraining($request, $training);
        $record->update($this->validatedTraining($request));

        return new TrainingResource($record->load('employee:id,employee_code,name'));
    }

    public function destroy(Request $request, int $training): JsonResponse
    {
        $this->authorizeManage($request);
        $this->ownedTraining($request, $training)->delete();

        return response()->json(['message' => 'Training record deleted successfully.']);
    }

    private function validatedTraining(Request $request): array
    {
        return $request->validate([
            'employee_id' => ['prohibited'],
            'training_title' => ['required', 'string', 'max:150'],
            'training_type' => ['required', 'string', 'max:50'],
            'institute_name' => ['nullable', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:50'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'duration_hours' => ['nullable', 'integer', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'integer', Rule::in([1, 2, 3])],
            'remarks' => ['nullable', 'string'],
        ]);
    }

    private function ownedTraining(Request $request, int $training): Training
    {
        $employee = $this->employeeFor($request);
        return Training::query()
            ->where('employee_id', $employee->getKey())
            ->findOrFail($training);
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($this->canManage($request), 403, 'You do not have permission to manage training records.');
    }

    private function canManage(Request $request): bool
    {
        $user = $request->user();
        $manage = $user->can('training.manage');
        if (method_exists($user, 'getRoleNames')) {
            $roles = $user->getRoleNames()
                ->map(fn ($role) => preg_replace('/[\s_\-]+/', '', strtolower((string) $role)))
                ->all();
            $manage = $manage || (bool) array_intersect($roles, ['admin', 'administrator', 'hr']);
        }
        return (bool) $manage;
    }

    private function employeeFor(Request $request): Employee
    {
        $employee = $request->user()->employee()->first();
        abort_unless($employee, 404, 'No employee profile is linked to this account.');
        return $employee;
    }
}
