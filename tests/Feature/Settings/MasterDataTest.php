<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Forwarder;
use App\Models\PalletType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataTest extends TestCase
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

    public function test_can_create_forwarder(): void
    {
        $this->asManager()->postJson('/api/settings/forwarders', ['name' => 'DHL'])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'DHL');
    }

    public function test_can_list_forwarders(): void
    {
        $this->tenant->run(fn () => Forwarder::create(['name' => 'UPS']));

        $this->asManager()->getJson('/api/settings/forwarders')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_forwarder(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Forwarder::create(['name' => 'Old'])->id;
        });

        $this->asManager()->putJson("/api/settings/forwarders/{$id}", ['name' => 'FedEx'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'FedEx');
    }

    public function test_can_delete_forwarder(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Forwarder::create(['name' => 'Temp'])->id;
        });

        $this->asManager()->deleteJson("/api/settings/forwarders/{$id}")->assertStatus(204);
    }

    public function test_can_create_pallet_type(): void
    {
        $this->asManager()->postJson('/api/settings/pallet-types', [
            'name'       => 'Euro Pallet',
            'is_mixable' => true,
            'color'      => '#FFFFFF',
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Euro Pallet')
          ->assertJsonPath('data.is_mixable', true);
    }

    public function test_can_list_pallet_types(): void
    {
        $this->tenant->run(fn () => PalletType::create(['name' => 'Half Pallet', 'is_mixable' => false]));

        $this->asManager()->getJson('/api/settings/pallet-types')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_pallet_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = PalletType::create(['name' => 'Old Pallet', 'is_mixable' => false])->id;
        });

        $this->asManager()->putJson("/api/settings/pallet-types/{$id}", [
            'name'       => 'New Pallet',
            'is_mixable' => true,
            'color'      => '#FF0000',
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'New Pallet')
          ->assertJsonPath('data.is_mixable', true);
    }

    public function test_can_delete_pallet_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = PalletType::create(['name' => 'Temp', 'is_mixable' => false])->id;
        });

        $this->asManager()->deleteJson("/api/settings/pallet-types/{$id}")->assertStatus(204);
    }
}
