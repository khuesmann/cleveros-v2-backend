<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Central\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));
        $this->admin = Admin::create(['email' => 'admin@test.com', 'password' => 'pass']);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
    }

    // --- stats ---

    public function test_stats_requires_admin_auth(): void
    {
        $this->getJson('/admin/api/stats')->assertStatus(401);
    }

    public function test_stats_returns_zero_counts_with_no_tenants(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/stats')
             ->assertStatus(200)
             ->assertJson(['total_tenants' => 0, 'new_this_month' => 0]);
    }

    public function test_stats_counts_all_tenants(): void
    {
        Tenant::create(['id' => 'a', 'name' => 'A']);
        Tenant::create(['id' => 'b', 'name' => 'B']);

        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/stats')
             ->assertJsonPath('total_tenants', 2);
    }

    // --- tenants list ---

    public function test_tenants_requires_admin_auth(): void
    {
        $this->getJson('/admin/api/tenants')->assertStatus(401);
    }

    public function test_tenants_returns_empty_array_with_no_tenants(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/tenants')
             ->assertStatus(200)
             ->assertJson([]);
    }

    public function test_tenants_returns_list_with_correct_shape(): void
    {
        Tenant::create(['id' => 'acme', 'name' => 'Acme Corp']);

        $response = $this->actingAs($this->admin, 'admin')
                         ->getJson('/admin/api/tenants');

        $response->assertStatus(200)
                 ->assertJsonStructure([['id', 'name', 'domain', 'created_at', 'db_ok']])
                 ->assertJsonPath('0.id', 'acme')
                 ->assertJsonPath('0.name', 'Acme Corp')
                 ->assertJsonPath('0.db_ok', true); // CreateDatabase job ran via event
    }

    public function test_tenants_db_ok_is_true_when_database_file_exists(): void
    {
        Tenant::create(['id' => 'acme', 'name' => 'Acme Corp']);

        $response = $this->actingAs($this->admin, 'admin')
                         ->getJson('/admin/api/tenants');

        $response->assertStatus(200)
                 ->assertJsonPath('0.db_ok', true);

        $this->assertTrue(file_exists(database_path('tenantacme')));
    }
}
