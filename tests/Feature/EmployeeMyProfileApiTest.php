<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeMyProfileApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_employee_can_view_only_their_profile_and_related_names(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $department = Department::query()->create([
            'department_name' => 'People',
            'department_code' => 'PEO',
        ]);
        $designation = Designation::query()->create([
            'department_id' => $department->id,
            'designation_name' => 'HR Officer',
        ]);
        $employee = Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => 'EMP-TEST-001',
            'name' => 'Fictional Employee',
            'department_id' => $department->id,
            'designation_id' => $designation->id,
            'photo' => 'employees/profile.png',
            'phone' => '555-0101',
            'father_name' => 'Fictional Father',
            'mother_name' => 'Fictional Mother',
            'date_of_birth' => '1990-04-12',
            'gender' => 1,
            'marital_status' => 'single',
            'blood_group' => 'O+',
            'joining_date' => '2020-01-15',
            'address' => 'Fictional legacy address',
            'present_address' => 'Fictional present address',
            'permanent_address' => 'Fictional permanent address',
            'nid_number' => '1234567890123',
            'monthly_salary' => 50000,
        ]);
        $employee->tin_number = 'TIN-PRIVATE-001';
        $employee->save();

        $otherEmployee = Employee::query()->create([
            'user_id' => $otherUser->id,
            'employee_code' => 'EMP-TEST-002',
            'name' => 'Other Fictional Employee',
            'joining_date' => '2021-02-03',
        ]);

        $this->actingAs($user);

        $response = $this->getJson(
            '/api/my-profile?employee_id=' . $otherEmployee->id . '&user_id=' . $otherUser->id
        );

        $response->assertOk()
            ->assertJsonPath('data.employee_id', $employee->id)
            ->assertJsonPath('data.employee_code', 'EMP-TEST-001')
            ->assertJsonPath('data.name', 'Fictional Employee')
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.phone', '555-0101')
            ->assertJsonPath('data.father_name', 'Fictional Father')
            ->assertJsonPath('data.mother_name', 'Fictional Mother')
            ->assertJsonPath('data.marital_status', 'single')
            ->assertJsonPath('data.blood_group', 'O+')
            ->assertJsonPath('data.present_address', 'Fictional present address')
            ->assertJsonPath('data.permanent_address', 'Fictional permanent address')
            ->assertJsonPath('data.department', 'People')
            ->assertJsonPath('data.designation', 'HR Officer')
            ->assertJsonPath('data.employment_status', 1)
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.monthly_salary')
            ->assertJsonMissingPath('data.nid_number')
            ->assertJsonMissingPath('data.tin_number')
            ->assertDontSee('1234567890123')
            ->assertDontSee('TIN-PRIVATE-001')
            ->assertDontSee('Other Fictional Employee');
    }

    public function test_unauthenticated_requests_are_rejected(): void
    {
        $this->getJson('/api/my-profile')->assertUnauthorized();
    }

    public function test_user_without_an_employee_receives_not_found(): void
    {
        $this->actingAs(User::factory()->create());

        $this->getJson('/api/my-profile')
            ->assertNotFound()
            ->assertJsonPath('message', 'No employee profile is linked to this account.');
    }

    public function test_authenticated_employee_can_update_and_read_back_the_six_editable_fields(): void
    {
        $user = User::factory()->create();
        $this->createLinkedEmployee($user, 'EMP-EDIT-001');
        $this->actingAs($user);

        $payload = [
            'father_name' => 'Fictional Father',
            'mother_name' => 'Fictional Mother',
            'marital_status' => 'married',
            'blood_group' => 'AB+',
            'present_address' => 'Fictional present address',
            'permanent_address' => 'Fictional permanent address',
        ];

        $this->putJson('/api/my-profile', $payload)
            ->assertOk()
            ->assertJsonPath('data.father_name', $payload['father_name'])
            ->assertJsonPath('data.mother_name', $payload['mother_name'])
            ->assertJsonPath('data.marital_status', $payload['marital_status'])
            ->assertJsonPath('data.blood_group', $payload['blood_group'])
            ->assertJsonPath('data.present_address', $payload['present_address'])
            ->assertJsonPath('data.permanent_address', $payload['permanent_address'])
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.nid_number')
            ->assertJsonMissingPath('data.tin_number');

        $this->getJson('/api/my-profile')
            ->assertOk()
            ->assertJsonPath('data.father_name', $payload['father_name'])
            ->assertJsonPath('data.mother_name', $payload['mother_name'])
            ->assertJsonPath('data.marital_status', $payload['marital_status'])
            ->assertJsonPath('data.blood_group', $payload['blood_group'])
            ->assertJsonPath('data.present_address', $payload['present_address'])
            ->assertJsonPath('data.permanent_address', $payload['permanent_address']);
    }

    public function test_unauthenticated_users_cannot_update_a_profile(): void
    {
        $this->putJson('/api/my-profile', ['father_name' => 'Fictional Father'])
            ->assertUnauthorized();
    }

    public function test_user_without_an_employee_cannot_update_a_profile(): void
    {
        $this->actingAs(User::factory()->create());

        $this->putJson('/api/my-profile', ['father_name' => 'Fictional Father'])
            ->assertNotFound()
            ->assertJsonPath('message', 'No employee profile is linked to this account.');
    }

    public function test_invalid_marital_status_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->createLinkedEmployee($user, 'EMP-EDIT-STATUS');
        $this->actingAs($user);

        $this->putJson('/api/my-profile', ['marital_status' => 'engaged'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('marital_status');
    }

    public function test_invalid_blood_group_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->createLinkedEmployee($user, 'EMP-EDIT-BLOOD');
        $this->actingAs($user);

        $this->putJson('/api/my-profile', ['blood_group' => 'C+'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('blood_group');
    }

    public function test_extra_identifiers_and_protected_fields_cannot_change_any_employee(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $employee = $this->createLinkedEmployee($user, 'EMP-EDIT-OWN');
        $otherEmployee = $this->createLinkedEmployee($otherUser, 'EMP-EDIT-OTHER');
        $employee->monthly_salary = 52000;
        $employee->nid_number = 'TEST-NID-EDIT-001';
        $employee->tin_number = 'TEST-TIN-EDIT-001';
        $employee->save();
        $originalPassword = $user->getRawOriginal('password');
        $this->actingAs($user);

        $this->putJson('/api/my-profile', [
            'father_name' => 'Updated Fictional Father',
            'employee_id' => $otherEmployee->id,
            'user_id' => $otherUser->id,
            'employee_code' => 'EMP-CHANGED',
            'name' => 'Changed Employee Name',
            'password' => 'changed-password',
            'monthly_salary' => 1,
            'department_id' => 999,
            'designation_id' => 999,
            'joining_date' => '2000-01-01',
            'status' => 0,
            'nid_number' => 'CHANGED-NID',
            'tin_number' => 'CHANGED-TIN',
        ])
            ->assertOk()
            ->assertJsonPath('data.employee_code', 'EMP-EDIT-OWN')
            ->assertJsonPath('data.father_name', 'Updated Fictional Father')
            ->assertJsonMissingPath('data.user_id')
            ->assertJsonMissingPath('data.nid_number')
            ->assertJsonMissingPath('data.tin_number');

        $employee->refresh();
        $otherEmployee->refresh();
        $user->refresh();

        $this->assertSame('EMP-EDIT-OWN', $employee->employee_code);
        $this->assertSame($user->id, $employee->user_id);
        $this->assertSame(52000.0, (float) $employee->monthly_salary);
        $this->assertSame(1, $employee->status);
        $this->assertSame('2024-01-01', $employee->joining_date->toDateString());
        $this->assertNull($employee->department_id);
        $this->assertNull($employee->designation_id);
        $this->assertSame('TEST-NID-EDIT-001', $employee->nid_number);
        $this->assertSame('TEST-TIN-EDIT-001', $employee->tin_number);
        $this->assertSame($originalPassword, $user->getRawOriginal('password'));
        $this->assertSame('EMP-EDIT-OTHER', $otherEmployee->employee_code);
        $this->assertSame($otherUser->id, $otherEmployee->user_id);
        $this->assertNull($otherEmployee->father_name);
    }

    public function test_nullable_editable_fields_can_be_cleared(): void
    {
        $user = User::factory()->create();
        $employee = $this->createLinkedEmployee($user, 'EMP-EDIT-NULL');
        $employee->fill([
            'father_name' => 'Fictional Father',
            'mother_name' => 'Fictional Mother',
            'marital_status' => 'single',
            'blood_group' => 'O+',
            'present_address' => 'Fictional present address',
            'permanent_address' => 'Fictional permanent address',
        ])->save();
        $this->actingAs($user);
        $payload = array_fill_keys([
            'father_name',
            'mother_name',
            'marital_status',
            'blood_group',
            'present_address',
            'permanent_address',
        ], null);

        $this->putJson('/api/my-profile', $payload)
            ->assertOk()
            ->assertJsonStructure([
                'data' => array_keys($payload),
            ])
            ->assertJsonPath('data.father_name', null)
            ->assertJsonPath('data.mother_name', null)
            ->assertJsonPath('data.marital_status', null)
            ->assertJsonPath('data.blood_group', null)
            ->assertJsonPath('data.present_address', null)
            ->assertJsonPath('data.permanent_address', null);

        $this->getJson('/api/my-profile')
            ->assertOk()
            ->assertJsonPath('data.father_name', null)
            ->assertJsonPath('data.mother_name', null)
            ->assertJsonPath('data.marital_status', null)
            ->assertJsonPath('data.blood_group', null)
            ->assertJsonPath('data.present_address', null)
            ->assertJsonPath('data.permanent_address', null);
    }

    public function test_address_cannot_exceed_the_mysql_text_column_capacity(): void
    {
        $user = User::factory()->create();
        $this->createLinkedEmployee($user, 'EMP-EDIT-LENGTH');
        $this->actingAs($user);

        $this->putJson('/api/my-profile', [
            'present_address' => str_repeat('a', 16384),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('present_address');
    }

    public function test_employee_employment_status_is_returned_from_the_existing_status_column(): void
    {
        $user = User::factory()->create();
        $employee = $this->createLinkedEmployee($user, 'EMP-EDIT-INACTIVE');
        $employee->update(['status' => 2]);
        $this->actingAs($user);

        $this->getJson('/api/my-profile')
            ->assertOk()
            ->assertJsonPath('data.employment_status', 2);
    }

    public function test_nullable_profile_fields_are_returned_as_null(): void
    {
        $user = User::factory()->create();
        Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => 'EMP-TEST-NULL',
            'name' => 'Nullable Fictional Employee',
            'joining_date' => '2022-03-04',
        ]);

        $this->actingAs($user);

        $this->getJson('/api/my-profile')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'father_name',
                    'mother_name',
                    'marital_status',
                    'blood_group',
                    'present_address',
                    'permanent_address',
                ],
            ])
            ->assertJsonPath('data.photo', null)
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.father_name', null)
            ->assertJsonPath('data.mother_name', null)
            ->assertJsonPath('data.date_of_birth', null)
            ->assertJsonPath('data.marital_status', null)
            ->assertJsonPath('data.blood_group', null)
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.present_address', null)
            ->assertJsonPath('data.permanent_address', null)
            ->assertJsonPath('data.department', null)
            ->assertJsonPath('data.designation', null);
    }

    private function createLinkedEmployee(User $user, string $employeeCode): Employee
    {
        return Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => $employeeCode,
            'name' => 'Fictional Edit Employee',
            'joining_date' => '2024-01-01',
        ]);
    }
}
