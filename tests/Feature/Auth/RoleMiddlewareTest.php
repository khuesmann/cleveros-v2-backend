<?php

namespace Tests\Feature\Auth;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        // Remove any leftover tenant SQLite database files from previous runs.
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);
    }

    public function test_manager_can_access_manager_route(): void
    {
        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $token = $user->createToken('test')->plainTextToken;

            $response = $this->withHeader('X-Tenant', 'test')
                ->withHeader('Authorization', "Bearer $token")
                ->getJson('/api/settings/users');

            $response->assertStatus(200);
        });
    }

    public function test_worker_cannot_access_manager_route(): void
    {
        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'worker'], ['name' => 'Worker']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $token = $user->createToken('test')->plainTextToken;

            $response = $this->withHeader('X-Tenant', 'test')
                ->withHeader('Authorization', "Bearer $token")
                ->getJson('/api/settings/users');

            $response->assertStatus(403);
        });
    }
}
