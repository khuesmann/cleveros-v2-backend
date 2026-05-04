<?php

namespace Tests\Feature\Shifts;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Order;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\RecipeArticle;
use App\Models\RecipeProduct;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftItemMixture;
use App\Models\ShiftItemFruit;
use App\Models\ShiftItemBrine;
use App\Models\ShiftItemPackaging;
use App\Models\ShiftItemSemiFinishedProductMixture;
use App\Models\ShiftEmployee;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\ShiftItemStoredProduct;
use App\Models\ShiftItemWeightControl;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseColumn;
use App\Models\WarehouseItem;
use App\Models\WarehouseRow;
use App\Models\WarehouseSlot;
use App\Models\PalletType;
use App\Models\WorkStep;
use App\Models\WorkStepType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftSubResourceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $shiftItemId;
    private int $articleNameId;
    private int $supplierId;
    private int $articleId;
    private int $employeeId;
    private int $workStepId;
    private int $productId;
    private int $recipeId;
    private int $palletTypeId;
    private int $slotId1;
    private int $slotId2;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($p) => @unlink($p));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'pro'], ['name' => 'Professional']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;

            $base    = ArticleBaseType::create(['name' => 'Fruit']);
            $type    = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $artName = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $supplier = Supplier::create(['name' => 'Supplier A']);
            $article  = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);

            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);

            $position = EmployeePosition::create(['name' => 'Baker', 'hourly_rate' => 1500]);
            $employee = Employee::create(['name' => 'John', 'shift_position_id' => $position->id]);

            $recipe  = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Mix', 'unit_type' => 'kg']);
            $product = Product::create(['product_number' => 'P-001', 'name' => 'Berry', 'recipe_id' => $recipe->id]);
            $order   = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id]);

            $shiftType  = ShiftType::firstOrCreate(['code' => 'early'],     ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90]);
            $shiftState = ShiftState::firstOrCreate(['code' => 'scheduled'],['name' => 'Scheduled']);
            $shiftItem  = ShiftItem::create([
                'order_id'       => $order->id,
                'shift_type_id'  => $shiftType->id,
                'shift_state_id' => $shiftState->id,
                'shift_date'     => '2026-05-01',
            ]);

            $this->shiftItemId   = $shiftItem->id;
            $this->articleNameId = $artName->id;
            $this->supplierId    = $supplier->id;
            $this->articleId     = $article->id;
            $this->employeeId    = $employee->id;
            $this->workStepId    = $workStep->id;
            $this->productId     = $product->id;
            $this->recipeId      = $recipe->id;

            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);
            $this->palletTypeId = $palletType->id;

            $warehouse = Warehouse::create(['name' => 'Main', 'slug' => 'main', 'sort_number' => 1, 'is_external' => false]);
            $row       = WarehouseRow::create(['warehouse_id' => $warehouse->id, 'name' => 'A', 'sort_number' => 1000]);
            $col1      = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C1', 'sort_number' => 1001]);
            $col2      = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C2', 'sort_number' => 1002]);
            $this->slotId1 = WarehouseSlot::create(['warehouse_column_id' => $col1->id, 'name' => 'A1', 'code' => 'A1'])->id;
            $this->slotId2 = WarehouseSlot::create(['warehouse_column_id' => $col2->id, 'name' => 'A2', 'code' => 'A2'])->id;
        });
    }

    private function asWorker(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    // --- Mixtures ---

    public function test_can_create_mixture_auto_populates_entries_from_recipe(): void
    {
        $this->tenant->run(function () {
            RecipeArticle::create([
                'recipe_id'            => $this->recipeId,
                'article_name_id'      => $this->articleNameId,
                'supplier_id'          => $this->supplierId,
                'usage_type'           => 'mixture',
                'sort_number'          => 0,
                'planned_amount_units' => 10.5,
            ]);
        });

        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/mixtures", [
            'amount' => 50.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 50.0)
          ->assertJsonCount(1, 'data.entries')
          ->assertJsonPath('data.entries.0.article_name_id', $this->articleNameId)
          ->assertJsonPath('data.entries.0.planned_amount_per_mixture', 10.5)
          ->assertJsonPath('data.entries.0.is_auto_generated', true);
    }

    public function test_can_create_mixture_with_no_recipe_articles(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/mixtures", [
            'amount' => 50.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 50.0)
          ->assertJsonCount(0, 'data.entries');
    }

    public function test_can_update_mixture_amount_only(): void
    {
        $mixtureId = $this->tenant->run(function () {
            $mixture = ShiftItemMixture::create([
                'shift_item_id' => $this->shiftItemId,
                'amount'        => 10.0,
            ]);
            \App\Models\ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mixture->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => null,
                'planned_amount_per_mixture' => 5.0,
                'is_auto_generated'          => true,
            ]);
            return $mixture->id;
        });

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/mixtures/{$mixtureId}", [
            'amount' => 75.0,
        ])->assertStatus(200)
          ->assertJsonPath('data.amount', 75.0)
          ->assertJsonCount(1, 'data.entries');
    }

    public function test_can_delete_mixture(): void
    {
        $mixtureId = $this->tenant->run(fn () => ShiftItemMixture::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 10.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/mixtures/{$mixtureId}")
            ->assertStatus(204);
    }

    // --- Fruits ---

    public function test_can_create_fruit_auto_populates_entries_from_recipe(): void
    {
        $this->tenant->run(function () {
            RecipeArticle::create([
                'recipe_id'            => $this->recipeId,
                'article_name_id'      => $this->articleNameId,
                'supplier_id'          => $this->supplierId,
                'usage_type'           => 'fruit',
                'sort_number'          => 0,
                'planned_amount_units' => 5.0,
            ]);
        });

        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/fruits", [
            'amount' => 30.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 30.0)
          ->assertJsonCount(1, 'data.entries')
          ->assertJsonPath('data.entries.0.article_name_id', $this->articleNameId)
          ->assertJsonPath('data.entries.0.planned_amount_per_mixture', 5.0)
          ->assertJsonPath('data.entries.0.is_auto_generated', true);
    }

    public function test_can_create_fruit_with_no_recipe_articles(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/fruits", [
            'amount' => 30.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 30.0)
          ->assertJsonCount(0, 'data.entries');
    }

    public function test_can_update_fruit_amount_only(): void
    {
        $fruitId = $this->tenant->run(function () {
            $fruit = ShiftItemFruit::create([
                'shift_item_id' => $this->shiftItemId,
                'amount'        => 10.0,
            ]);
            \App\Models\ShiftItemFruitEntry::create([
                'shift_item_fruit_id'        => $fruit->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => null,
                'planned_amount_per_mixture' => 5.0,
                'is_auto_generated'          => true,
            ]);
            return $fruit->id;
        });

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/fruits/{$fruitId}", [
            'amount' => 45.0,
        ])->assertStatus(200)
          ->assertJsonPath('data.amount', 45.0)
          ->assertJsonCount(1, 'data.entries');
    }

    public function test_can_delete_fruit(): void
    {
        $fruitId = $this->tenant->run(fn () => ShiftItemFruit::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 10.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/fruits/{$fruitId}")
            ->assertStatus(204);
    }

    // --- Brines ---

    public function test_can_create_brine(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/brines", [
            'article_name_id' => $this->articleNameId,
            'supplier_id'     => $this->supplierId,
            'amount'          => 8.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 8.0);
    }

    public function test_can_update_brine(): void
    {
        $brineId = $this->tenant->run(fn () => ShiftItemBrine::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
            'amount'         => 5.0,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/brines/{$brineId}", [
            'article_name_id' => $this->articleNameId,
            'amount'          => 9.0,
        ])->assertStatus(200)
          ->assertJsonPath('data.amount', 9.0);
    }

    public function test_can_delete_brine(): void
    {
        $brineId = $this->tenant->run(fn () => ShiftItemBrine::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
            'amount'         => 5.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/brines/{$brineId}")
            ->assertStatus(204);
    }

    // --- Packagings ---

    public function test_can_create_packaging(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/packagings", [
            'article_name_id' => $this->articleNameId,
            'supplier_id'     => $this->supplierId,
            'article_id'      => $this->articleId,
        ])->assertStatus(201)
          ->assertJsonPath('data.article_name_id', $this->articleNameId);
    }

    public function test_can_update_packaging(): void
    {
        $packId = $this->tenant->run(fn () => ShiftItemPackaging::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/packagings/{$packId}", [
            'article_name_id' => $this->articleNameId,
            'article_id'      => $this->articleId,
        ])->assertStatus(200)
          ->assertJsonPath('data.article_id', $this->articleId);
    }

    public function test_can_delete_packaging(): void
    {
        $packId = $this->tenant->run(fn () => ShiftItemPackaging::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/packagings/{$packId}")
            ->assertStatus(204);
    }

    // --- Employees ---

    public function test_can_create_employee_assignment(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/employees", [
            'employee_id'  => $this->employeeId,
            'work_step_id' => $this->workStepId,
            'start_time'   => '06:00',
            'end_time'     => '13:00',
            'break_minutes'=> 30,
        ])->assertStatus(201)
          ->assertJsonPath('data.employee_id', $this->employeeId);
    }

    public function test_can_update_employee_assignment(): void
    {
        $seId = $this->tenant->run(fn () => ShiftEmployee::create([
            'shift_item_id' => $this->shiftItemId,
            'employee_id'   => $this->employeeId,
            'work_step_id'  => $this->workStepId,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/employees/{$seId}", [
            'start_time'    => '07:00',
            'end_time'      => '14:00',
            'break_minutes' => 45,
        ])->assertStatus(200)
          ->assertJsonPath('data.break_minutes', 45);
    }

    public function test_can_delete_employee_assignment(): void
    {
        $seId = $this->tenant->run(fn () => ShiftEmployee::create([
            'shift_item_id' => $this->shiftItemId,
            'employee_id'   => $this->employeeId,
            'work_step_id'  => $this->workStepId,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/employees/{$seId}")
            ->assertStatus(204);
    }

    // --- Semi-Finished Mixtures ---

    public function test_can_create_semi_finished_mixture_auto_populates_from_recipe(): void
    {
        $this->tenant->run(function () {
            RecipeProduct::create([
                'recipe_id'            => $this->recipeId,
                'product_id'           => $this->productId,
                'planned_amount_units' => 40.0,
            ]);
        });

        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures", [
            'amount' => 40.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 40.0)
          ->assertJsonCount(1, 'data.entries')
          ->assertJsonPath('data.entries.0.product_id', $this->productId)
          ->assertJsonPath('data.entries.0.amount', 40.0);
    }

    public function test_can_create_semi_finished_mixture_with_no_recipe_products(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures", [
            'amount' => 40.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 40.0)
          ->assertJsonCount(0, 'data.entries');
    }

    public function test_can_update_semi_finished_mixture_amount_only(): void
    {
        $sfId = $this->tenant->run(function () {
            $sfMixture = \App\Models\ShiftItemSemiFinishedProductMixture::create([
                'shift_item_id' => $this->shiftItemId,
                'amount'        => 20.0,
            ]);
            \App\Models\ShiftItemSemiFinishedProductMixtureEntry::create([
                'shift_item_semi_finished_product_mixture_id' => $sfMixture->id,
                'product_id' => $this->productId,
                'amount'     => 20.0,
            ]);
            return $sfMixture->id;
        });

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures/{$sfId}", [
            'amount' => 35.0,
        ])->assertStatus(200)
          ->assertJsonPath('data.amount', 35.0)
          ->assertJsonCount(1, 'data.entries')
          ->assertJsonPath('data.entries.0.amount', 20.0);
    }

    public function test_can_delete_semi_finished_mixture(): void
    {
        $sfId = $this->tenant->run(fn () => ShiftItemSemiFinishedProductMixture::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 10.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures/{$sfId}")
            ->assertStatus(204);
    }

    // --- Stored Products ---

    public function test_can_create_stored_product(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products", [
            'units'               => 100,
            'kg_per_unit'         => 0.5,
            'products_per_pallet' => 20,
            'pallets'             => 5,
            'pallet_type_id'      => $this->palletTypeId,
        ])->assertStatus(201)
          ->assertJsonPath('data.units', 100)
          ->assertJsonPath('data.pallets', 5)
          ->assertJsonPath('data.warehoused', false)
          ->assertJsonPath('data.pallet_type', 'Euro');

        $this->tenant->run(fn () =>
            $this->assertDatabaseHas('shift_item_stored_products', [
                'shift_item_id' => $this->shiftItemId,
                'units'         => 100,
                'pallets'       => 5,
            ])
        );
    }

    public function test_stored_product_requires_valid_pallet_type(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products", [
            'units'               => 100,
            'kg_per_unit'         => 0.5,
            'products_per_pallet' => 20,
            'pallets'             => 5,
            'pallet_type_id'      => 9999,
        ])->assertStatus(422);
    }

    public function test_can_update_stored_product(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 50,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 10,
            'pallets'             => 5,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}", [
            'units'               => 80,
            'kg_per_unit'         => 0.75,
            'products_per_pallet' => 20,
            'pallets'             => 4,
            'pallet_type_id'      => $this->palletTypeId,
        ])->assertStatus(200)
          ->assertJsonPath('data.units', 80)
          ->assertJsonPath('data.pallets', 4);

        $this->tenant->run(fn () =>
            $this->assertDatabaseHas('shift_item_stored_products', [
                'id'     => $spId,
                'units'  => 80,
                'pallets' => 4,
            ])
        );
    }

    public function test_cannot_update_warehoused_stored_product(): void
    {
        [$spId] = $this->tenant->run(function () {
            $sp = ShiftItemStoredProduct::create([
                'shift_item_id'       => $this->shiftItemId,
                'units'               => 20,
                'kg_per_unit'         => 1.0,
                'products_per_pallet' => 10,
                'pallets'             => 1,
                'pallet_type_id'      => $this->palletTypeId,
            ]);
            WarehouseItem::create([
                'warehouse_slot_id' => $this->slotId1,
                'item_type'         => ShiftItemStoredProduct::class,
                'item_id'           => $sp->id,
                'amount'            => $sp->products_per_pallet,
            ]);
            return [$sp->id];
        });

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}", [
            'units'               => 30,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 10,
            'pallets'             => 1,
            'pallet_type_id'      => $this->palletTypeId,
        ])->assertStatus(422);
    }

    public function test_can_delete_stored_product(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 20,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 10,
            'pallets'             => 1,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}")
            ->assertStatus(204);

        $this->tenant->run(fn () =>
            $this->assertDatabaseMissing('shift_item_stored_products', ['id' => $spId])
        );
    }

    public function test_cannot_delete_warehoused_stored_product(): void
    {
        [$spId] = $this->tenant->run(function () {
            $sp = ShiftItemStoredProduct::create([
                'shift_item_id'       => $this->shiftItemId,
                'units'               => 20,
                'kg_per_unit'         => 1.0,
                'products_per_pallet' => 10,
                'pallets'             => 1,
                'pallet_type_id'      => $this->palletTypeId,
            ]);
            WarehouseItem::create([
                'warehouse_slot_id' => $this->slotId1,
                'item_type'         => ShiftItemStoredProduct::class,
                'item_id'           => $sp->id,
                'amount'            => $sp->products_per_pallet,
            ]);
            return [$sp->id];
        });

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}")
            ->assertStatus(422);
    }

    public function test_can_assign_slots(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 40,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 20,
            'pallets'             => 2,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}/assign-slots", [
            'slots' => [$this->slotId1, $this->slotId2],
        ])->assertStatus(200)
          ->assertJsonPath('data.warehoused', true)
          ->assertJsonCount(2, 'data.warehouse_slots');

        $this->tenant->run(fn () =>
            $this->assertDatabaseCount('warehouse_items', 2)
        );
    }

    public function test_assign_slots_rejects_wrong_count(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 40,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 20,
            'pallets'             => 2,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}/assign-slots", [
            'slots' => [$this->slotId1],
        ])->assertStatus(422);

        $this->tenant->run(fn () =>
            $this->assertDatabaseCount('warehouse_items', 0)
        );
    }

    public function test_shift_detail_includes_stored_products(): void
    {
        $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 100,
            'kg_per_unit'         => 0.5,
            'products_per_pallet' => 20,
            'pallets'             => 5,
            'pallet_type_id'      => $this->palletTypeId,
        ]));

        $this->asWorker()->getJson("/api/shifts/{$this->shiftItemId}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.stored_products')
            ->assertJsonPath('data.stored_products.0.units', 100)
            ->assertJsonPath('data.stored_products.0.warehoused', false)
            ->assertJsonPath('data.stored_products.0.kg_per_unit', 0.5)
            ->assertJsonPath('data.stored_products.0.products_per_pallet', 20);
    }

    public function test_shallow_get_stored_product_returns_correct_shape(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 30,
            'kg_per_unit'         => 1.5,
            'products_per_pallet' => 10,
            'pallets'             => 3,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->getJson("/api/shifts/stored-products/{$spId}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'shift_item_id', 'pallets', 'pallet_type', 'product_name']])
            ->assertJsonPath('data.id', $spId)
            ->assertJsonPath('data.shift_item_id', $this->shiftItemId)
            ->assertJsonPath('data.pallets', 3)
            ->assertJsonPath('data.pallet_type', 'Euro');
    }

    public function test_shallow_get_stored_product_returns_404_for_unknown_id(): void
    {
        $this->asWorker()->getJson('/api/shifts/stored-products/9999999')
            ->assertStatus(404);
    }

    // --- Weight Controls ---

    public function test_can_create_weight_control(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/weight-controls", [
            'type' => 'fruits',
            'kg'   => 12.5,
        ])->assertStatus(201)
          ->assertJsonPath('data.type', 'fruits')
          ->assertJsonPath('data.kg', 12.5);

        $this->tenant->run(fn () =>
            $this->assertDatabaseHas('shift_item_weight_controls', [
                'shift_item_id' => $this->shiftItemId,
                'type'          => 'fruits',
            ])
        );
    }

    public function test_weight_control_requires_valid_type(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/weight-controls", [
            'type' => 'invalid',
            'kg'   => 10.0,
        ])->assertStatus(422);
    }

    public function test_can_update_weight_control(): void
    {
        $wcId = $this->tenant->run(fn () => ShiftItemWeightControl::create([
            'shift_item_id' => $this->shiftItemId,
            'type'          => 'mixtures',
            'kg'            => 5.0,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/weight-controls/{$wcId}", [
            'type' => 'mixtures',
            'kg'   => 8.75,
        ])->assertStatus(200)
          ->assertJsonPath('data.kg', 8.75);

        $this->tenant->run(fn () =>
            $this->assertDatabaseHas('shift_item_weight_controls', ['id' => $wcId, 'kg' => 8.75])
        );
    }

    public function test_can_delete_weight_control(): void
    {
        $wcId = $this->tenant->run(fn () => ShiftItemWeightControl::create([
            'shift_item_id' => $this->shiftItemId,
            'type'          => 'fruits',
            'kg'            => 3.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/weight-controls/{$wcId}")
            ->assertStatus(204);

        $this->tenant->run(fn () =>
            $this->assertDatabaseMissing('shift_item_weight_controls', ['id' => $wcId])
        );
    }

    public function test_shift_detail_includes_weight_controls(): void
    {
        $this->tenant->run(function () {
            ShiftItemWeightControl::create(['shift_item_id' => $this->shiftItemId, 'type' => 'fruits',   'kg' => 10.0]);
            ShiftItemWeightControl::create(['shift_item_id' => $this->shiftItemId, 'type' => 'mixtures', 'kg' => 20.5]);
        });

        $this->asWorker()->getJson("/api/shifts/{$this->shiftItemId}")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.weight_controls')
            ->assertJsonPath('data.weight_controls.0.type', 'fruits')
            ->assertJsonPath('data.weight_controls.0.kg', 10.0)
            ->assertJsonPath('data.weight_controls.1.type', 'mixtures')
            ->assertJsonPath('data.weight_controls.1.kg', 20.5);
    }
}
