<?php

namespace Tests\Feature\Auth;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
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

    public function test_user_can_login(): void
    {
        $this->tenant->run(function () {
            User::factory()->create([
                'email'    => 'admin@test.com',
                'password' => bcrypt('password'),
            ]);
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->postJson('/api/auth/login', [
                'email'    => 'admin@test.com',
                'password' => 'password',
            ]);

        $response->assertStatus(200)
                 ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->tenant->run(function () {
            User::factory()->create(['email' => 'admin@test.com', 'password' => bcrypt('correct')]);
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->postJson('/api/auth/login', [
                'email'    => 'admin@test.com',
                'password' => 'wrong',
            ]);

        $response->assertStatus(401);
    }

    public function test_authenticated_user_can_fetch_me(): void
    {
        $token = null;
        $this->tenant->run(function () use (&$token) {
            $user  = User::factory()->create();
            $token = $user->createToken('test')->plainTextToken;
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/auth/me');

        $response->assertStatus(200)->assertJsonStructure(['data' => ['id', 'email']]);
    }

    public function test_user_can_logout(): void
    {
        $token = null;
        $this->tenant->run(function () use (&$token) {
            $user  = User::factory()->create();
            $token = $user->createToken('test')->plainTextToken;
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/auth/logout');

        $response->assertStatus(200);
    }
}
