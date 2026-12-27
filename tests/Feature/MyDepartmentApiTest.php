<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyDepartmentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_department_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/my-department')->assertUnauthorized();
    }

    public function test_personal_department_is_resolved_through_the_authenticated_employee(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $department = $this->createDepartment(
            'Fictional Operations',
            'FOP',
            'Fictional operations description.'
        );
        $otherDepartment = $this->createDepartment(
            'Other Fictional Department',
            'OFD',
            'Other department details must remain private.'
        );
        $this->createEmployee($user, 'EMP-DEPT-OWN-001', $department);
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-DEPT-OTHER-001', $otherDepartment);
        $this->actingAs($user);

        $this->getJson('/api/my-department?employee_id=' . $otherEmployee->id)
            ->assertOk()
            ->assertJsonPath('data.department_name', 'Fictional Operations')
            ->assertJsonPath('data.department_code', 'FOP')
            ->assertJsonPath('data.description', 'Fictional operations description.')
            ->assertJsonMissingPath('data.id')
            ->assertDontSee('Other Fictional Department')
            ->assertDontSee('Other department details must remain private.');
    }

    public function test_user_without_an_employee_or_assigned_department_receives_not_found(): void
    {
        $userWithoutEmployee = User::factory()->create();
        $this->actingAs($userWithoutEmployee);

        $this->getJson('/api/my-department')
            ->assertNotFound()
            ->assertJsonPath('message', 'No employee profile is linked to this account.');

        $userWithoutDepartment = User::factory()->create();
        $this->createEmployee($userWithoutDepartment, 'EMP-DEPT-NONE-001');
        $this->actingAs($userWithoutDepartment);

        $this->getJson('/api/my-department')
            ->assertNotFound()
            ->assertJsonPath('message', 'No department is assigned to this account.');
    }

    private function createDepartment(
        string $name,
        string $code,
        string $description
    ): Department {
        return Department::query()->create([
            'department_name' => $name,
            'department_code' => $code,
            'description' => $description,
        ]);
    }

    private function createEmployee(
        User $user,
        string $employeeCode,
        ?Department $department = null
    ): Employee {
        return Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => $employeeCode,
            'name' => 'Fictional Department Employee',
            'department_id' => $department?->id,
            'joining_date' => '2025-01-01',
        ]);
    }
}
