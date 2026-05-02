<?php

namespace Tests\Feature\Shifts;

use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftItemTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $orderId;
    private int $shiftTypeId;
    private int $scheduledStateId;
    private int $productionStateId;
    private int $proveStateId;
    private int $completedStateId;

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

            $recipe  = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Mix', 'unit_type' => 'kg']);
            $product = Product::create(['product_number' => 'P-001', 'name' => 'Berry', 'recipe_id' => $recipe->id]);
            $order   = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id]);

            $shiftType       = ShiftType::firstOrCreate(['code' => 'early'],      ['name' => 'Early',        'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90]);
            $scheduledState  = ShiftState::firstOrCreate(['code' => 'scheduled'], ['name' => 'Scheduled']);
            $productionState = ShiftState::firstOrCreate(['code' => 'production'],['name' => 'In Production']);
            $proveState      = ShiftState::firstOrCreate(['code' => 'prove'],     ['name' => 'Prove']);
            $completedState  = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

            $this->orderId          = $order->id;
            $this->shiftTypeId      = $shiftType->id;
            $this->scheduledStateId = $scheduledState->id;
            $this->productionStateId= $productionState->id;
            $this->proveStateId     = $proveState->id;
            $this->completedStateId = $completedState->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function makeShift(array $overrides = []): int
    {
        return $this->tenant->run(fn () => ShiftItem::create(array_merge([
            'order_id'       => $this->orderId,
            'shift_type_id'  => $this->shiftTypeId,
            'shift_state_id' => $this->scheduledStateId,
            'shift_date'     => '2026-05-01',
        ], $overrides))->id);
    }

    public function test_can_create_shift_with_scheduled_state(): void
    {
        $this->asManager()->postJson('/api/shifts', [
            'order_id'              => $this->orderId,
            'shift_type_id'         => $this->shiftTypeId,
            'shift_date'            => '2026-05-01',
            'planned_quantity_units'=> 100,
            'planned_quantity_kg'   => 150.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.shift_state.code', 'scheduled');
    }

    public function test_can_list_shifts(): void
    {
        $this->makeShift();

        $this->asManager()->getJson('/api/shifts')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_shift(): void
    {
        $id = $this->makeShift();

        $this->asManager()->getJson("/api/shifts/{$id}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'order', 'shift_type', 'shift_state']]);
    }

    public function test_can_update_shift(): void
    {
        $id = $this->makeShift();

        $this->asManager()->patchJson("/api/shifts/{$id}", [
            'shift_date' => '2026-05-02',
            'charge'     => 'CH-001',
            'amount'     => 120.5,
            'waste_mixture' => 2.0,
        ])->assertStatus(200)
          ->assertJsonPath('data.charge', 'CH-001');
    }

    public function test_can_delete_shift(): void
    {
        $id = $this->makeShift();

        $this->asManager()->deleteJson("/api/shifts/{$id}")
            ->assertStatus(204);
    }

    public function test_advance_scheduled_to_production(): void
    {
        $id = $this->makeShift();

        $this->asManager()->postJson("/api/shifts/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.shift_state.code', 'production');
    }

    public function test_advance_production_to_prove(): void
    {
        $id = $this->makeShift(['shift_state_id' => $this->productionStateId]);

        $this->asManager()->postJson("/api/shifts/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.shift_state.code', 'prove');
    }

    public function test_advance_prove_to_completed(): void
    {
        $id = $this->makeShift(['shift_state_id' => $this->proveStateId]);

        $this->asManager()->postJson("/api/shifts/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.shift_state.code', 'completed');
    }

    public function test_advance_to_production_sets_order_state_to_2(): void
    {
        $id = $this->makeShift();

        $this->asManager()->postJson("/api/shifts/{$id}/advance");

        $orderState = $this->tenant->run(fn () => Order::find($this->orderId)->current_order_state);
        $this->assertEquals(2, $orderState);
    }

    public function test_all_shifts_completed_sets_order_state_to_3(): void
    {
        $id = $this->makeShift(['shift_state_id' => $this->proveStateId]);

        $this->asManager()->postJson("/api/shifts/{$id}/advance");

        $orderState = $this->tenant->run(fn () => Order::find($this->orderId)->current_order_state);
        $this->assertEquals(3, $orderState);
    }

    public function test_can_list_shift_types(): void
    {
        $this->asManager()->getJson('/api/shifts/types')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => [['id', 'code', 'name', 'start_time', 'end_time', 'break_minutes']]]);
    }

    public function test_store_accepts_amount_and_mhd(): void
    {
        $this->asManager()->postJson('/api/shifts', [
            'order_id'     => $this->orderId,
            'shift_type_id'=> $this->shiftTypeId,
            'shift_date'   => '2026-05-05',
            'amount'       => 75.0,
            'mhd'          => '2026-05-20',
            'charge'       => '19/1-1/2026',
            'planned_quantity_kg' => 450.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 75.0)
          ->assertJsonPath('data.mhd', '2026-05-20');
    }
}
