<?php

namespace Tests\Feature;

use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyDesignationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_personal_designation_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/my-designation')->assertUnauthorized();
    }

    public function test_personal_designation_is_resolved_through_the_authenticated_employee(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $designation = $this->createDesignation(
            'Fictional Operations Executive',
            'FOP-EX',
            'Fictional operations description.'
        );
        $otherDesignation = $this->createDesignation(
            'Other Fictional Designation',
            'OTHER',
            'Other designation details must remain private.'
        );
        $this->createEmployee($user, 'EMP-DESIG-OWN-001', $designation);
        $otherEmployee = $this->createEmployee($otherUser, 'EMP-DESIG-OTHER-001', $otherDesignation);
        $this->actingAs($user);

        $this->getJson('/api/my-designation?employee_id=' . $otherEmployee->id)
            ->assertOk()
            ->assertJsonPath('data.designation_name', 'Fictional Operations Executive')
            ->assertJsonPath('data.designation_code', 'FOP-EX')
            ->assertJsonPath('data.description', 'Fictional operations description.')
            ->assertJsonMissingPath('data.id')
            ->assertDontSee('Other Fictional Designation')
            ->assertDontSee('Other designation details must remain private.');
    }

    public function test_user_without_an_employee_or_assigned_designation_receives_not_found(): void
    {
        $userWithoutEmployee = User::factory()->create();
        $this->actingAs($userWithoutEmployee);

        $this->getJson('/api/my-designation')
            ->assertNotFound()
            ->assertJsonPath('message', 'No employee profile is linked to this account.');

        $userWithoutDesignation = User::factory()->create();
        $this->createEmployee($userWithoutDesignation, 'EMP-DESIG-NONE-001');
        $this->actingAs($userWithoutDesignation);

        $this->getJson('/api/my-designation')
            ->assertNotFound()
            ->assertJsonPath('message', 'No designation is assigned to this account.');
    }

    private function createDesignation(
        string $name,
        string $code,
        string $description
    ): Designation {
        return Designation::query()->create([
            'designation_name' => $name,
            'designation_code' => $code,
            'description' => $description,
        ]);
    }

    private function createEmployee(
        User $user,
        string $employeeCode,
        ?Designation $designation = null
    ): Employee {
        return Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => $employeeCode,
            'name' => 'Fictional Designation Employee',
            'designation_id' => $designation?->id,
            'joining_date' => '2025-01-01',
        ]);
    }
}
