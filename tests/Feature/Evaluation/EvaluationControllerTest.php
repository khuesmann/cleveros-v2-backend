<?php

namespace Tests\Feature\Evaluation;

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

class EvaluationControllerTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $orderId;
    private int $shiftTypeId;
    private int $completedStateId;
    private int $scheduledStateId;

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
            $product = Product::create(['product_number' => 'P-001', 'name' => 'Bio Erdbeer 400g', 'recipe_id' => $recipe->id]);
            $order   = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id]);

            $shiftType      = ShiftType::firstOrCreate(['code' => 'early'],     ['name' => 'Early',     'start_time' => '06:00', 'end_time' => '14:00', 'break_minutes' => 30]);
            $completedState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);
            $scheduledState = ShiftState::firstOrCreate(['code' => 'scheduled'], ['name' => 'Scheduled']);

            $this->orderId          = $order->id;
            $this->shiftTypeId      = $shiftType->id;
            $this->completedStateId = $completedState->id;
            $this->scheduledStateId = $scheduledState->id;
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
            'shift_state_id' => $this->completedStateId,
            'shift_date'     => '2026-05-01',
            'charge'         => '18/3-2/2026',
        ], $overrides))->id);
    }

    // -------------------------------------------------------------------------
    // GET /api/evaluation/shifts
    // -------------------------------------------------------------------------

    public function test_shifts_returns_correct_shape(): void
    {
        $this->makeShift();

        $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-01-01&to=2026-12-31')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'shift_id',
                        'charge',
                        'shift_date',
                        'product_name',
                        'ingredient_cost',
                        'labor_cost',
                        'packaging_cost',
                        'total_cost',
                        'produced_kg',
                    ],
                ],
            ]);
    }

    public function test_shifts_does_not_expose_product_id(): void
    {
        $this->makeShift();

        $response = $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-01-01&to=2026-12-31')
            ->assertStatus(200);

        $item = $response->json('data.0');
        $this->assertArrayNotHasKey('product_id', $item);
    }

    public function test_shifts_returns_correct_values(): void
    {
        $this->makeShift(['charge' => '18/3-2/2026', 'shift_date' => '2026-05-01']);

        $response = $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-01-01&to=2026-12-31')
            ->assertStatus(200);

        $item = $response->json('data.0');
        $this->assertEquals('18/3-2/2026',      $item['charge']);
        $this->assertEquals('2026-05-01',        $item['shift_date']);
        $this->assertEquals('Bio Erdbeer 400g',  $item['product_name']);
        $this->assertEquals(0,                   $item['ingredient_cost']);
        $this->assertEquals(0,                   $item['labor_cost']);
        $this->assertEquals(0,                   $item['packaging_cost']);
        $this->assertEquals(0,                   $item['total_cost']);
        $this->assertEquals(0.0, $item['produced_kg']);
    }

    // -------------------------------------------------------------------------
    // GET /api/evaluation/products
    // -------------------------------------------------------------------------

    public function test_products_returns_correct_shape(): void
    {
        $this->makeShift();

        $this->asManager()
            ->getJson('/api/evaluation/products?from=2026-01-01&to=2026-12-31')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'product_id',
                        'product_name',
                        'shift_count',
                        'total_ingredient_cost',
                        'total_labor_cost',
                        'total_packaging_cost',
                        'total_cost',
                        'total_produced_kg',
                        'cost_per_kg',
                    ],
                ],
            ]);
    }

    public function test_products_aggregates_shifts_by_product(): void
    {
        // Two completed shifts for the same product
        $this->makeShift(['shift_date' => '2026-05-01']);
        $this->makeShift(['shift_date' => '2026-05-02']);

        $response = $this->asManager()
            ->getJson('/api/evaluation/products?from=2026-01-01&to=2026-12-31')
            ->assertStatus(200);

        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals(2, $data[0]['shift_count']);
        $this->assertEquals('Bio Erdbeer 400g', $data[0]['product_name']);
    }

    // -------------------------------------------------------------------------
    // Validation — missing from / to → 422
    // -------------------------------------------------------------------------

    public function test_shifts_requires_from(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/shifts?to=2026-12-31')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from']);
    }

    public function test_shifts_requires_to(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    public function test_products_requires_from(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/products?to=2026-12-31')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from']);
    }

    public function test_products_requires_to(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/products?from=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    public function test_shifts_rejects_to_before_from(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-12-31&to=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    public function test_products_rejects_to_before_from(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/products?from=2026-12-31&to=2026-01-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['to']);
    }

    // -------------------------------------------------------------------------
    // Validation — date range exceeding one year → 422
    // -------------------------------------------------------------------------

    public function test_shifts_rejects_date_range_exceeding_one_year(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-01-01&to=2027-02-01')
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Date range cannot exceed 1 year.']);
    }

    public function test_products_rejects_date_range_exceeding_one_year(): void
    {
        $this->asManager()
            ->getJson('/api/evaluation/products?from=2026-01-01&to=2027-02-01')
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Date range cannot exceed 1 year.']);
    }

    // -------------------------------------------------------------------------
    // Unauthenticated → 401
    // -------------------------------------------------------------------------

    public function test_shifts_unauthenticated_returns_401(): void
    {
        $this->withHeader('X-Tenant', 'test')
            ->getJson('/api/evaluation/shifts?from=2026-01-01&to=2026-12-31')
            ->assertStatus(401);
    }

    public function test_products_unauthenticated_returns_401(): void
    {
        $this->withHeader('X-Tenant', 'test')
            ->getJson('/api/evaluation/products?from=2026-01-01&to=2026-12-31')
            ->assertStatus(401);
    }

    // -------------------------------------------------------------------------
    // Only 'completed' shifts appear
    // -------------------------------------------------------------------------

    public function test_non_completed_shift_in_range_is_excluded(): void
    {
        // Completed shift — should appear
        $this->makeShift(['shift_date' => '2026-05-01', 'shift_state_id' => $this->completedStateId]);
        // Scheduled shift — must NOT appear
        $this->makeShift(['shift_date' => '2026-05-01', 'shift_state_id' => $this->scheduledStateId]);

        $response = $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-01-01&to=2026-12-31')
            ->assertStatus(200);

        $this->assertCount(1, $response->json('data'));
    }

    // -------------------------------------------------------------------------
    // Shifts outside date range are excluded
    // -------------------------------------------------------------------------

    public function test_shift_outside_date_range_is_excluded(): void
    {
        // In range
        $this->makeShift(['shift_date' => '2026-05-15']);
        // Outside range (before from)
        $this->makeShift(['shift_date' => '2025-12-31']);
        // Outside range (after to)
        $this->makeShift(['shift_date' => '2027-01-01']);

        $response = $this->asManager()
            ->getJson('/api/evaluation/shifts?from=2026-01-01&to=2026-12-31')
            ->assertStatus(200);

        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('2026-05-15', $response->json('data.0.shift_date'));
    }
}
