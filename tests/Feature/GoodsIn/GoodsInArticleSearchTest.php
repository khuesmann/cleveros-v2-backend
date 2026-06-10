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
use Tests\TestCase;

class GoodsInArticleSearchTest extends TestCase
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

    private function seedArticleAndGoodsIn(string $articleName, string $articleNumber, string $lotNumber): void
    {
        $base     = ArticleBaseType::create(['name' => 'Base']);
        $type     = ArticleType::create(['name' => 'Type', 'base_type_id' => $base->id]);
        $subType  = ArticleSubType::create(['name' => 'Sub', 'type_id' => $type->id, 'is_brine' => false]);
        $supplier = Supplier::create(['name' => 'Supplier A']);
        $artName  = ArticleName::create(['name' => $articleName, 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
        $article  = Article::create([
            'article_number'    => $articleNumber,
            'supplier_id'       => $supplier->id,
            'article_name_id'   => $artName->id,
            'sub_type_id'       => $subType->id,
            'weight_primary'    => 10,
            'weight_unit'       => 'kg',
            'weight_conversion' => 1,
        ]);
        $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
        $goodsIn = GoodsIn::create(['supplier_id' => $supplier->id, 'status_id' => $status->id, 'delivery_date' => '2026-05-01']);
        GoodsInArticle::create([
            'goods_in_id'            => $goodsIn->id,
            'article_id'             => $article->id,
            'lot_number'             => $lotNumber,
            'mhd'                    => '2027-06-30',
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
        ]);
    }

    public function test_returns_articles_matching_article_name(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Strawberry Puree', 'ART-001', 'LOT-A'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=Strawberry')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.article_name', 'Strawberry Puree')
            ->assertJsonPath('data.0.article_number', 'ART-001')
            ->assertJsonPath('data.0.lot_number', 'LOT-A')
            ->assertJsonPath('data.0.supplier_name', 'Supplier A')
            ->assertJsonStructure(['data' => [['goods_in_article_id', 'goods_in_id', 'article_name', 'article_number', 'lot_number', 'mhd', 'delivered_quantity', 'weight_unit', 'supplier_name', 'delivery_date']]]);
    }

    public function test_returns_articles_matching_article_number(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Tomato Paste', 'ART-042', 'LOT-B'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=ART-042')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.article_number', 'ART-042')
            ->assertJsonPath('data.0.supplier_name', 'Supplier A')
            ->assertJsonPath('data.0.delivery_date', '2026-05-01 00:00:00');
    }

    public function test_returns_empty_when_no_match(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Carrot Juice', 'ART-099', 'LOT-C'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=Banana')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_returns_empty_for_query_shorter_than_two_chars(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Mango Puree', 'ART-010', 'LOT-D'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=M')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
