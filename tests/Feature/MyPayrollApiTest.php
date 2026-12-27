<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Payroll;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyPayrollApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_payroll_endpoints_require_authentication(): void
    {
        $this->getJson('/api/my-payrolls')->assertUnauthorized();
        $this->getJson('/api/my-payrolls/1')->assertUnauthorized();
    }

    public function test_payroll_list_is_scoped_to_the_authenticated_employee(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee($user, 'EMP-PAYROLL-OWN-001');
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-PAYROLL-OTHER-001');
        $ownPayroll = $this->createPayroll($employee, 11);
        $this->createPayroll($otherEmployee, 11);
        $this->actingAs($user);

        $this->getJson('/api/my-payrolls?month=11&year=2026')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $ownPayroll->id)
            ->assertJsonPath('data.0.net_salary', '25500.00')
            ->assertJsonMissingPath('data.0.employee_id');

        $this->getJson('/api/my-payrolls?employee_id=' . $otherEmployee->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('employee_id');
    }

    public function test_payroll_details_and_payslip_data_are_limited_to_owned_record(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createEmployee($user, 'EMP-PAYROLL-OWN-002');
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-PAYROLL-OTHER-002');
        $ownPayroll = $this->createPayroll($employee, 12, 'paid');
        $ownPayroll->details()->create([
            'type' => 'allowance',
            'title' => 'House Rent',
            'amount' => 1000,
        ]);
        $ownPayroll->details()->create([
            'type' => 'deduction',
            'title' => 'Tax',
            'amount' => 500,
        ]);
        $otherPayroll = $this->createPayroll($otherEmployee, 12);
        $this->actingAs($user);

        $this->getJson('/api/my-payrolls/' . $ownPayroll->id)
            ->assertOk()
            ->assertJsonPath('data.employee.name', 'Fictional Payroll Employee')
            ->assertJsonPath('data.employee.employee_code', 'EMP-PAYROLL-OWN-002')
            ->assertJsonPath('data.basic_salary', '25000.00')
            ->assertJsonPath('data.gross_salary', '26000.00')
            ->assertJsonPath('data.net_salary', '25500.00')
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.details.0.title', 'House Rent')
            ->assertJsonPath('data.details.0.amount', '1000.00')
            ->assertJsonMissingPath('data.employee.user_id')
            ->assertJsonMissingPath('data.employee.monthly_salary')
            ->assertDontSee('EMP-PAYROLL-OTHER-002');

        $this->getJson('/api/my-payrolls/' . $otherPayroll->id)
            ->assertNotFound();
    }

    public function test_user_without_an_employee_cannot_read_personal_payrolls(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/my-payrolls')
            ->assertNotFound()
            ->assertJsonPath('message', 'No employee profile is linked to this account.');

        $this->getJson('/api/my-payrolls/1')->assertNotFound();
    }

    private function createEmployee(User $user, string $employeeCode): Employee
    {
        return Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => $employeeCode,
            'name' => 'Fictional Payroll Employee',
            'joining_date' => '2025-01-01',
        ]);
    }

    private function createPayroll(
        Employee $employee,
        int $month,
        string $status = 'pending'
    ): Payroll {
        return Payroll::query()->create([
            'employee_id' => $employee->id,
            'month' => $month,
            'year' => 2026,
            'basic_salary' => 25000,
            'total_allowance' => 1000,
            'total_deduction' => 500,
            'gross_salary' => 26000,
            'net_salary' => 25500,
            'status' => $status,
        ]);
    }
}
