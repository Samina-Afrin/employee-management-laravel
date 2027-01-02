<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\EmployeeDirectoryController;
use App\Http\Controllers\Api\MyAttendanceController;
use App\Http\Controllers\Api\MyDepartmentController;
use App\Http\Controllers\Api\MyDesignationController;
use App\Http\Controllers\Api\MyLeaveController;
use App\Http\Controllers\Api\MyLoanController;
use App\Http\Controllers\Api\MyPayrollController;
use App\Http\Controllers\Api\MyTrainingController;
use App\Http\Controllers\Api\MyProfileController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::get('/my-profile', [MyProfileController::class, 'show']);
    Route::put('/my-profile', [MyProfileController::class, 'update']);
    Route::get('/my-department', [MyDepartmentController::class, 'show']);
    Route::get('/my-designation', [MyDesignationController::class, 'show']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/my-attendances', [MyAttendanceController::class, 'index']);
    Route::get('/my-attendances/{attendance}', [MyAttendanceController::class, 'show'])
        ->whereNumber('attendance');
    Route::get('/my-leaves/options', [MyLeaveController::class, 'options']);
    Route::get('/my-leaves', [MyLeaveController::class, 'index']);
    Route::post('/my-leaves', [MyLeaveController::class, 'store']);
    Route::get('/my-leaves/{leave}', [MyLeaveController::class, 'show'])
        ->whereNumber('leave');
    Route::get('/loans/capabilities', [MyLoanController::class, 'capabilities']);
    Route::get('/my-loans', [MyLoanController::class, 'index']);
    Route::post('/my-loans', [MyLoanController::class, 'store']);
    Route::get('/my-loans/{loan}', [MyLoanController::class, 'show'])
        ->whereNumber('loan');
    Route::post('/my-loans/{loan}/approve', [MyLoanController::class, 'approve'])
        ->whereNumber('loan');
    Route::post('/my-loans/{loan}/reject', [MyLoanController::class, 'reject'])
        ->whereNumber('loan');
    Route::get('/trainings/capabilities', [MyTrainingController::class, 'capabilities']);
    Route::get('/my-trainings', [MyTrainingController::class, 'index']);
    Route::post('/my-trainings', [MyTrainingController::class, 'store']);
    Route::get('/my-trainings/{training}', [MyTrainingController::class, 'show'])
        ->whereNumber('training');
    Route::put('/my-trainings/{training}', [MyTrainingController::class, 'update'])
        ->whereNumber('training');
    Route::delete('/my-trainings/{training}', [MyTrainingController::class, 'destroy'])
        ->whereNumber('training');
    Route::get('/my-payrolls', [MyPayrollController::class, 'index']);
    Route::get('/my-payrolls/{payroll}', [MyPayrollController::class, 'show'])
        ->whereNumber('payroll');

    Route::get('/attendances/capabilities', [AttendanceController::class, 'capabilities']);
    Route::get('/attendances', [AttendanceController::class, 'index'])
        ->middleware('can:attendance.viewAny');
    Route::get('/attendances/{attendance}', [AttendanceController::class, 'show'])
        ->middleware('can:attendance.view');
    Route::post('/attendances', [AttendanceController::class, 'store'])
        ->middleware('can:attendance.create');
    Route::put('/attendances/{attendance}', [AttendanceController::class, 'update'])
        ->middleware('can:attendance.update');
    Route::patch('/attendances/{attendance}', [AttendanceController::class, 'update'])
        ->middleware('can:attendance.update');

    Route::get('/employees', [EmployeeDirectoryController::class, 'index'])
        ->middleware('can:employee.list');
});
