<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    // ─── Employee Positions ───────────────────────────────────────────────

    public function test_can_list_employee_positions(): void
    {
        $this->tenant->run(fn () => EmployeePosition::create(['name' => 'Line Worker', 'hourly_rate' => 1500]));

        $this->asManager()->getJson('/api/settings/employee-positions')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_create_employee_position(): void
    {
        $this->asManager()->postJson('/api/settings/employee-positions', [
            'name'        => 'Supervisor',
            'hourly_rate' => 2000,
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Supervisor')
          ->assertJsonPath('data.hourly_rate', 2000);
    }

    public function test_can_show_employee_position(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200])->id;
        });

        $this->asManager()->getJson("/api/settings/employee-positions/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $id);
    }

    public function test_can_update_employee_position(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200])->id;
        });

        $this->asManager()->putJson("/api/settings/employee-positions/{$id}", [
            'name'        => 'Senior Worker',
            'hourly_rate' => 1800,
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'Senior Worker')
          ->assertJsonPath('data.hourly_rate', 1800);
    }

    public function test_can_delete_employee_position(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = EmployeePosition::create(['name' => 'Temp', 'hourly_rate' => 1000])->id;
        });

        $this->asManager()->deleteJson("/api/settings/employee-positions/{$id}")
            ->assertStatus(204);
    }

    // ─── Employees ────────────────────────────────────────────────────────

    public function test_can_list_employees(): void
    {
        $this->tenant->run(function () {
            $position = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
            Employee::create(['name' => 'Alice', 'shift_position_id' => $position->id]);
        });

        $this->asManager()->getJson('/api/settings/employees')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_create_employee(): void
    {
        $positionId = null;
        $this->tenant->run(function () use (&$positionId) {
            $positionId = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200])->id;
        });

        $this->asManager()->postJson('/api/settings/employees', [
            'name'                => 'Bob',
            'employee_position_id'=> $positionId,
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Bob')
          ->assertJsonPath('data.employee_position_id', $positionId);
    }

    public function test_can_show_employee(): void
    {
        $employeeId = null;
        $this->tenant->run(function () use (&$employeeId) {
            $position   = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
            $employeeId = Employee::create(['name' => 'Alice', 'shift_position_id' => $position->id])->id;
        });

        $this->asManager()->getJson("/api/settings/employees/{$employeeId}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $employeeId);
    }

    public function test_can_update_employee(): void
    {
        $employeeId = null;
        $positionId = null;
        $this->tenant->run(function () use (&$employeeId, &$positionId) {
            $position   = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
            $positionId = $position->id;
            $employeeId = Employee::create(['name' => 'Bob', 'shift_position_id' => $position->id])->id;
        });

        $this->asManager()->putJson("/api/settings/employees/{$employeeId}", [
            'name'                => 'Robert',
            'employee_position_id'=> $positionId,
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'Robert');
    }

    public function test_can_delete_employee(): void
    {
        $employeeId = null;
        $this->tenant->run(function () use (&$employeeId) {
            $position   = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
            $employeeId = Employee::create(['name' => 'Bob', 'shift_position_id' => $position->id])->id;
        });

        $this->asManager()->deleteJson("/api/settings/employees/{$employeeId}")
            ->assertStatus(204);
    }

    public function test_employee_list_includes_user_email(): void
    {
        $this->tenant->run(function () {
            $position = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
            $user     = User::factory()->create(['email' => 'alice@example.com']);
            Employee::create(['name' => 'Alice', 'shift_position_id' => $position->id, 'user_id' => $user->id]);
        });

        $this->asManager()->getJson('/api/settings/employees')
            ->assertStatus(200)
            ->assertJsonPath('data.0.user_email', 'alice@example.com');
    }

    public function test_creating_employee_with_user_email_creates_linked_user(): void
    {
        $positionId = null;
        $this->tenant->run(function () use (&$positionId) {
            $positionId = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200])->id;
        });

        $this->asManager()->postJson('/api/settings/employees', [
            'name'                => 'Bob',
            'employee_position_id'=> $positionId,
            'user_email'          => 'bob@example.com',
            'user_password'       => 'secret123',
        ])->assertStatus(201)
          ->assertJsonPath('data.user_email', 'bob@example.com');

        $this->tenant->run(function () {
            $this->assertDatabaseHas('users', ['email' => 'bob@example.com']);
        });
    }

    public function test_creating_employee_with_email_but_no_password_fails(): void
    {
        $positionId = null;
        $this->tenant->run(function () use (&$positionId) {
            $positionId = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200])->id;
        });

        $this->asManager()->postJson('/api/settings/employees', [
            'name'                => 'Bob',
            'employee_position_id'=> $positionId,
            'user_email'          => 'bob@example.com',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['user_password']);
    }

    public function test_updating_employee_can_reset_password(): void
    {
        $employeeId = null;
        $positionId = null;
        $this->tenant->run(function () use (&$employeeId, &$positionId) {
            $position   = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
            $positionId = $position->id;
            $user       = User::factory()->create(['email' => 'carol@example.com']);
            $employeeId = Employee::create([
                'name'             => 'Carol',
                'shift_position_id'=> $position->id,
                'user_id'          => $user->id,
            ])->id;
        });

        $this->asManager()->putJson("/api/settings/employees/{$employeeId}", [
            'name'                => 'Carol',
            'employee_position_id'=> $positionId,
            'user_email'          => 'carol@example.com',
            'user_password'       => 'newpassword123',
        ])->assertStatus(200)
          ->assertJsonPath('data.user_email', 'carol@example.com');
    }
}
