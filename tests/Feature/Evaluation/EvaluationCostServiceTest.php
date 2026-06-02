<?php

namespace Tests\Feature\Evaluation;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticlePrice;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Order;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\ShiftEmployee;
use App\Models\ShiftItem;
use App\Models\ShiftItemBrine;
use App\Models\ShiftItemFruit;
use App\Models\ShiftItemFruitEntry;
use App\Models\ShiftItemMixture;
use App\Models\ShiftItemMixtureEntry;
use App\Models\ShiftItemPackaging;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\Supplier;
use App\Models\WorkStep;
use App\Models\WorkStepType;
use App\Services\EvaluationCostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EvaluationCostServiceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private EvaluationCostService $service;

    // IDs shared across helpers
    private int $articleNameId;
    private int $supplierId;
    private int $articleId;
    private int $productId;
    private int $orderId;
    private int $shiftTypeId;
    private int $shiftStateId;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($p) => @unlink($p));

        $this->service = new EvaluationCostService();

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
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

            $recipe  = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Mix', 'unit_type' => 'kg']);
            $product = Product::create(['product_number' => 'P-001', 'name' => 'Berry Jam', 'recipe_id' => $recipe->id]);
            $order   = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id]);

            $shiftType  = ShiftType::firstOrCreate(['code' => 'early'], ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '14:00', 'break_minutes' => 30]);
            $shiftState = ShiftState::firstOrCreate(['code' => 'scheduled'], ['name' => 'Scheduled']);

            $this->articleNameId = $artName->id;
            $this->supplierId    = $supplier->id;
            $this->articleId     = $article->id;
            $this->productId     = $product->id;
            $this->orderId       = $order->id;
            $this->shiftTypeId   = $shiftType->id;
            $this->shiftStateId  = $shiftState->id;
        });
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function makeShift(array $overrides = []): ShiftItem
    {
        return ShiftItem::create(array_merge([
            'order_id'       => $this->orderId,
            'shift_type_id'  => $this->shiftTypeId,
            'shift_state_id' => $this->shiftStateId,
            'shift_date'     => '2026-05-01',
        ], $overrides));
    }

    private function runService(array $shiftIds): \Illuminate\Support\Collection
    {
        $shifts = ShiftItem::with([
            'order.product',
            'shiftType',
            'mixtures.entries',
            'fruits.entries',
            'brines',
            'packagings',
            'employees.employee.position',
        ])->whereIn('id', $shiftIds)->get();

        return $this->service->computeShiftCosts($shifts);
    }

    // -----------------------------------------------------------------------
    // Ingredient cost — mixture entries
    // -----------------------------------------------------------------------

    public function test_ingredient_cost_from_mixture_entries(): void
    {
        $this->tenant->run(function () {
            // Price: 2000 cents/kg
            ArticlePrice::create([
                'article_id'    => $this->articleId,
                'price_in_cent' => 2000,
                'valid_from'    => '2026-01-01',
            ]);

            $shift   = $this->makeShift();
            $mixture = ShiftItemMixture::create(['shift_item_id' => $shift->id, 'amount' => 50]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mixture->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 500, // 500 g = 0.5 kg → 0.5 * 2000 = 1000 cents
                'is_auto_generated'          => false,
            ]);

            $result = $this->runService([$shift->id]);

            $this->assertCount(1, $result);
            $this->assertEquals(1000, $result[0]['ingredient_cost']);
            $this->assertEquals(0,    $result[0]['labor_cost']);
            $this->assertEquals(0,    $result[0]['packaging_cost']);
            $this->assertEquals(1000, $result[0]['total_cost']);
        });
    }

    public function test_ingredient_cost_sums_across_multiple_mixtures(): void
    {
        $this->tenant->run(function () {
            ArticlePrice::create([
                'article_id'    => $this->articleId,
                'price_in_cent' => 1000, // 1000 cents/kg
                'valid_from'    => '2026-01-01',
            ]);

            $shift = $this->makeShift();

            // First mixture: 1000 g → 1000 cents
            $m1 = ShiftItemMixture::create(['shift_item_id' => $shift->id, 'amount' => 10]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $m1->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 1000,
                'is_auto_generated'          => false,
            ]);

            // Second mixture: 2000 g → 2000 cents
            $m2 = ShiftItemMixture::create(['shift_item_id' => $shift->id, 'amount' => 20]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $m2->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 2000,
                'is_auto_generated'          => false,
            ]);

            $result = $this->runService([$shift->id]);

            $this->assertEquals(3000, $result[0]['ingredient_cost']);
        });
    }

    public function test_ingredient_cost_from_fruit_entries(): void
    {
        $this->tenant->run(function () {
            ArticlePrice::create([
                'article_id'    => $this->articleId,
                'price_in_cent' => 4000, // 4000 cents/kg
                'valid_from'    => '2026-01-01',
            ]);

            $shift = $this->makeShift();
            $fruit = ShiftItemFruit::create(['shift_item_id' => $shift->id, 'amount' => 30]);
            ShiftItemFruitEntry::create([
                'shift_item_fruit_id'        => $fruit->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 250, // 250 g = 0.25 kg → 0.25 * 4000 = 1000 cents
                'is_auto_generated'          => false,
            ]);

            $result = $this->runService([$shift->id]);

            $this->assertEquals(1000, $result[0]['ingredient_cost']);
        });
    }

    public function test_ingredient_cost_from_brine(): void
    {
        $this->tenant->run(function () {
            ArticlePrice::create([
                'article_id'    => $this->articleId,
                'price_in_cent' => 500, // 500 cents/kg
                'valid_from'    => '2026-01-01',
            ]);

            $shift = $this->makeShift();
            ShiftItemBrine::create([
                'shift_item_id'  => $shift->id,
                'article_name_id'=> $this->articleNameId,
                'supplier_id'    => $this->supplierId,
                'amount'         => 2000, // 2000 g = 2 kg → 2 * 500 = 1000 cents
            ]);

            $result = $this->runService([$shift->id]);

            $this->assertEquals(1000, $result[0]['ingredient_cost']);
        });
    }

    // -----------------------------------------------------------------------
    // Missing article / missing price
    // -----------------------------------------------------------------------

    public function test_missing_article_returns_zero_cost(): void
    {
        $this->tenant->run(function () {
            // A second supplier that has no article record for our article_name_id.
            $otherSupplier = Supplier::create(['name' => 'Supplier B']);

            $shift   = $this->makeShift();
            $mixture = ShiftItemMixture::create(['shift_item_id' => $shift->id, 'amount' => 10]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mixture->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $otherSupplier->id, // valid ID but no Article row exists
                'planned_amount_per_mixture' => 500,
                'is_auto_generated'          => false,
            ]);

            $result = $this->runService([$shift->id]);

            // Article lookup will fail → cost = 0 (not an error)
            $this->assertEquals(0, $result[0]['ingredient_cost']);
        });
    }

    public function test_missing_price_returns_zero_cost(): void
    {
        $this->tenant->run(function () {
            // No ArticlePrice created
            $shift   = $this->makeShift();
            $mixture = ShiftItemMixture::create(['shift_item_id' => $shift->id, 'amount' => 10]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mixture->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 500,
                'is_auto_generated'          => false,
            ]);

            $result = $this->runService([$shift->id]);

            $this->assertEquals(0, $result[0]['ingredient_cost']);
        });
    }

    public function test_price_lookup_uses_most_recent_valid_from_on_or_before_shift_date(): void
    {
        $this->tenant->run(function () {
            // Older price: 1000 cents/kg
            ArticlePrice::create(['article_id' => $this->articleId, 'price_in_cent' => 1000, 'valid_from' => '2026-01-01']);
            // Newer price: 2000 cents/kg (still before shift date of 2026-05-01)
            ArticlePrice::create(['article_id' => $this->articleId, 'price_in_cent' => 2000, 'valid_from' => '2026-04-01']);
            // Future price (must be ignored): 9999 cents/kg
            ArticlePrice::create(['article_id' => $this->articleId, 'price_in_cent' => 9999, 'valid_from' => '2026-06-01']);

            $shift   = $this->makeShift(['shift_date' => '2026-05-01']);
            $mixture = ShiftItemMixture::create(['shift_item_id' => $shift->id, 'amount' => 10]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mixture->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 1000, // 1 kg → should use 2000 cents
                'is_auto_generated'          => false,
            ]);

            $result = $this->runService([$shift->id]);

            $this->assertEquals(2000, $result[0]['ingredient_cost']);
        });
    }

    // -----------------------------------------------------------------------
    // Labor cost
    // -----------------------------------------------------------------------

    public function test_labor_cost_computed_from_start_end_and_break(): void
    {
        $this->tenant->run(function () {
            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);
            $position = EmployeePosition::create(['name' => 'Baker', 'hourly_rate' => 1800]); // 18 €/h in cents
            $employee = Employee::create(['name' => 'Alice', 'shift_position_id' => $position->id]);

            $shift = $this->makeShift();
            ShiftEmployee::create([
                'shift_item_id' => $shift->id,
                'employee_id'   => $employee->id,
                'work_step_id'  => $workStep->id,
                'start_time'    => '06:00',
                'end_time'      => '14:00', // 8 h total
                'break_minutes' => 30,       // → 7.5 h worked
            ]);

            // 7.5 h * 1800 = 13500 cents
            $result = $this->runService([$shift->id]);

            $this->assertEquals(13500, $result[0]['labor_cost']);
            $this->assertEquals(0,     $result[0]['ingredient_cost']);
        });
    }

    public function test_labor_cost_sums_multiple_employees(): void
    {
        $this->tenant->run(function () {
            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);

            $pos1 = EmployeePosition::create(['name' => 'Junior', 'hourly_rate' => 1200]);
            $pos2 = EmployeePosition::create(['name' => 'Senior', 'hourly_rate' => 2400]);
            $emp1 = Employee::create(['name' => 'Bob',   'shift_position_id' => $pos1->id]);
            $emp2 = Employee::create(['name' => 'Carol', 'shift_position_id' => $pos2->id]);

            $shift = $this->makeShift();

            // emp1: 6h with 0 break → 6 * 1200 = 7200
            ShiftEmployee::create([
                'shift_item_id' => $shift->id,
                'employee_id'   => $emp1->id,
                'work_step_id'  => $workStep->id,
                'start_time'    => '06:00',
                'end_time'      => '12:00',
                'break_minutes' => 0,
            ]);

            // emp2: 08:00-12:00 = 4h, 0 break → 4h * 2400 = 9600
            ShiftEmployee::create([
                'shift_item_id' => $shift->id,
                'employee_id'   => $emp2->id,
                'work_step_id'  => $workStep->id,
                'start_time'    => '08:00',
                'end_time'      => '12:00',
                'break_minutes' => 0,
            ]);

            $result = $this->runService([$shift->id]);

            // emp1: 6h * 1200 = 7200, emp2: 4h * 2400 = 9600 → total 16800
            $this->assertEquals(7200 + 9600, $result[0]['labor_cost']);
        });
    }

    public function test_employee_with_no_times_falls_back_to_shift_type_times(): void
    {
        $this->tenant->run(function () {
            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);
            $position = EmployeePosition::create(['name' => 'Baker', 'hourly_rate' => 1800]);
            $employee = Employee::create(['name' => 'Dave', 'shift_position_id' => $position->id]);

            $shift = $this->makeShift();
            ShiftEmployee::create([
                'shift_item_id' => $shift->id,
                'employee_id'   => $employee->id,
                'work_step_id'  => $workStep->id,
                'start_time'    => null,
                'end_time'      => null,
                'break_minutes' => 0,
            ]);

            $result = $this->runService([$shift->id]);

            // Falls back to seeded shift type times: 06:00-13:00 (7h) minus 90 min break = 5.5h * 1800 = 9900
            $this->assertEquals(9900, $result[0]['labor_cost']);
        });
    }

    public function test_overnight_shift_labor_cost_is_calculated_correctly(): void
    {
        $this->tenant->run(function () {
            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);
            $position = EmployeePosition::create(['name' => 'Night Baker', 'hourly_rate' => 2000]); // 20 €/h
            $employee = Employee::create(['name' => 'Eve', 'shift_position_id' => $position->id]);

            $shift = $this->makeShift();
            ShiftEmployee::create([
                'shift_item_id' => $shift->id,
                'employee_id'   => $employee->id,
                'work_step_id'  => $workStep->id,
                'start_time'    => '22:00',
                'end_time'      => '06:00', // overnight: 8h total
                'break_minutes' => 30,       // → 7.5 h = 450 min worked
            ]);

            // 7.5 h * 2000 cents/h = 15000 cents
            $result = $this->runService([$shift->id]);

            $this->assertEquals(15000, $result[0]['labor_cost']);
        });
    }

    // -----------------------------------------------------------------------
    // Packaging cost
    // -----------------------------------------------------------------------

    public function test_packaging_cost_is_zero_because_no_quantity_column(): void
    {
        $this->tenant->run(function () {
            $shift = $this->makeShift();
            ShiftItemPackaging::create([
                'shift_item_id'  => $shift->id,
                'article_name_id'=> $this->articleNameId,
                'supplier_id'    => $this->supplierId,
                'article_id'     => $this->articleId,
            ]);

            $result = $this->runService([$shift->id]);

            $this->assertEquals(0, $result[0]['packaging_cost']);
        });
    }

    // -----------------------------------------------------------------------
    // Output shape
    // -----------------------------------------------------------------------

    public function test_shift_output_has_expected_keys(): void
    {
        $this->tenant->run(function () {
            $shift  = $this->makeShift(['charge' => 'LOT-42', 'shift_date' => '2026-05-03']);
            $result = $this->runService([$shift->id]);

            $row = $result[0];
            $this->assertArrayHasKey('shift_id',        $row);
            $this->assertArrayHasKey('charge',          $row);
            $this->assertArrayHasKey('shift_date',      $row);
            $this->assertArrayHasKey('product_id',      $row);
            $this->assertArrayHasKey('product_name',    $row);
            $this->assertArrayHasKey('ingredient_cost', $row);
            $this->assertArrayHasKey('labor_cost',      $row);
            $this->assertArrayHasKey('packaging_cost',  $row);
            $this->assertArrayHasKey('total_cost',      $row);
            $this->assertArrayHasKey('produced_kg',     $row);

            $this->assertEquals($shift->id,  $row['shift_id']);
            $this->assertEquals('LOT-42',    $row['charge']);
            $this->assertEquals('2026-05-03',$row['shift_date']);
            $this->assertEquals('Berry Jam', $row['product_name']);
            $this->assertEquals(0.0, $row['produced_kg']);
        });
    }

    // -----------------------------------------------------------------------
    // aggregateByProduct
    // -----------------------------------------------------------------------

    public function test_aggregate_by_product_groups_shifts(): void
    {
        $this->tenant->run(function () {
            ArticlePrice::create(['article_id' => $this->articleId, 'price_in_cent' => 1000, 'valid_from' => '2026-01-01']);

            // Shift A — 1 kg ingredient = 1000 cents
            $shiftA = $this->makeShift(['shift_date' => '2026-05-01']);
            $mA = ShiftItemMixture::create(['shift_item_id' => $shiftA->id, 'amount' => 10]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mA->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 1000,
                'is_auto_generated'          => false,
            ]);

            // Shift B — 2 kg ingredient = 2000 cents
            $shiftB = $this->makeShift(['shift_date' => '2026-05-02']);
            $mB = ShiftItemMixture::create(['shift_item_id' => $shiftB->id, 'amount' => 20]);
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mB->id,
                'article_name_id'            => $this->articleNameId,
                'supplier_id'                => $this->supplierId,
                'planned_amount_per_mixture' => 2000,
                'is_auto_generated'          => false,
            ]);

            $shiftCosts = $this->runService([$shiftA->id, $shiftB->id]);
            $aggregated  = $this->service->aggregateByProduct($shiftCosts);

            $this->assertCount(1, $aggregated);
            $row = $aggregated[0];

            $this->assertEquals($this->productId, $row['product_id']);
            $this->assertEquals('Berry Jam',       $row['product_name']);
            $this->assertEquals(2,                 $row['shift_count']);
            $this->assertEquals(3000,              $row['total_ingredient_cost']);
            $this->assertEquals(3000,              $row['total_cost']);
            $this->assertNull($row['cost_per_kg']); // no produced_kg data
        });
    }

    public function test_aggregate_groups_by_distinct_products(): void
    {
        $this->tenant->run(function () {
            // Create a second product and order
            $recipe2  = Recipe::create(['recipe_number' => 'R-002', 'name' => 'Mix2', 'unit_type' => 'kg']);
            $product2 = Product::create(['product_number' => 'P-002', 'name' => 'Other Product', 'recipe_id' => $recipe2->id]);
            $order2   = Order::create(['order_number' => 'ORD-002', 'product_id' => $product2->id]);

            $shift1 = $this->makeShift(['shift_date' => '2026-05-01']);
            $shift2 = ShiftItem::create([
                'order_id'       => $order2->id,
                'shift_type_id'  => $this->shiftTypeId,
                'shift_state_id' => $this->shiftStateId,
                'shift_date'     => '2026-05-01',
            ]);

            $shiftCosts = $this->runService([$shift1->id, $shift2->id]);
            $aggregated  = $this->service->aggregateByProduct($shiftCosts);

            $this->assertCount(2, $aggregated);
            $names = $aggregated->pluck('product_name')->toArray();
            $this->assertContains('Berry Jam',      $names);
            $this->assertContains('Other Product',  $names);
        });
    }

    public function test_cost_per_kg_is_null_when_no_produced_kg(): void
    {
        $this->tenant->run(function () {
            $shift      = $this->makeShift();
            $shiftCosts = $this->runService([$shift->id]);
            $aggregated  = $this->service->aggregateByProduct($shiftCosts);

            $this->assertNull($aggregated[0]['cost_per_kg']);
        });
    }

    // -----------------------------------------------------------------------
    // Stored labor_cost column
    // -----------------------------------------------------------------------

    public function test_uses_stored_labor_cost_when_present(): void
    {
        $this->tenant->run(function () {
            $shiftType = ShiftType::firstOrCreate(['code' => 'early'], [
                'name' => 'Early', 'start_time' => '06:00', 'end_time' => '14:00', 'break_minutes' => 30,
            ]);
            $completedState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

            $shift = ShiftItem::create([
                'order_id'       => $this->orderId,
                'shift_type_id'  => $shiftType->id,
                'shift_state_id' => $completedState->id,
                'shift_date'     => '2026-01-01',
                'labor_cost'     => 99900,
            ]);

            $shift->load(['order.product', 'orderProducts', 'storedProducts', 'shiftType',
                          'mixtures.entries', 'fruits.entries', 'brines', 'employees.employee.position']);

            $result = $this->service->computeShiftCosts(collect([$shift]))->first();

            $this->assertSame(99900, $result['labor_cost']);
        });
    }

    public function test_falls_back_to_live_calculation_when_labor_cost_null(): void
    {
        $this->tenant->run(function () {
            $shiftType = ShiftType::firstOrCreate(['code' => 'early'], [
                'name' => 'Early', 'start_time' => '06:00', 'end_time' => '14:00', 'break_minutes' => 30,
            ]);
            $completedState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

            $position = EmployeePosition::create(['name' => 'Operator', 'hourly_rate' => 2000]);
            $employee = Employee::create(['name' => 'Test Worker', 'shift_position_id' => $position->id]);
            $workStepType = WorkStepType::create(['name' => 'Filling']);
            $workStep     = WorkStep::create(['name' => 'Fill', 'work_step_type_id' => $workStepType->id]);

            $shift = ShiftItem::create([
                'order_id'       => $this->orderId,
                'shift_type_id'  => $shiftType->id,
                'shift_state_id' => $completedState->id,
                'shift_date'     => '2026-01-01',
                'labor_cost'     => null,
            ]);

            ShiftEmployee::create([
                'shift_item_id' => $shift->id,
                'employee_id'   => $employee->id,
                'work_step_id'  => $workStep->id,
                'start_time'    => '08:00',
                'end_time'      => '10:00',
                'break_minutes' => 0,
            ]);

            $shift->load(['order.product', 'orderProducts', 'storedProducts', 'shiftType',
                          'mixtures.entries', 'fruits.entries', 'brines', 'employees.employee.position']);

            $result = $this->service->computeShiftCosts(collect([$shift]))->first();

            $this->assertSame(4000, $result['labor_cost']);
        });
    }
}
