<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MyDesignationResource;
use Illuminate\Http\Request;

class MyDesignationController extends Controller
{
    public function show(Request $request): MyDesignationResource
    {
        $employee = $request->user()
            ->employee()
            ->with('designation')
            ->first();

        abort_unless($employee, 404, 'No employee profile is linked to this account.');
        abort_unless($employee->designation, 404, 'No designation is assigned to this account.');

        return new MyDesignationResource($employee->designation);
    }
}
