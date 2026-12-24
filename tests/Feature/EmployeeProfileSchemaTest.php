<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeProfileSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_has_user_relationships(): void
    {
        $user = User::factory()->create();

        $employee = Employee::query()->create([
            'user_id' => $user->id,
            'employee_code' => 'EMP-TEST-001',
            'name' => 'Test Employee',
            'joining_date' => '2025-01-01',
        ]);

        $this->assertSame($employee->id, $user->employee->id);
        $this->assertSame($user->id, $employee->user->id);
    }

    public function test_employee_serialization_hides_full_nid_and_tin_values(): void
    {
        $employee = new Employee([
            'employee_code' => 'EMP-TEST-001',
            'name' => 'Test Employee',
            'joining_date' => '2025-01-01',
            'nid_number' => '1234567890123',
        ]);
        $employee->tin_number = 'TIN-SECRET-001';

        $serialized = $employee->toArray();

        $this->assertArrayNotHasKey('nid_number', $serialized);
        $this->assertArrayNotHasKey('tin_number', $serialized);
    }
}
