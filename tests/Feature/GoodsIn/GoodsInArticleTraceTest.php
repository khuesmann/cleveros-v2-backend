<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\GoodsOutStatus;
use App\Models\Order;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoodsInArticleTraceTest extends TestCase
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

    private function createArticleChain(): array
    {
        $base     = ArticleBaseType::create(['name' => 'Fruit']);
        $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
        $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
        $supplier = Supplier::create(['name' => 'Test Supplier']);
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

        return compact('supplier', 'article', 'artName');
    }

    private function createGoodsInArticle(array $chain): array
    {
        $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
        $goodsIn = GoodsIn::create(['supplier_id' => $chain['supplier']->id, 'status_id' => $status->id]);
        $gia     = GoodsInArticle::create([
            'goods_in_id'            => $goodsIn->id,
            'article_id'             => $chain['article']->id,
            'lot_number'             => 'LOT-001',
            'mhd'                    => '2027-06-30',
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
        ]);

        return compact('goodsIn', 'gia');
    }

    private function createOrderChain(array $giaData): array
    {
        $product    = Product::create([
            'product_number' => 'PROD-001',
            'name'           => 'Strawberry Yoghurt',
            'weight_primary' => 0.5,
            'mhd_days'       => 14,
        ]);
        $shiftType  = ShiftType::firstOrCreate(['code' => 'early'], ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 30]);
        $shiftState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);
        $order      = Order::create([
            'order_number'           => 'ORD-2026-001',
            'product_id'             => $product->id,
            'planned_quantity_units' => 100,
            'planned_quantity_kg'    => 50,
        ]);
        $shiftItem  = ShiftItem::create([
            'order_id'       => $order->id,
            'shift_type_id'  => $shiftType->id,
            'shift_state_id' => $shiftState->id,
            'shift_date'     => '2026-04-01',
        ]);

        $sidaId = DB::table('shift_item_documentation_articles')->insertGetId([
            'shift_item_id'   => $shiftItem->id,
            'article_name_id' => $giaData['gia']->article->articleName->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        DB::table('shift_item_documentation_article_goods_in_articles')->insert([
            'shift_item_documentation_article_id' => $sidaId,
            'goods_in_article_id'                 => $giaData['gia']->id,
            'created_at'                          => now(),
            'updated_at'                          => now(),
        ]);

        return compact('product', 'order', 'shiftItem');
    }

    private function createGoodsOut(Product $product): GoodsOut
    {
        $customer        = Customer::create(['name' => 'REWE Berlin', 'legal_form_id' => null]);
        $customerAddress = CustomerAddress::create([
            'customer_id' => $customer->id,
            'name'        => 'Main',
            'street'      => 'Berliner Str. 1',
            'city'        => 'Berlin',
            'postal_code' => '10115',
            'country'     => 'DE',
        ]);
        $status   = GoodsOutStatus::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);
        $goodsOut = GoodsOut::create([
            'customer_address_id' => $customerAddress->id,
            'goods_out_status_id' => $status->id,
            'delivery_at'         => '2026-04-10 10:00:00',
        ]);
        GoodsOutProduct::create([
            'goods_out_id'     => $goodsOut->id,
            'saleable_type'    => \App\Models\Product::class,
            'saleable_id'      => $product->id,
            'ordered_amount'   => 100,
            'units_per_pallet' => 20,
            'is_external'      => false,
            'sequence_number'  => 1,
        ]);

        return $goodsOut;
    }

    public function test_returns_full_trace_with_orders_and_goods_out(): void
    {
        $this->tenant->run(function () {
            $chain      = $this->createArticleChain();
            $giaData    = $this->createGoodsInArticle($chain);
            $giaData['gia']->load('article.articleName');
            $orderChain = $this->createOrderChain($giaData);
            $this->createGoodsOut($orderChain['product']);
        });

        [$goodsInId, $giaId] = $this->tenant->run(fn () => [GoodsIn::first()->id, GoodsInArticle::first()->id]);

        $response = $this->asManager()->getJson("/api/goods-in/{$goodsInId}/articles/{$giaId}/trace");

        $response->assertStatus(200)
            ->assertJsonPath('data.article_name', 'Strawberry Puree')
            ->assertJsonPath('data.article_number', 'ART-001')
            ->assertJsonPath('data.weight_unit', 'kg')
            ->assertJsonPath('data.lot_number', 'LOT-001')
            ->assertJsonPath('data.warehouse', null)
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.order_number', 'ORD-2026-001')
            ->assertJsonPath('data.orders.0.product_name', 'Strawberry Yoghurt')
            ->assertJsonPath('data.orders.0.shift_date', '2026-04-01')
            ->assertJsonCount(1, 'data.orders.0.goods_outs')
            ->assertJsonPath('data.orders.0.goods_outs.0.customer', 'REWE Berlin')
            ->assertJsonPath('data.orders.0.goods_outs.0.delivery_at', '2026-04-10');
    }

    public function test_returns_empty_orders_when_article_not_used_in_production(): void
    {
        $this->tenant->run(function () {
            $chain   = $this->createArticleChain();
            $this->createGoodsInArticle($chain);
        });

        [$goodsInId, $giaId] = $this->tenant->run(fn () => [GoodsIn::first()->id, GoodsInArticle::first()->id]);

        $response = $this->asManager()->getJson("/api/goods-in/{$goodsInId}/articles/{$giaId}/trace");

        $response->assertStatus(200)
            ->assertJsonCount(0, 'data.orders')
            ->assertJsonPath('data.warehouse', null);
    }

    public function test_returns_warehouse_stock_when_present(): void
    {
        $this->tenant->run(function () {
            $chain   = $this->createArticleChain();
            $giaData = $this->createGoodsInArticle($chain);
            WarehouseItem::create([
                'item_type' => \App\Models\GoodsInArticle::class,
                'item_id'   => $giaData['gia']->id,
                'amount'    => 75.000,
                'reserved'  => 10.000,
                'blocked'   => 0.000,
            ]);
        });

        [$goodsInId, $giaId] = $this->tenant->run(fn () => [GoodsIn::first()->id, GoodsInArticle::first()->id]);

        $response = $this->asManager()->getJson("/api/goods-in/{$goodsInId}/articles/{$giaId}/trace");

        $response->assertStatus(200)
            ->assertJsonPath('data.warehouse.amount', 75.0)
            ->assertJsonPath('data.warehouse.reserved', 10.0)
            ->assertJsonPath('data.warehouse.blocked', 0.0)
            ->assertJsonPath('data.warehouse.slot', null)
            ->assertJsonPath('data.warehouse.warehouse_name', null)
            ->assertJsonPath('data.warehouse.row', null)
            ->assertJsonPath('data.warehouse.column', null)
            ->assertJsonPath('data.warehouse.warehouse_id', null);
    }

    public function test_returns_404_when_article_does_not_belong_to_goods_in(): void
    {
        $this->tenant->run(function () {
            $chain    = $this->createArticleChain();
            $status   = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            $goodsIn1 = GoodsIn::create(['supplier_id' => $chain['supplier']->id, 'status_id' => $status->id]);
            $goodsIn2 = GoodsIn::create(['supplier_id' => $chain['supplier']->id, 'status_id' => $status->id]);
            GoodsInArticle::create([
                'goods_in_id'            => $goodsIn2->id,
                'article_id'             => $chain['article']->id,
                'delivered_quantity'     => 10,
                'amount_of_units'        => 1,
                'units_per_storage_area' => 1,
            ]);
        });

        [$gi1Id, $giaId] = $this->tenant->run(fn () => [
            GoodsIn::orderBy('id')->first()->id,
            GoodsInArticle::first()->id,
        ]);

        $this->asManager()->getJson("/api/goods-in/{$gi1Id}/articles/{$giaId}/trace")
            ->assertStatus(404);
    }
}
