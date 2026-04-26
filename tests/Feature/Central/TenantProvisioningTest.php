<?php

namespace Tests\Feature\Central;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private string $centralKey = 'test-central-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.central_api_key' => $this->centralKey]);

        // Remove any leftover tenant SQLite database files from previous runs.
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));
    }

    public function test_can_create_tenant(): void
    {
        $response = $this->withHeader('X-Central-Key', $this->centralKey)
            ->postJson('/central/tenants', [
                'id'       => 'acme',
                'name'     => 'Acme Foods',
                'subdomain'=> 'acme',
                'admin_email'    => 'admin@acme.com',
                'admin_password' => 'password123',
            ]);

        $response->assertStatus(201)
                 ->assertJsonPath('data.id', 'acme');

        $this->assertDatabaseHas('tenants', ['id' => 'acme']);
    }

    public function test_cannot_create_tenant_without_central_key(): void
    {
        $response = $this->postJson('/central/tenants', [
            'id' => 'acme', 'name' => 'Acme',
        ]);

        $response->assertStatus(401);
    }

    public function test_can_list_tenants(): void
    {
        $this->withHeader('X-Central-Key', $this->centralKey)
             ->postJson('/central/tenants', [
                 'id' => 'acme', 'name' => 'Acme Foods', 'subdomain' => 'acme',
                 'admin_email' => 'admin@acme.com', 'admin_password' => 'password',
             ]);

        $response = $this->withHeader('X-Central-Key', $this->centralKey)
            ->getJson('/central/tenants');

        $response->assertStatus(200)
                 ->assertJsonCount(1, 'data');
    }

    public function test_can_delete_tenant(): void
    {
        $this->withHeader('X-Central-Key', $this->centralKey)
             ->postJson('/central/tenants', [
                 'id' => 'acme', 'name' => 'Acme', 'subdomain' => 'acme',
                 'admin_email' => 'admin@acme.com', 'admin_password' => 'password',
             ]);

        $response = $this->withHeader('X-Central-Key', $this->centralKey)
            ->deleteJson('/central/tenants/acme');

        $response->assertStatus(204);
        $this->assertDatabaseMissing('tenants', ['id' => 'acme']);
    }
}
