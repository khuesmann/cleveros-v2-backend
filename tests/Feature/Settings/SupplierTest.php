<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\LegalForm;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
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

    public function test_can_list_legal_forms(): void
    {
        $this->tenant->run(fn () => LegalForm::create(['name' => 'GmbH']));

        $this->asManager()->getJson('/api/settings/legal-forms')
            ->assertStatus(200)
            ->assertJsonStructure(['data']);
    }

    public function test_can_create_supplier(): void
    {
        $this->asManager()->postJson('/api/settings/suppliers', [
            'name'        => 'Fresh Foods GmbH',
            'order_email' => 'orders@freshfoods.de',
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Fresh Foods GmbH')
          ->assertJsonPath('data.order_email', 'orders@freshfoods.de');
    }

    public function test_can_create_supplier_with_legal_form(): void
    {
        $legalFormId = null;
        $this->tenant->run(function () use (&$legalFormId) {
            $legalFormId = LegalForm::create(['name' => 'GmbH'])->id;
        });

        $this->asManager()->postJson('/api/settings/suppliers', [
            'name'          => 'Organic Supply AG',
            'legal_form_id' => $legalFormId,
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Organic Supply AG')
          ->assertJsonPath('data.legal_form.name', 'GmbH');
    }

    public function test_can_list_suppliers(): void
    {
        $this->tenant->run(fn () => Supplier::create(['name' => 'Test Supplier']));

        $this->asManager()->getJson('/api/settings/suppliers')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_supplier(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Supplier::create(['name' => 'Old Name'])->id;
        });

        $this->asManager()->putJson("/api/settings/suppliers/{$id}", [
            'name' => 'New Name',
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'New Name');
    }

    public function test_can_delete_supplier(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Supplier::create(['name' => 'Temp'])->id;
        });

        $this->asManager()->deleteJson("/api/settings/suppliers/{$id}")->assertStatus(204);
    }
}
