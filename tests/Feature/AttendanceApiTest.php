<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendance_and_employee_api_require_authentication(): void
    {
        $this->getJson('/api/attendances')->assertUnauthorized();
        $this->getJson('/api/employees')->assertUnauthorized();
        $this->getJson('/api/attendances/capabilities')->assertUnauthorized();
        $this->getJson('/api/my-attendances')->assertUnauthorized();
        $this->getJson('/api/my-attendances/1')->assertUnauthorized();
    }

    public function test_user_without_permissions_is_forbidden_and_receives_false_capabilities(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/attendances')->assertForbidden();
        $this->getJson('/api/employees')->assertForbidden();

        $this->getJson('/api/attendances/capabilities')
            ->assertOk()
            ->assertJsonPath('data.viewAny', false)
            ->assertJsonPath('data.view', false)
            ->assertJsonPath('data.create', false)
            ->assertJsonPath('data.update', false)
            ->assertJsonPath('data.employeeList', false);
    }

    public function test_authorized_attendance_list_supports_filters_and_returns_safe_employee_fields(): void
    {
        $user = User::factory()->create();
        $employee = $this->createEmployee('EMP-ATT-001', 'Attendance Test');
        $otherEmployee = $this->createEmployee('EMP-ATT-002', 'Another Employee');
        $attendance = $this->createAttendance($employee, '2026-12-01', 1);
        $this->createAttendance($otherEmployee, '2026-12-01', 3);
        $this->allowAttendancePermissions();
        $this->actingAs($user);

        $this->getJson('/api/attendances?date=2026-12-01&employee_id=' . $employee->id . '&status=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $attendance->id)
            ->assertJsonPath('data.0.employee.employee_code', 'EMP-ATT-001')
            ->assertJsonPath('data.0.employee.name', 'Attendance Test')
            ->assertJsonPath('data.0.status', 1)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.employee.monthly_salary')
            ->assertJsonMissingPath('data.0.employee.nid_number');
    }

    public function test_personal_attendance_list_is_scoped_to_authenticated_employee(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee('EMP-ATT-SELF-001', 'Personal Test');
        $employee->update(['user_id' => $user->id]);
        $otherEmployee = $this->createEmployee('EMP-ATT-SELF-002', 'Other Test');
        $otherEmployee->update(['user_id' => $otherUser->id]);
        $ownAttendance = $this->createAttendance($employee, '2026-12-10', 1);
        $this->createAttendance($otherEmployee, '2026-12-10', 1);
        $this->actingAs($user);

        $this->getJson('/api/my-attendances?date=2026-12-10&status=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $ownAttendance->id)
            ->assertJsonPath('data.0.employee.name', 'Personal Test');

        $this->getJson('/api/my-attendances?employee_id=' . $otherEmployee->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id');
    }

    public function test_personal_attendance_details_hide_another_employees_record(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee('EMP-ATT-SELF-003', 'Personal Detail Test');
        $employee->update(['user_id' => $user->id]);
        $otherEmployee = $this->createEmployee('EMP-ATT-SELF-004', 'Other Detail Test');
        $otherEmployee->update(['user_id' => $otherUser->id]);
        $ownAttendance = $this->createAttendance($employee, '2026-12-11', 1);
        $otherAttendance = $this->createAttendance($otherEmployee, '2026-12-11', 1);
        $this->actingAs($user);

        $this->getJson('/api/my-attendances/' . $ownAttendance->id)
            ->assertOk()
            ->assertJsonPath('data.id', $ownAttendance->id)
            ->assertJsonPath('data.employee.name', 'Personal Detail Test');

        $this->getJson('/api/my-attendances/' . $otherAttendance->id)
            ->assertNotFound();
    }

    public function test_authorized_user_can_create_and_update_attendance(): void
    {
        $user = User::factory()->create();
        $employee = $this->createEmployee('EMP-ATT-003', 'Create Test');
        $this->allowAttendancePermissions();
        $this->actingAs($user);

        $this->postJson('/api/attendances', [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-02',
            'check_in' => '09:00',
            'check_out' => '17:00',
            'status' => 1,
            'remarks' => 'Recorded through API',
            'is_manual' => 0,
            'corrected_by' => 9999,
        ])
            ->assertCreated()
            ->assertJsonPath('data.employee_id', $employee->id)
            ->assertJsonPath('data.status', 1)
            ->assertJsonMissingPath('data.is_manual')
            ->assertJsonMissingPath('data.corrected_by');

        $attendance = Attendance::query()->firstOrFail();
        $this->assertSame(1, $attendance->is_manual);
        $this->assertSame($user->id, $attendance->corrected_by);

        $this->getJson('/api/attendances/' . $attendance->id)
            ->assertOk()
            ->assertJsonPath('data.id', $attendance->id)
            ->assertJsonPath('data.employee.employee_code', 'EMP-ATT-003');

        $this->putJson('/api/attendances/' . $attendance->id, [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-02',
            'check_in' => '08:45',
            'check_out' => '17:15',
            'status' => 2,
            'remarks' => 'Updated through API',
        ])
            ->assertOk()
            ->assertJsonPath('data.check_in', '08:45')
            ->assertJsonPath('data.status', 2)
            ->assertJsonPath('data.remarks', 'Updated through API');
    }

    public function test_duplicate_attendance_and_invalid_status_are_rejected(): void
    {
        $employee = $this->createEmployee('EMP-ATT-004', 'Duplicate Test');
        $this->createAttendance($employee, '2026-12-03', 1);
        $this->allowAttendancePermissions();
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/attendances', [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-03',
            'status' => 1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id');

        $this->postJson('/api/attendances', [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-04',
            'status' => 6,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_create_restores_a_soft_deleted_employee_date_record_without_a_duplicate(): void
    {
        $employee = $this->createEmployee('EMP-ATT-007', 'Restore Test');
        $attendance = $this->createAttendance($employee, '2026-12-05', 3);
        $attendance->delete();
        $this->allowAttendancePermissions();
        $this->actingAs(User::factory()->create());

        $this->postJson('/api/attendances', [
            'employee_id' => $employee->id,
            'attendance_date' => '2026-12-05',
            'status' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $attendance->id)
            ->assertJsonPath('data.status', 1);

        $this->assertDatabaseCount('attendances', 1);
        $this->assertDatabaseHas('attendances', [
            'id' => $attendance->id,
            'deleted_at' => null,
        ]);
    }

    public function test_authorized_employee_list_returns_only_picker_fields_and_supports_search(): void
    {
        $this->createEmployee('EMP-ATT-005', 'Picker Employee');
        $this->createEmployee('EMP-ATT-006', 'Other Person');
        $this->allowAttendancePermissions();
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/employees?search=Picker&per_page=1')
            ->assertOk()
            ->assertJsonPath('data.0.employee_code', 'EMP-ATT-005')
            ->assertJsonPath('data.0.name', 'Picker Employee')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.monthly_salary')
            ->assertJsonMissingPath('data.0.nid_number');
    }

    private function allowAttendancePermissions(): void
    {
        Gate::before(static function ($user, string $ability) {
            return in_array($ability, [
                'attendance.viewAny',
                'attendance.view',
                'attendance.create',
                'attendance.update',
                'employee.list',
            ], true) ? true : null;
        });
    }

    private function createEmployee(string $employeeCode, string $name): Employee
    {
        return Employee::query()->create([
            'employee_code' => $employeeCode,
            'name' => $name,
            'joining_date' => '2025-01-01',
            'monthly_salary' => 80000,
            'nid_number' => 'TEST-NID-' . $employeeCode,
        ]);
    }

    private function createAttendance(Employee $employee, string $date, int $status): Attendance
    {
        return Attendance::query()->create([
            'employee_id' => $employee->id,
            'attendance_date' => $date,
            'status' => $status,
        ]);
    }
}
