<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTest extends TestCase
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

    public function test_manager_can_list_users(): void
    {
        $this->tenant->run(fn () => User::factory()->count(3)->create());

        $response = $this->asManager()->getJson('/api/settings/users');

        $response->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_manager_can_create_user(): void
    {
        $response = $this->asManager()->postJson('/api/settings/users', [
            'name'     => 'Jane Smith',
            'email'    => 'jane@example.com',
            'password' => 'password123',
            'roles'    => ['worker'],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.email', 'jane@example.com')
            ->assertJsonPath('data.roles.0', 'worker');
    }

    public function test_manager_can_show_user(): void
    {
        $userId = null;
        $this->tenant->run(function () use (&$userId) {
            $userId = User::factory()->create()->id;
        });

        $response = $this->asManager()->getJson("/api/settings/users/{$userId}");

        $response->assertStatus(200)->assertJsonPath('data.id', $userId);
    }

    public function test_manager_can_update_user(): void
    {
        $userId = null;
        $this->tenant->run(function () use (&$userId) {
            $userId = User::factory()->create()->id;
        });

        $response = $this->asManager()->putJson("/api/settings/users/{$userId}", [
            'name'      => 'Updated Name',
            'email'     => 'updated@example.com',
            'is_active' => false,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Updated Name')
            ->assertJsonPath('data.is_active', false);
    }

    public function test_manager_can_delete_user(): void
    {
        $userId = null;
        $this->tenant->run(function () use (&$userId) {
            $userId = User::factory()->create()->id;
        });

        $this->asManager()->deleteJson("/api/settings/users/{$userId}")->assertStatus(204);
    }

    public function test_worker_cannot_access_users(): void
    {
        $workerToken = null;
        $this->tenant->run(function () use (&$workerToken) {
            $role = Role::firstOrCreate(['code' => 'worker'], ['name' => 'Worker']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $workerToken = $user->createToken('test')->plainTextToken;
        });

        $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$workerToken}")
            ->getJson('/api/settings/users')
            ->assertStatus(403);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->withHeader('X-Tenant', 'test')
            ->getJson('/api/settings/users')
            ->assertStatus(401);
    }
}
