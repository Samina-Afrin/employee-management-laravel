<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class EmployeeApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sanctum.stateful' => ['localhost:8081']]);
        $this->withHeader('Origin', 'http://localhost:8081');
    }

    public function test_user_can_log_in_with_email_and_retrieve_safe_user_details(): void
    {
        $user = $this->createUser();
        $this->createEmployee($user);

        $response = $this->postJson('/api/login', [
            'identifier' => $user->email,
            'password' => 'correct-password',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('user.employee_code', 'EMP-TEST-001')
            ->assertJsonMissingPath('user.password');

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.employee_code', 'EMP-TEST-001')
            ->assertJsonMissingPath('user.password');
    }

    public function test_employee_can_log_in_with_employee_code(): void
    {
        $user = $this->createUser();
        $this->createEmployee($user);

        $this->postJson('/api/login', [
            'identifier' => 'EMP-TEST-001',
            'password' => 'correct-password',
        ])->assertOk()
            ->assertJsonPath('user.id', $user->id);
    }

    public function test_admin_user_without_an_employee_record_can_log_in_with_email(): void
    {
        $user = $this->createUser();

        $this->postJson('/api/login', [
            'identifier' => $user->email,
            'password' => 'correct-password',
        ])->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.employee_code', null);
    }

    public function test_login_rejects_an_invalid_password(): void
    {
        $user = $this->createUser();

        $this->postJson('/api/login', [
            'identifier' => $user->email,
            'password' => 'incorrect-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'The provided credentials are incorrect.');
    }

    public function test_login_rejects_an_employee_without_a_linked_user(): void
    {
        $this->createEmployee(null);

        $this->postJson('/api/login', [
            'identifier' => 'EMP-TEST-001',
            'password' => 'correct-password',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'The provided credentials are incorrect.');
    }

    public function test_employee_user_relationship_rejects_an_unknown_user(): void
    {
        $this->expectException(QueryException::class);
        $this->createEmployee(null, 99999);
    }

    public function test_user_can_be_linked_to_only_one_employee(): void
    {
        $user = $this->createUser();
        $this->createEmployee($user, null, 'EMP-TEST-001');

        $this->expectException(QueryException::class);
        $this->createEmployee($user, null, 'EMP-TEST-002');
    }

    public function test_logout_invalidates_the_authenticated_session(): void
    {
        $user = $this->createUser();
        $this->createEmployee($user);

        $this->postJson('/api/login', [
            'identifier' => $user->email,
            'password' => 'correct-password',
        ])->assertOk();

        $this->postJson('/api/logout')->assertOk();

        Auth::forgetGuards();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    private function createUser(): User
    {
        return User::factory()->create([
            'password' => Hash::make('correct-password'),
        ]);
    }

    private function createEmployee(?User $user, ?int $userId = null, string $code = 'EMP-TEST-001'): Employee
    {
        return Employee::query()->create([
            'user_id' => $user?->id ?? $userId,
            'employee_code' => $code,
            'name' => 'Test Employee',
            'joining_date' => '2025-01-01',
        ]);
    }
}
