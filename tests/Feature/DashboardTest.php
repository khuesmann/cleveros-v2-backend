<?php

namespace Tests\Feature;

use App\Models\Central\Tenant;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\GoodsIn;
use App\Models\GoodsOut;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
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

    public function test_returns_all_counts(): void
    {
        $this->tenant->run(function () {
            $position = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1500]);
            Employee::create(['name' => 'Anna M', 'shift_position_id' => $position->id]);
            Employee::create(['name' => 'Bob K',  'shift_position_id' => $position->id]);
        });

        $this->asManager()->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonStructure(['warehouses', 'goods_in', 'goods_out', 'orders', 'employees'])
            ->assertJsonPath('employees', 2);
    }

    public function test_counts_reflect_actual_records(): void
    {
        $this->asManager()->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('warehouses', 0)
            ->assertJsonPath('goods_in', 0)
            ->assertJsonPath('goods_out', 0)
            ->assertJsonPath('orders', 0)
            ->assertJsonPath('employees', 0);
    }

    public function test_requires_authentication(): void
    {
        $this->withHeader('X-Tenant', 'test')
            ->getJson('/api/dashboard')
            ->assertStatus(401);
    }
}
