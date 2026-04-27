<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\HtSenderName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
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

    // ─── Customers ────────────────────────────────────────────────────────────

    public function test_can_create_customer(): void
    {
        $this->asManager()->postJson('/api/settings/customers', [
            'name'         => 'Acme Foods GmbH',
            'contact_name' => 'Max Mustermann',
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Acme Foods GmbH')
          ->assertJsonPath('data.contact_name', 'Max Mustermann');
    }

    public function test_can_list_customers(): void
    {
        $this->tenant->run(fn () => Customer::create(['name' => 'Test Customer']));

        $this->asManager()->getJson('/api/settings/customers')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_customer_with_addresses(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $customer = Customer::create(['name' => 'Show Me']);
            CustomerAddress::create(['customer_id' => $customer->id, 'city' => 'Berlin']);
            $id = $customer->id;
        });

        $this->asManager()->getJson("/api/settings/customers/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Show Me')
            ->assertJsonStructure(['data' => ['addresses', 'ht_sender_names']]);
    }

    public function test_can_update_customer(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Customer::create(['name' => 'Old Name'])->id;
        });

        $this->asManager()->putJson("/api/settings/customers/{$id}", [
            'name' => 'New Name',
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'New Name');
    }

    public function test_can_delete_customer(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Customer::create(['name' => 'Temp'])->id;
        });

        $this->asManager()->deleteJson("/api/settings/customers/{$id}")->assertStatus(204);
    }

    // ─── Customer Addresses ───────────────────────────────────────────────────

    public function test_can_create_customer_address(): void
    {
        $customerId = null;
        $this->tenant->run(function () use (&$customerId) {
            $customerId = Customer::create(['name' => 'Addr Test'])->id;
        });

        $this->asManager()->postJson('/api/settings/customer-addresses', [
            'customer_id' => $customerId,
            'name'        => 'Main Warehouse',
            'street'      => 'Industriestr. 1',
            'city'        => 'Hamburg',
            'postal_code' => '20095',
            'country'     => 'DE',
        ])->assertStatus(201)
          ->assertJsonPath('data.city', 'Hamburg')
          ->assertJsonPath('data.customer_id', $customerId);
    }

    public function test_can_list_customer_addresses(): void
    {
        $this->tenant->run(function () {
            $c = Customer::create(['name' => 'Addr List']);
            CustomerAddress::create(['customer_id' => $c->id, 'city' => 'Munich']);
        });

        $this->asManager()->getJson('/api/settings/customer-addresses')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_customer_address(): void
    {
        $id = null;
        $customerId = null;
        $this->tenant->run(function () use (&$id, &$customerId) {
            $c          = Customer::create(['name' => 'Upd Addr']);
            $customerId = $c->id;
            $id         = CustomerAddress::create(['customer_id' => $c->id, 'city' => 'Old City'])->id;
        });

        $this->asManager()->putJson("/api/settings/customer-addresses/{$id}", [
            'customer_id' => $customerId,
            'city'        => 'New City',
        ])->assertStatus(200)
          ->assertJsonPath('data.city', 'New City');
    }

    public function test_can_delete_customer_address(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $c  = Customer::create(['name' => 'Del Addr']);
            $id = CustomerAddress::create(['customer_id' => $c->id])->id;
        });

        $this->asManager()->deleteJson("/api/settings/customer-addresses/{$id}")->assertStatus(204);
    }

    // ─── HT Sender Names ─────────────────────────────────────────────────────

    public function test_can_create_ht_sender_name(): void
    {
        $customerId = null;
        $this->tenant->run(function () use (&$customerId) {
            $customerId = Customer::create(['name' => 'HT Test'])->id;
        });

        $this->asManager()->postJson('/api/settings/ht-sender-names', [
            'customer_id' => $customerId,
            'name'        => 'Acme Logistics GmbH',
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Acme Logistics GmbH');
    }

    public function test_can_list_ht_sender_names(): void
    {
        $this->tenant->run(function () {
            $c = Customer::create(['name' => 'HT List']);
            HtSenderName::create(['customer_id' => $c->id, 'name' => 'Sender A']);
        });

        $this->asManager()->getJson('/api/settings/ht-sender-names')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_delete_ht_sender_name(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $c  = Customer::create(['name' => 'HT Del']);
            $id = HtSenderName::create(['customer_id' => $c->id, 'name' => 'Del Sender'])->id;
        });

        $this->asManager()->deleteJson("/api/settings/ht-sender-names/{$id}")->assertStatus(204);
    }
}
