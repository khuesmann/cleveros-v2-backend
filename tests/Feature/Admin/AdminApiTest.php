<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Central\Domain;
use App\Models\Central\Tenant;
use App\Models\User;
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

    // getJson() sends Accept: application/json, causing Laravel's Authenticate middleware
    // to return 401 instead of redirecting to login for unauthenticated requests.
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

    public function test_stats_new_this_month_only_counts_current_month_tenants(): void
    {
        Tenant::create(['id' => 'old', 'name' => 'Old']);
        \Illuminate\Support\Facades\DB::table('tenants')->where('id', 'old')->update(['created_at' => now()->subMonths(2)]);
        Tenant::create(['id' => 'new', 'name' => 'New']);

        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/stats')
             ->assertJsonPath('total_tenants', 2)
             ->assertJsonPath('new_this_month', 1);
    }

    // --- tenants list ---

    // getJson() sends Accept: application/json, causing Laravel's Authenticate middleware
    // to return 401 instead of redirecting to login for unauthenticated requests.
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

    // --- store ---

    public function test_store_creates_tenant_and_returns_201(): void
    {
        $response = $this->actingAs($this->admin, 'admin')
                         ->postJson('/admin/api/tenants', [
                             'name'   => 'Acme Corp',
                             'domain' => 'acme.localhost',
                         ]);

        $response->assertStatus(201)
                 ->assertJsonPath('id', 'acme-corp')
                 ->assertJsonPath('name', 'Acme Corp')
                 ->assertJsonPath('domain', 'acme.localhost');

        $this->assertDatabaseHas('tenants', ['id' => 'acme-corp', 'name' => 'Acme Corp']);
        $this->assertDatabaseHas('domains', ['domain' => 'acme.localhost']);
    }

    public function test_store_validates_required_fields(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->postJson('/admin/api/tenants', [])
             ->assertStatus(422)
             ->assertJsonStructure(['errors' => ['name', 'domain']]);
    }

    public function test_store_rejects_duplicate_domain(): void
    {
        Tenant::create(['id' => 'first', 'name' => 'First']);
        Domain::create(['domain' => 'taken.localhost', 'tenant_id' => 'first']);

        $this->actingAs($this->admin, 'admin')
             ->postJson('/admin/api/tenants', ['name' => 'Second', 'domain' => 'taken.localhost'])
             ->assertStatus(422)
             ->assertJsonStructure(['errors' => ['domain']]);
    }

    public function test_store_rejects_duplicate_name(): void
    {
        Tenant::create(['id' => 'acme', 'name' => 'Acme']);

        $this->actingAs($this->admin, 'admin')
             ->postJson('/admin/api/tenants', ['name' => 'Acme', 'domain' => 'new.localhost'])
             ->assertStatus(422)
             ->assertJsonStructure(['errors' => ['name']]);
    }

    // --- destroy ---

    public function test_destroy_deletes_tenant(): void
    {
        Tenant::create(['id' => 'to-delete', 'name' => 'To Delete']);

        $this->actingAs($this->admin, 'admin')
             ->deleteJson('/admin/api/tenants/to-delete')
             ->assertStatus(204);

        $this->assertDatabaseMissing('tenants', ['id' => 'to-delete']);
    }

    public function test_destroy_returns_404_for_unknown_tenant(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->deleteJson('/admin/api/tenants/nonexistent')
             ->assertStatus(404);
    }

    // --- token ---

    public function test_token_returns_422_when_no_admin_user_in_tenant(): void
    {
        $tenant = Tenant::create(['id' => 'acme', 'name' => 'Acme']);

        // The seeder creates an admin user; delete all users so the 422 path is exercised.
        $tenant->run(function () {
            User::query()->delete();
        });

        $this->actingAs($this->admin, 'admin')
             ->postJson('/admin/api/tenants/acme/token')
             ->assertStatus(422)
             ->assertJsonStructure(['message']);
    }

    public function test_token_returns_token_for_tenant_with_admin_user(): void
    {
        // TenantDatabaseSeeder seeds an admin user automatically on Tenant::create()
        Tenant::create(['id' => 'acme', 'name' => 'Acme']);

        $this->actingAs($this->admin, 'admin')
             ->postJson('/admin/api/tenants/acme/token')
             ->assertStatus(200)
             ->assertJsonStructure(['token']);
    }

    public function test_token_returns_404_for_unknown_tenant(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->postJson('/admin/api/tenants/nonexistent/token')
             ->assertStatus(404);
    }

    // --- tenantStats ---

    public function test_tenant_stats_returns_correct_structure(): void
    {
        $tenant = Tenant::create(['id' => 'acme', 'name' => 'Acme']);

        // The seeder creates 1 admin user; delete all tenant data so counts are zero.
        $tenant->run(function () {
            User::query()->delete();
        });

        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/tenants/acme/stats')
             ->assertStatus(200)
             ->assertJson(['users' => 0, 'orders' => 0, 'shifts' => 0]);
    }

    public function test_tenant_stats_returns_404_for_unknown_tenant(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/tenants/nonexistent/stats')
             ->assertStatus(404);
    }
}
