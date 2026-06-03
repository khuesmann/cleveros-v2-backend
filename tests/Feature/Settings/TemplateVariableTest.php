<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\TemplateVariable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateVariableTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));

        // Also clean up tenant databases in /tmp when TENANT_DB_PATH is set
        if ($tenantPath = env('TENANT_DB_PATH')) {
            collect(glob($tenantPath . '/tenant*'))->each(fn ($path) => @unlink($path));
        }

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

    public function test_can_list_variables(): void
    {
        $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'company_name', 'value' => 'Musterfirma GmbH'])
        );

        $this->asManager()->getJson('/api/settings/template-variables')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links'])
            ->assertJsonPath('data.0.key', 'company_name')
            ->assertJsonPath('data.0.value', 'Musterfirma GmbH');
    }

    public function test_can_create_variable(): void
    {
        $this->asManager()->postJson('/api/settings/template-variables', [
            'key'   => 'phone',
            'value' => '+49 30 12345678',
        ])->assertStatus(201)
          ->assertJsonPath('data.key', 'phone')
          ->assertJsonPath('data.value', '+49 30 12345678');
    }

    public function test_key_must_be_slug(): void
    {
        $this->asManager()->postJson('/api/settings/template-variables', [
            'key'   => 'Invalid Key!',
            'value' => 'some value',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['key']);
    }

    public function test_key_must_be_unique(): void
    {
        $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'phone', 'value' => 'old'])
        );

        $this->asManager()->postJson('/api/settings/template-variables', [
            'key'   => 'phone',
            'value' => 'new',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['key']);
    }

    public function test_can_update_variable(): void
    {
        $id = $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'city', 'value' => 'Berlin'])->id
        );

        $this->asManager()->patchJson("/api/settings/template-variables/{$id}", [
            'key'   => 'city',
            'value' => 'Hamburg',
        ])->assertStatus(200)
          ->assertJsonPath('data.value', 'Hamburg');
    }

    public function test_update_allows_same_key_on_own_record(): void
    {
        $id = $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'street', 'value' => 'Musterstr. 1'])->id
        );

        $this->asManager()->patchJson("/api/settings/template-variables/{$id}", [
            'key'   => 'street',
            'value' => 'Neue Str. 5',
        ])->assertStatus(200)
          ->assertJsonPath('data.value', 'Neue Str. 5');
    }

    public function test_can_delete_variable(): void
    {
        $id = $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'zip_code', 'value' => '12345'])->id
        );

        $this->asManager()->deleteJson("/api/settings/template-variables/{$id}")
            ->assertStatus(204);

        $this->tenant->run(fn () =>
            $this->assertNull(TemplateVariable::find($id))
        );
    }

    public function test_resolve_replaces_known_variables(): void
    {
        $this->tenant->run(function () {
            TemplateVariable::create(['key' => 'company_name', 'value' => 'Musterfirma GmbH']);
            TemplateVariable::create(['key' => 'phone', 'value' => '+49 30 999888']);

            $result = TemplateVariable::resolve('Name: {{company_name}}, Tel.: {{phone}}');
            $this->assertSame('Name: Musterfirma GmbH, Tel.: +49 30 999888', $result);
        });
    }

    public function test_resolve_leaves_unknown_variables_intact(): void
    {
        $this->tenant->run(function () {
            $result = TemplateVariable::resolve('Hello {{unknown_key}}');
            $this->assertSame('Hello {{unknown_key}}', $result);
        });
    }

    public function test_resolve_returns_empty_string_unchanged(): void
    {
        $this->tenant->run(function () {
            $this->assertSame('', TemplateVariable::resolve(''));
        });
    }
}
