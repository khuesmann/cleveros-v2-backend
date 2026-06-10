<?php

namespace Tests\Feature\Traceability;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderTraceMaterialsTest extends TestCase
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

    private function seedFullChain(): array
    {
        $base     = ArticleBaseType::create(['name' => 'Fruit']);
        $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
        $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
        $supplier = Supplier::create(['name' => 'Berry Farm']);
        $artName  = ArticleName::create(['name' => 'Strawberry Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
        $article  = Article::create([
            'article_number'    => 'ART-001',
            'supplier_id'       => $supplier->id,
            'article_name_id'   => $artName->id,
            'sub_type_id'       => $subType->id,
            'weight_primary'    => 10,
            'weight_unit'       => 'kg',
            'weight_conversion' => 1,
        ]);
        $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
        $goodsIn = GoodsIn::create(['supplier_id' => $supplier->id, 'status_id' => $status->id, 'delivery_date' => '2026-04-01']);
        $gia     = GoodsInArticle::create([
            'goods_in_id'            => $goodsIn->id,
            'article_id'             => $article->id,
            'lot_number'             => 'LOT-001',
            'mhd'                    => '2027-06-30',
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
        ]);

        $product    = Product::create(['product_number' => 'PROD-001', 'name' => 'Strawberry Yoghurt', 'weight_primary' => 0.5, 'mhd_days' => 14]);
        $shiftType  = ShiftType::firstOrCreate(['code' => 'early'], ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 30]);
        $shiftState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);
        $order      = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id, 'planned_quantity_units' => 100, 'planned_quantity_kg' => 50]);
        $shiftItem  = ShiftItem::create(['order_id' => $order->id, 'shift_type_id' => $shiftType->id, 'shift_state_id' => $shiftState->id, 'shift_date' => '2026-04-10']);

        $sidaId = DB::table('shift_item_documentation_articles')->insertGetId([
            'shift_item_id'   => $shiftItem->id,
            'article_name_id' => $artName->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
        DB::table('shift_item_documentation_article_goods_in_articles')->insert([
            'shift_item_documentation_article_id' => $sidaId,
            'goods_in_article_id'                 => $gia->id,
            'created_at'                          => now(),
            'updated_at'                          => now(),
        ]);

        return ['order' => $order, 'gia' => $gia, 'supplier' => $supplier, 'goodsIn' => $goodsIn];
    }

    public function test_returns_materials_used_in_order(): void
    {
        $orderId = $this->tenant->run(function () {
            $data = $this->seedFullChain();
            return $data['order']->id;
        });

        $this->asManager()->getJson("/api/traceability/orders/{$orderId}/materials")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.article_name', 'Strawberry Puree')
            ->assertJsonPath('data.0.article_number', 'ART-001')
            ->assertJsonPath('data.0.lot_number', 'LOT-001')
            ->assertJsonPath('data.0.supplier_name', 'Berry Farm')
            ->assertJsonStructure(['data' => [['goods_in_article_id', 'goods_in_id', 'article_name', 'article_number', 'lot_number', 'mhd', 'supplier_name', 'delivery_date']]]);
    }

    public function test_returns_empty_when_order_has_no_production_records(): void
    {
        $orderId = $this->tenant->run(function () {
            $product = Product::create(['product_number' => 'PROD-002', 'name' => 'Plain Yoghurt', 'weight_primary' => 0.5, 'mhd_days' => 14]);
            $order   = Order::create(['order_number' => 'ORD-002', 'product_id' => $product->id, 'planned_quantity_units' => 50, 'planned_quantity_kg' => 25]);
            return $order->id;
        });

        $this->asManager()->getJson("/api/traceability/orders/{$orderId}/materials")
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
