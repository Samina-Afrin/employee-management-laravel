<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Leave;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyLeaveApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_leave_endpoints_require_authentication(): void
    {
        $this->getJson('/api/my-leaves')->assertUnauthorized();
        $this->getJson('/api/my-leaves/1')->assertUnauthorized();
        $this->getJson('/api/my-leaves/options')->assertUnauthorized();
        $this->postJson('/api/my-leaves', [])->assertUnauthorized();
    }

    public function test_leave_list_is_scoped_to_the_authenticated_employee(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee($user, 'EMP-LEAVE-OWN-001');
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-LEAVE-OTHER-001');
        $ownLeave = $this->createLeave($employee, 1, '2026-12-01');
        $this->createLeave($otherEmployee, 2, '2026-12-02');
        $this->actingAs($user);

        $this->getJson('/api/my-leaves?leave_type=1&status=1&year=2026')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $ownLeave->id)
            ->assertJsonPath('data.0.leave_type_label', 'Casual')
            ->assertJsonPath('data.0.status_label', 'Pending')
            ->assertJsonMissingPath('data.0.employee_id')
            ->assertDontSee('EMP-LEAVE-OTHER-001');

        $this->getJson('/api/my-leaves?employee_id=' . $otherEmployee->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id');
    }

    public function test_leave_details_hide_another_employees_record(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee($user, 'EMP-LEAVE-OWN-002');
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-LEAVE-OTHER-002');
        $ownLeave = $this->createLeave($employee, 2, '2026-12-03');
        $otherLeave = $this->createLeave($otherEmployee, 3, '2026-12-04');
        $this->actingAs($user);

        $this->getJson('/api/my-leaves/' . $ownLeave->id)
            ->assertOk()
            ->assertJsonPath('data.id', $ownLeave->id)
            ->assertJsonPath('data.leave_type_label', 'Sick');

        $this->getJson('/api/my-leaves/' . $otherLeave->id)
            ->assertNotFound();
    }

    public function test_personal_leave_creation_uses_authenticated_employee_and_backend_values(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee($user, 'EMP-LEAVE-OWN-003');
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-LEAVE-OTHER-003');
        $this->actingAs($user);

        $this->postJson('/api/my-leaves', [
            'employee_id' => $otherEmployee->id,
            'leave_type' => 1,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id');

        $this->postJson('/api/my-leaves', [
            'leave_type' => 1,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'reason' => 'Personal leave test',
            'yearly_limit_days' => 999,
            'status' => 2,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['yearly_limit_days', 'status']);

        $response = $this->postJson('/api/my-leaves', [
            'leave_type' => 1,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-12',
            'reason' => 'Personal leave test',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.leave_type_label', 'Casual')
            ->assertJsonPath('data.total_days', 3)
            ->assertJsonPath('data.yearly_limit_days', 10)
            ->assertJsonPath('data.status', 1)
            ->assertJsonMissingPath('data.employee_id');

        $this->assertDatabaseHas('leaves', [
            'id' => $response->json('data.id'),
            'employee_id' => $employee->id,
            'leave_year' => 2026,
            'yearly_limit_days' => 10,
            'total_days' => 3,
            'status' => 1,
        ]);
    }

    public function test_leave_options_return_existing_types_limits_and_recorded_own_balance(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee($user, 'EMP-LEAVE-OPTIONS-001');
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-LEAVE-OPTIONS-002');
        $approvedLeave = $this->createLeave($employee, 1, '2026-12-05', 2);
        $approvedLeave->update([
            'remaining_balance' => 7,
        ]);
        $otherApprovedLeave = $this->createLeave($otherEmployee, 1, '2026-12-06', 2);
        $otherApprovedLeave->update([
            'remaining_balance' => 1,
        ]);
        $this->actingAs($user);

        $this->getJson('/api/my-leaves/options?year=2026')
            ->assertOk()
            ->assertJsonPath('data.leave_year', 2026)
            ->assertJsonPath('data.leave_types.0.value', 1)
            ->assertJsonPath('data.leave_types.0.label', 'Casual')
            ->assertJsonPath('data.leave_types.0.default_limit_days', 10)
            ->assertJsonPath('data.leave_types.0.last_recorded_remaining_days', 7)
            ->assertJsonPath('data.leave_types.7.label', 'Compensatory')
            ->assertJsonPath('data.statuses.0.label', 'Pending')
            ->assertJsonPath('data.statuses.2.label', 'Rejected');

        $this->getJson('/api/my-leaves/options?year=2026&employee_id=' . $otherEmployee->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id');
    }

    public function test_leave_application_validates_type_and_date_order(): void
    {
        $user = User::factory()->create();
        $this->createEmployee($user, 'EMP-LEAVE-VALIDATION-001');
        $this->actingAs($user);

        $this->postJson('/api/my-leaves', [
            'leave_type' => 9,
            'start_date' => '2026-12-12',
            'end_date' => '2026-12-10',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['leave_type', 'end_date']);
    }

    public function test_user_without_an_employee_cannot_access_personal_leave_data(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/my-leaves')
            ->assertNotFound()
            ->assertJsonPath('message', 'No employee profile is linked to this account.');
        $this->postJson('/api/my-leaves', [
            'leave_type' => 1,
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-10',
        ])->assertNotFound();
    }

    private function createEmployee(User $user, string $employeeCode): Employee
    {
        return Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => $employeeCode,
            'name' => 'Fictional Leave Employee',
            'joining_date' => '2025-01-01',
        ]);
    }

    private function createLeave(
        Employee $employee,
        int $leaveType,
        string $startDate,
        int $status = 1
    ): Leave {
        return Leave::query()->create([
            'employee_id' => $employee->id,
            'leave_type' => $leaveType,
            'leave_year' => (int) substr($startDate, 0, 4),
            'yearly_limit_days' => Leave::defaultLimit($leaveType),
            'start_date' => $startDate,
            'end_date' => $startDate,
            'total_days' => 1,
            'status' => $status,
        ]);
    }
}
