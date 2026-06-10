<?php

namespace Tests\Feature\Traceability;

use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductOrderSearchTest extends TestCase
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

    private function seedProductAndOrder(string $productName, string $productNumber, string $orderNumber): void
    {
        $product = Product::create(['product_number' => $productNumber, 'name' => $productName, 'weight_primary' => 0.5, 'mhd_days' => 14]);
        Order::create(['order_number' => $orderNumber, 'product_id' => $product->id, 'planned_quantity_units' => 100, 'planned_quantity_kg' => 50]);
    }

    public function test_returns_orders_matching_product_name(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Strawberry Yoghurt', 'PROD-001', 'ORD-001'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=Strawberry')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_name', 'Strawberry Yoghurt')
            ->assertJsonPath('data.0.order_number', 'ORD-001')
            ->assertJsonPath('data.0.product_number', 'PROD-001')
            ->assertJsonStructure(['data' => [['order_id', 'order_number', 'product_id', 'product_name', 'product_number']]]);
    }

    public function test_returns_orders_matching_product_number(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Tomato Sauce', 'PROD-099', 'ORD-002'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=PROD-099')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_number', 'PROD-099')
            ->assertJsonPath('data.0.product_name', 'Tomato Sauce')
            ->assertJsonPath('data.0.order_number', 'ORD-002');
    }

    public function test_returns_empty_when_no_match(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Apple Jam', 'PROD-010', 'ORD-003'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=Banana')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_returns_empty_for_query_shorter_than_two_chars(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Mango Chutney', 'PROD-020', 'ORD-004'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=M')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
