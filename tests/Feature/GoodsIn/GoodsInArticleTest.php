<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticlePrice;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsInArticleTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $supplierId;
    private int $articleId;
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

            $base     = ArticleBaseType::create(['name' => 'Fruit']);
            $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $supplier = Supplier::create(['name' => 'Test Supplier']);
            $artName  = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article  = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);

            $openStatus = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);

            $this->supplierId   = $supplier->id;
            $this->articleId    = $article->id;
            $this->openStatusId = $openStatus->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function createGoodsIn(array $overrides = []): int
    {
        return $this->tenant->run(function () use ($overrides) {
            return GoodsIn::create(array_merge([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ], $overrides))->id;
        });
    }

    private function createGoodsInArticle(int $goodsInId, array $overrides = []): int
    {
        return $this->tenant->run(function () use ($goodsInId, $overrides) {
            return GoodsInArticle::create(array_merge([
                'goods_in_id'            => $goodsInId,
                'article_id'             => $this->articleId,
                'delivered_quantity'     => 100,
                'amount_of_units'        => 4,
                'units_per_storage_area' => 1,
            ], $overrides))->id;
        });
    }

    public function test_creating_goods_in_article_with_price_per_unit_creates_article_prices_record(): void
    {
        $goodsInId = $this->createGoodsIn(['planned_delivery_date' => '2026-05-01']);

        $this->asManager()->postJson("/api/goods-in/{$goodsInId}/articles", [
            'article_id'             => $this->articleId,
            'delivered_quantity'     => 200,
            'amount_of_units'        => 8,
            'units_per_storage_area' => 2,
            'price_per_unit'         => 2.50,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $price = ArticlePrice::where('article_id', $this->articleId)->first();
            $this->assertNotNull($price);
            $this->assertEquals(250, $price->price_in_cent);
            $this->assertEquals('2026-05-01', $price->valid_from->toDateString());
        });
    }

    public function test_creating_goods_in_article_without_price_per_unit_does_not_create_article_prices_record(): void
    {
        $goodsInId = $this->createGoodsIn(['planned_delivery_date' => '2026-05-01']);

        $this->asManager()->postJson("/api/goods-in/{$goodsInId}/articles", [
            'article_id'             => $this->articleId,
            'delivered_quantity'     => 200,
            'amount_of_units'        => 8,
            'units_per_storage_area' => 2,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $this->assertEquals(0, ArticlePrice::where('article_id', $this->articleId)->count());
        });
    }

    public function test_price_per_unit_is_converted_from_euros_to_cents(): void
    {
        $goodsInId = $this->createGoodsIn(['planned_delivery_date' => '2026-06-01']);

        $this->asManager()->postJson("/api/goods-in/{$goodsInId}/articles", [
            'article_id'             => $this->articleId,
            'delivered_quantity'     => 50,
            'amount_of_units'        => 2,
            'units_per_storage_area' => 1,
            'price_per_unit'         => 2.50,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $price = ArticlePrice::where('article_id', $this->articleId)->first();
            $this->assertEquals(250, $price->price_in_cent);
        });
    }

    public function test_updating_goods_in_article_with_price_per_unit_upserts_article_prices_record(): void
    {
        $goodsInId  = $this->createGoodsIn(['planned_delivery_date' => '2026-05-10']);
        $articleRowId = $this->createGoodsInArticle($goodsInId);

        $this->asManager()->patchJson("/api/goods-in/{$goodsInId}/articles/{$articleRowId}", [
            'price_per_unit' => 3.75,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $price = ArticlePrice::where('article_id', $this->articleId)->first();
            $this->assertNotNull($price);
            $this->assertEquals(375, $price->price_in_cent);
            $this->assertEquals('2026-05-10', $price->valid_from->toDateString());
        });
    }

    public function test_updating_goods_in_article_price_per_unit_updates_existing_article_prices_record(): void
    {
        $goodsInId    = $this->createGoodsIn(['planned_delivery_date' => '2026-05-10']);
        $articleRowId = $this->createGoodsInArticle($goodsInId);

        // Create an initial price record
        $this->tenant->run(function () {
            ArticlePrice::create([
                'article_id'   => $this->articleId,
                'valid_from'   => '2026-05-10',
                'price_in_cent' => 100,
            ]);
        });

        $this->asManager()->patchJson("/api/goods-in/{$goodsInId}/articles/{$articleRowId}", [
            'price_per_unit' => 4.99,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $allPrices = ArticlePrice::where('article_id', $this->articleId)->get();
            $this->assertCount(1, $allPrices);
            $this->assertEquals(499, $allPrices->first()->price_in_cent);
            $this->assertEquals('2026-05-10', $allPrices->first()->valid_from->toDateString());
        });
    }

    public function test_uses_planned_delivery_date_when_delivery_date_is_null(): void
    {
        $goodsInId = $this->createGoodsIn([
            'delivery_date'         => null,
            'planned_delivery_date' => '2026-07-15',
        ]);

        $this->asManager()->postJson("/api/goods-in/{$goodsInId}/articles", [
            'article_id'             => $this->articleId,
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
            'price_per_unit'         => 1.00,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $price = ArticlePrice::where('article_id', $this->articleId)->first();
            $this->assertNotNull($price);
            $this->assertEquals('2026-07-15', $price->valid_from->toDateString());
        });
    }

    public function test_uses_delivery_date_over_planned_delivery_date_when_both_set(): void
    {
        $goodsInId = $this->createGoodsIn([
            'delivery_date'         => '2026-07-20',
            'planned_delivery_date' => '2026-07-15',
        ]);

        $this->asManager()->postJson("/api/goods-in/{$goodsInId}/articles", [
            'article_id'             => $this->articleId,
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
            'price_per_unit'         => 1.00,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $price = ArticlePrice::where('article_id', $this->articleId)->first();
            $this->assertNotNull($price);
            $this->assertEquals('2026-07-20', $price->valid_from->toDateString());
        });
    }

    public function test_price_per_unit_is_skipped_when_no_delivery_date(): void
    {
        $goodsInId = $this->createGoodsIn([
            'delivery_date'         => null,
            'planned_delivery_date' => null,
        ]);

        $this->asManager()->postJson("/api/goods-in/{$goodsInId}/articles", [
            'article_id'             => $this->articleId,
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
            'price_per_unit'         => 2.50,
        ])->assertStatus(200);

        $this->tenant->run(function () {
            $this->assertEquals(0, ArticlePrice::where('article_id', $this->articleId)->count());
        });
    }
}
