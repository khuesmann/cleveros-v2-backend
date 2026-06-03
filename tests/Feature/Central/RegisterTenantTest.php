<?php

namespace Tests\Feature\Central;

use App\Models\Central\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegisterTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));
    }

    public function test_public_registration_provisions_tenant_and_admin_can_log_in(): void
    {
        $register = $this->postJson('/api/register', [
            'company_name'                  => 'Acme Foods',
            'subdomain'                     => 'acme',
            'admin_email'                   => 'owner@acme.test',
            'admin_password'                => 'secret123',
            'admin_password_confirmation'   => 'secret123',
        ]);

        $register->assertStatus(201)->assertJsonPath('data.id', 'acme');

        $this->assertDatabaseHas('tenants', ['id' => 'acme']);
        $this->assertDatabaseHas('domains', ['domain' => 'acme.' . config('app.domain', 'localhost')]);

        $tenant = Tenant::find('acme');
        $this->assertNull($tenant->admin_password, 'plain password must not be persisted in central tenant data');

        $login = $this->withHeader('X-Tenant', 'acme')
            ->postJson('/api/auth/login', [
                'email'    => 'owner@acme.test',
                'password' => 'secret123',
            ]);

        $login->assertStatus(200)
            ->assertJsonStructure(['data' => ['token', 'user' => ['id', 'email', 'roles']]])
            ->assertJsonPath('data.user.email', 'owner@acme.test')
            ->assertJsonPath('data.user.roles.0', 'admin');
    }

    public function test_registration_rejects_duplicate_subdomain(): void
    {
        $this->postJson('/api/register', [
            'company_name'                => 'Acme',
            'subdomain'                   => 'acme',
            'admin_email'                 => 'owner@acme.test',
            'admin_password'              => 'secret123',
            'admin_password_confirmation' => 'secret123',
        ])->assertStatus(201);

        $this->postJson('/api/register', [
            'company_name'                => 'Acme Two',
            'subdomain'                   => 'acme',
            'admin_email'                 => 'owner2@acme.test',
            'admin_password'              => 'secret123',
            'admin_password_confirmation' => 'secret123',
        ])->assertStatus(422)->assertJsonValidationErrors(['subdomain']);
    }

    public function test_registration_validates_password_confirmation(): void
    {
        $this->postJson('/api/register', [
            'company_name'                => 'Acme',
            'subdomain'                   => 'acme',
            'admin_email'                 => 'owner@acme.test',
            'admin_password'              => 'secret123',
            'admin_password_confirmation' => 'different',
        ])->assertStatus(422)->assertJsonValidationErrors(['admin_password']);
    }
}
