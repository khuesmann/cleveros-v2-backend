<?php

namespace Tests\Feature\Orders;

use App\Models\Article;
use App\Models\ArticleName;
use App\Models\Central\Tenant;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\Order;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\Recipe;
use App\Models\RecipeArticle;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseColumn;
use App\Models\WarehouseItem;
use App\Models\WarehouseRow;
use App\Models\WarehouseSlot;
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

    public function test_needs_assessment_returns_correct_totals(): void
    {
        $this->tenant->run(function () {
            $baseType    = \App\Models\ArticleBaseType::create(['name' => 'Fruit']);
            $type        = \App\Models\ArticleType::create(['name' => 'Fresh', 'base_type_id' => $baseType->id]);
            $subType     = \App\Models\ArticleSubType::create(['name' => 'Raw', 'type_id' => $type->id]);
            $articleName = ArticleName::create(['name' => 'Apfel', 'weight_unit' => 'kg', 'sub_type_id' => $subType->id]);
            $supplier    = Supplier::create(['name' => 'Test Supplier']);
            $article     = Article::create([
                'article_number'  => 'ART-001',
                'article_name_id' => $articleName->id,
                'supplier_id'     => $supplier->id,
                'sub_type_id'     => $subType->id,
                'weight_unit'     => 'kg',
            ]);

            // Recipe with 2 kg of Apfel per unit
            $recipe = Recipe::create(['recipe_number' => 'R-APFEL', 'name' => 'Apfelpüree', 'unit_type' => 'kg']);
            RecipeArticle::create([
                'recipe_id'           => $recipe->id,
                'article_name_id'     => $articleName->id,
                'planned_amount_units'=> 2.0,
                'usage_type'          => 'fruit',
                'sort_number'         => 1,
            ]);
            $product = Product::create(['product_number' => 'P-APF', 'name' => 'Apfelpüree', 'recipe_id' => $recipe->id]);

            // Order 1: 100 units planned, 30 already in a shift → 70 remaining → needs 140 kg
            $order1 = Order::create([
                'order_number'           => 'ORD-N-001',
                'product_id'             => $product->id,
                'confirmed'              => true,
                'completion_date'        => now()->addDays(10)->toDateString(),
                'planned_quantity_units' => 100,
                'current_order_state'    => 2,
            ]);
            $shiftType  = \App\Models\ShiftType::where('code', 'early')->first();
            $shiftState = \App\Models\ShiftState::where('code', 'production')->first();
            \App\Models\ShiftItem::create([
                'order_id'               => $order1->id,
                'shift_type_id'          => $shiftType->id,
                'shift_state_id'         => $shiftState->id,
                'shift_date'             => now()->toDateString(),
                'planned_quantity_units' => 30,
            ]);

            // Order 2: 50 units planned, no shifts → 50 remaining → needs 100 kg
            Order::create([
                'order_number'           => 'ORD-N-002',
                'product_id'             => $product->id,
                'confirmed'              => true,
                'completion_date'        => now()->addDays(20)->toDateString(),
                'planned_quantity_units' => 50,
                'current_order_state'    => 1,
            ]);

            // Order 3: fully produced (state 3) — must be excluded
            Order::create([
                'order_number'           => 'ORD-N-003',
                'product_id'             => $product->id,
                'confirmed'              => true,
                'completion_date'        => now()->addDays(5)->toDateString(),
                'planned_quantity_units' => 10,
                'current_order_state'    => 3,
            ]);

            // Order 4: unconfirmed — must be excluded
            Order::create([
                'order_number'           => 'ORD-N-004',
                'product_id'             => $product->id,
                'confirmed'              => false,
                'completion_date'        => now()->addDays(5)->toDateString(),
                'planned_quantity_units' => 20,
                'current_order_state'    => 1,
            ]);

            // Order 5: completion_date outside range — must be excluded
            Order::create([
                'order_number'           => 'ORD-N-005',
                'product_id'             => $product->id,
                'confirmed'              => true,
                'completion_date'        => now()->addDays(60)->toDateString(),
                'planned_quantity_units' => 25,
                'current_order_state'    => 1,
            ]);

            // Warehouse stock: 80 kg of Apfel
            $status        = GoodsInStatus::firstOrCreate(['code' => 'received'], ['name' => 'Received']);
            $goodsIn       = GoodsIn::create(['delivery_date' => now()->toDateString(), 'status_id' => $status->id, 'supplier_id' => $supplier->id]);
            $goodsInArticle = GoodsInArticle::create([
                'goods_in_id'        => $goodsIn->id,
                'article_id'         => $article->id,
                'delivered_quantity' => 80,
                'amount_of_units'    => 1,
            ]);
            $warehouse = Warehouse::create(['slug' => 'main', 'name' => 'Main', 'sort_number' => 1]);
            $row       = WarehouseRow::create(['warehouse_id' => $warehouse->id, 'name' => 'R1', 'sort_number' => 1]);
            $col       = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C1', 'sort_number' => 1]);
            $slot      = WarehouseSlot::create(['warehouse_column_id' => $col->id, 'name' => 'S1']);
            WarehouseItem::create([
                'warehouse_slot_id' => $slot->id,
                'item_type'         => GoodsInArticle::class,
                'item_id'           => $goodsInArticle->id,
                'amount'            => 80,
            ]);
        });

        $from = now()->toDateString();
        $to   = now()->addDays(30)->toDateString();

        $response = $this->asManager()->getJson("/api/orders/needs?from={$from}&to={$to}");

        $response->assertStatus(200);

        // Total needed = 140 + 100 = 240 kg; in stock = 80; diff = -160
        $response->assertJsonPath('data.0.article_name', 'Apfel')
                 ->assertJsonPath('data.0.weight_unit', 'kg')
                 ->assertJsonPath('data.0.needed', 240.0)
                 ->assertJsonPath('data.0.in_stock', 80.0)
                 ->assertJsonPath('data.0.diff', -160.0)
                 ->assertJsonCount(2, 'data.0.orders')
                 ->assertJsonPath('meta.order_count', 2)
                 ->assertJsonPath('meta.shortfall_count', 1);
    }
}
