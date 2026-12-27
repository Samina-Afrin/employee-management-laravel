<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MyDepartmentResource;
use Illuminate\Http\Request;

class MyDepartmentController extends Controller
{
    public function show(Request $request): MyDepartmentResource
    {
        $employee = $request->user()
            ->employee()
            ->with('department')
            ->first();

        abort_unless($employee, 404, 'No employee profile is linked to this account.');
        abort_unless($employee->department, 404, 'No department is assigned to this account.');

        return new MyDepartmentResource($employee->department);
    }
}
