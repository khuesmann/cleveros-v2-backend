<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoodsInTraceTest extends TestCase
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

    public function test_trace_returns_articles_with_production_usage_count(): void
    {
        $this->tenant->run(function () {
            $base     = ArticleBaseType::create(['name' => 'Fruit']);
            $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $supplier = Supplier::create(['name' => 'Recall Supplier']);
            $artName  = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article  = Article::create([
                'article_number' => 'ART-T', 'supplier_id' => $supplier->id,
                'article_name_id' => $artName->id, 'sub_type_id' => $subType->id,
                'weight_primary' => 10, 'weight_unit' => 'kg', 'weight_conversion' => 1,
            ]);
            $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            $goodsIn = GoodsIn::create(['supplier_id' => $supplier->id, 'status_id' => $status->id]);
            GoodsInArticle::create([
                'goods_in_id' => $goodsIn->id, 'article_id' => $article->id,
                'lot_number' => 'LOT-RECALL-001', 'mhd' => '2027-06-30',
                'delivered_quantity' => 100, 'amount_of_units' => 4, 'units_per_storage_area' => 1,
            ]);
        });

        $goodsInId = $this->tenant->run(fn () => GoodsIn::first()->id);

        $response = $this->asManager()->getJson("/api/goods-in/{$goodsInId}/trace");

        $response->assertStatus(200)
            ->assertJsonPath('data.goods_in_id', $goodsInId)
            ->assertJsonStructure([
                'data' => [
                    'goods_in_id',
                    'supplier',
                    'articles' => [['article_id', 'lot_number', 'mhd', 'production_usage_count']],
                ],
            ]);
    }

    public function test_trace_shows_zero_production_usage_when_unused(): void
    {
        $this->tenant->run(function () {
            $base     = ArticleBaseType::create(['name' => 'Veg']);
            $type     = ArticleType::create(['name' => 'Root', 'base_type_id' => $base->id]);
            $subType  = ArticleSubType::create(['name' => 'Carrot', 'type_id' => $type->id, 'is_brine' => false]);
            $supplier = Supplier::create(['name' => 'Veggie Co']);
            $artName  = ArticleName::create(['name' => 'Carrot', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article  = Article::create([
                'article_number' => 'ART-C', 'supplier_id' => $supplier->id,
                'article_name_id' => $artName->id, 'sub_type_id' => $subType->id,
                'weight_primary' => 5, 'weight_unit' => 'kg', 'weight_conversion' => 1,
            ]);
            $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            $goodsIn = GoodsIn::create(['supplier_id' => $supplier->id, 'status_id' => $status->id]);
            GoodsInArticle::create([
                'goods_in_id' => $goodsIn->id, 'article_id' => $article->id,
                'lot_number' => 'LOT-NEW', 'mhd' => '2027-12-31',
                'delivered_quantity' => 50, 'amount_of_units' => 2, 'units_per_storage_area' => 1,
            ]);
        });

        $goodsInId = $this->tenant->run(fn () => GoodsIn::first()->id);

        $this->asManager()->getJson("/api/goods-in/{$goodsInId}/trace")
            ->assertStatus(200)
            ->assertJsonPath('data.articles.0.production_usage_count', 0);
    }
}
