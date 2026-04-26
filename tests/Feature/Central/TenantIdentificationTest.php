<?php

namespace Tests\Feature\Central;

use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Central\Tenant;
use Tests\TestCase;

class TenantIdentificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Remove any leftover tenant SQLite database files from previous runs.
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));
    }

    public function test_tenant_resolved_from_x_tenant_header(): void
    {
        $tenant = Tenant::create(['id' => 'acme', 'name' => 'Acme Corp']);
        $tenant->domains()->create(['domain' => 'acme.localhost']);

        $response = $this->withHeader('X-Tenant', 'acme')
            ->getJson('/api/auth/me');

        // 401 means tenant was resolved (not 404 which means unresolved)
        $response->assertStatus(401);
    }

    public function test_unknown_tenant_returns_404(): void
    {
        $response = $this->withHeader('X-Tenant', 'nonexistent')
            ->getJson('/api/auth/me');

        $response->assertStatus(404);
    }
}
