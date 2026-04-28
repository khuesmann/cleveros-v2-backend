<?php

namespace Tests\Feature\Orders;

use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $productId;
    private int $lineId;
    private int $palletTypeId;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($p) => @unlink($p));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;

            $recipe     = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Berry Mix', 'unit_type' => 'kg']);
            $line       = ProductionLine::create(['name' => 'Line A']);
            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);
            $product    = Product::create(['product_number' => 'P-001', 'name' => 'Berry Puree', 'recipe_id' => $recipe->id]);

            ShiftType::firstOrCreate(['code' => 'early'],      ['name' => 'Early',        'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90]);
            ShiftState::firstOrCreate(['code' => 'scheduled'], ['name' => 'Scheduled']);
            ShiftState::firstOrCreate(['code' => 'production'],['name' => 'In Production']);
            ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

            $this->productId    = $product->id;
            $this->lineId       = $line->id;
            $this->palletTypeId = $palletType->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function makeOrder(array $overrides = []): int
    {
        return $this->tenant->run(fn () => Order::create(array_merge([
            'order_number' => 'ORD-' . uniqid(),
            'product_id'   => $this->productId,
            'sort_number'  => 0,
        ], $overrides))->id);
    }

    public function test_can_create_order(): void
    {
        $this->asManager()->postJson('/api/orders', [
            'order_number'           => 'ORD-001',
            'product_id'             => $this->productId,
            'production_line_id'     => $this->lineId,
            'pallet_type_id'         => $this->palletTypeId,
            'planned_quantity_units' => 500,
            'planned_quantity_kg'    => 750.0,
            'completion_date'        => '2026-05-10',
            'customer_order_number'  => 'CUST-001',
            'sort_number'            => 1,
        ])->assertStatus(201)
          ->assertJsonPath('data.order_number', 'ORD-001')
          ->assertJsonPath('data.confirmed', false)
          ->assertJsonPath('data.current_order_state', 1);
    }

    public function test_can_list_orders(): void
    {
        $this->makeOrder();

        $this->asManager()->getJson('/api/orders')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_order_with_relations(): void
    {
        $id = $this->makeOrder();

        $this->asManager()->getJson("/api/orders/{$id}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'product', 'shift_items']]);
    }

    public function test_can_update_order(): void
    {
        $id = $this->makeOrder(['order_number' => 'ORD-UPD', 'sort_number' => 0]);

        $this->asManager()->patchJson("/api/orders/{$id}", [
            'order_number'           => 'ORD-UPD',
            'production_line_id'     => $this->lineId,
            'planned_quantity_units' => 100,
            'planned_quantity_kg'    => 150.0,
            'sort_number'            => 2,
        ])->assertStatus(200)
          ->assertJsonPath('data.sort_number', 2);
    }

    public function test_can_delete_order_without_shifts(): void
    {
        $id = $this->makeOrder();

        $this->asManager()->deleteJson("/api/orders/{$id}")
            ->assertStatus(204);
    }

    public function test_cannot_delete_order_with_shifts(): void
    {
        $id = $this->makeOrder(['order_number' => 'ORD-SHIFTS']);

        $this->tenant->run(function () use ($id) {
            $shiftType  = ShiftType::where('code', 'early')->first();
            $shiftState = ShiftState::where('code', 'scheduled')->first();
            ShiftItem::create([
                'order_id'       => $id,
                'shift_type_id'  => $shiftType->id,
                'shift_state_id' => $shiftState->id,
                'shift_date'     => '2026-05-01',
            ]);
        });

        $this->asManager()->deleteJson("/api/orders/{$id}")
            ->assertStatus(422);
    }

    public function test_can_toggle_confirm_order(): void
    {
        $id = $this->makeOrder();

        $this->asManager()->postJson("/api/orders/{$id}/confirm")
            ->assertStatus(200)
            ->assertJsonPath('data.confirmed', true);

        $this->asManager()->postJson("/api/orders/{$id}/confirm")
            ->assertStatus(200)
            ->assertJsonPath('data.confirmed', false);
    }
}
