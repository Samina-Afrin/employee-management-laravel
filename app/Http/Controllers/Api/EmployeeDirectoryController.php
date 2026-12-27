<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EmployeeOptionResource;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class EmployeeDirectoryController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $employees = Employee::query()
            ->select(['id', 'employee_code', 'name']);

        if (isset($filters['search'])) {
            $search = $filters['search'];
            $employees->where(function (Builder $query) use ($search) {
                $query
                    ->where('employee_code', 'like', '%' . $search . '%')
                    ->orWhere('name', 'like', '%' . $search . '%');
            });
        }

        return EmployeeOptionResource::collection(
            $employees
                ->orderBy('name')
                ->orderBy('id')
                ->paginate($filters['per_page'] ?? 15)
                ->withQueryString()
        );
    }
}
