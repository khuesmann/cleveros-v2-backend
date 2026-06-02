<?php

namespace Tests\Feature\GoodsOut;

use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\GoodsOut;
use App\Models\GoodsOutStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsOutTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $customerAddressId;
    private int $openStatusId;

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

            $customer   = Customer::create(['name' => 'Test Customer']);
            $address    = CustomerAddress::create(['customer_id' => $customer->id, 'city' => 'Berlin']);
            $openStatus = GoodsOutStatus::firstOrCreate(['code' => 'open'],      ['name' => 'Open']);
            GoodsOutStatus::firstOrCreate(['code' => 'packed'],    ['name' => 'Packed']);
            GoodsOutStatus::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

            $this->customerAddressId = $address->id;
            $this->openStatusId      = $openStatus->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_can_create_goods_out(): void
    {
        $this->asManager()->postJson('/api/goods-out', [
            'customer_address_id'   => $this->customerAddressId,
            'collection_at'         => '2026-05-10 08:00:00',
            'customer_order_number' => 'ORD-2026-001',
        ])->assertStatus(201)
          ->assertJsonPath('data.status.code', 'open')
          ->assertJsonPath('data.customer_order_number', 'ORD-2026-001');
    }

    public function test_can_list_goods_outs(): void
    {
        $this->tenant->run(function () {
            GoodsOut::create([
                'customer_address_id' => $this->customerAddressId,
                'goods_out_status_id' => $this->openStatusId,
            ]);
        });

        $this->asManager()->getJson('/api/goods-out')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_goods_out(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsOut::create([
                'customer_address_id' => $this->customerAddressId,
                'goods_out_status_id' => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->getJson("/api/goods-out/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $id)
            ->assertJsonStructure(['data' => ['status', 'customer_address', 'logs']]);
    }

    public function test_can_update_goods_out(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsOut::create([
                'customer_address_id' => $this->customerAddressId,
                'goods_out_status_id' => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->patchJson("/api/goods-out/{$id}", [
            'delivery_slip' => 'SLIP-99',
        ])->assertStatus(200)
          ->assertJsonPath('data.delivery_slip', 'SLIP-99');
    }

    public function test_can_delete_goods_out(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsOut::create([
                'customer_address_id' => $this->customerAddressId,
                'goods_out_status_id' => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->deleteJson("/api/goods-out/{$id}")->assertStatus(204);
    }

    public function test_can_advance_status_to_packed(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsOut::create([
                'customer_address_id' => $this->customerAddressId,
                'goods_out_status_id' => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->postJson("/api/goods-out/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.status.code', 'packed');
    }

    public function test_goods_out_stores_delivery_note_template(): void
    {
        $templateId = null;
        $this->tenant->run(function () use (&$templateId) {
            $templateId = \App\Models\DeliveryNoteTemplate::create([
                'name'       => 'Test Template',
                'is_default' => true,
            ])->id;
        });

        $this->asManager()->postJson('/api/goods-out', [
            'customer_address_id'       => $this->customerAddressId,
            'delivery_note_template_id' => $templateId,
        ])->assertStatus(201)
          ->assertJsonPath('data.delivery_note_template_id', $templateId);
    }
}
