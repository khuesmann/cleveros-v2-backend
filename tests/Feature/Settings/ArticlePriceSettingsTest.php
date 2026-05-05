<?php

namespace Tests\Feature\Settings;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticlePrice;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticlePriceSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $articleId;
    private string $articleNameValue;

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

            $base      = ArticleBaseType::create(['name' => 'Fruit']);
            $type      = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType   = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $supplier  = Supplier::create(['name' => 'Test Supplier']);
            $articleName = ArticleName::create([
                'name'        => 'Puree',
                'weight_unit' => 'kg',
                'is_rework'   => false,
                'sub_type_id' => $subType->id,
            ]);
            $this->articleNameValue = 'Puree';

            $article = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $articleName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25.000,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1.0,
            ]);
            $this->articleId = $article->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function pricePayload(array $overrides = []): array
    {
        return array_merge([
            'article_id'    => $this->articleId,
            'price_in_cent' => 1500,
            'valid_from'    => '2025-01-01',
        ], $overrides);
    }

    // --- index ---

    public function test_can_list_article_prices(): void
    {
        $this->tenant->run(function () {
            ArticlePrice::create([
                'article_id'    => $this->articleId,
                'price_in_cent' => 1000,
                'valid_from'    => '2025-01-01',
            ]);
        });

        $response = $this->asManager()->getJson('/api/settings/article-prices');

        $response->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links'])
            ->assertJsonPath('data.0.article_name', $this->articleNameValue)
            ->assertJsonPath('data.0.price_in_cent', 1000);
    }

    public function test_index_returns_records_ordered_by_valid_from_desc(): void
    {
        $this->tenant->run(function () {
            ArticlePrice::create(['article_id' => $this->articleId, 'price_in_cent' => 100, 'valid_from' => '2024-01-01']);
            ArticlePrice::create(['article_id' => $this->articleId, 'price_in_cent' => 200, 'valid_from' => '2025-06-01']);
            ArticlePrice::create(['article_id' => $this->articleId, 'price_in_cent' => 150, 'valid_from' => '2025-01-01']);
        });

        $response = $this->asManager()->getJson('/api/settings/article-prices');

        $response->assertStatus(200);
        $prices = $response->json('data');
        $this->assertEquals(200, $prices[0]['price_in_cent']);
        $this->assertEquals(150, $prices[1]['price_in_cent']);
        $this->assertEquals(100, $prices[2]['price_in_cent']);
    }

    public function test_index_includes_article_id_and_valid_from(): void
    {
        $this->tenant->run(function () {
            ArticlePrice::create([
                'article_id'    => $this->articleId,
                'price_in_cent' => 750,
                'valid_from'    => '2025-03-15',
            ]);
        });

        $response = $this->asManager()->getJson('/api/settings/article-prices');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.article_id', $this->articleId)
            ->assertJsonPath('data.0.valid_from', '2025-03-15');
    }

    // --- store ---

    public function test_can_create_article_price(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload())
            ->assertStatus(201)
            ->assertJsonPath('data.article_id', $this->articleId)
            ->assertJsonPath('data.price_in_cent', 1500)
            ->assertJsonPath('data.valid_from', '2025-01-01')
            ->assertJsonPath('data.article_name', $this->articleNameValue);
    }

    public function test_store_requires_article_id(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload(['article_id' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['article_id']);
    }

    public function test_store_requires_existing_article_id(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload(['article_id' => 99999]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['article_id']);
    }

    public function test_store_requires_price_in_cent(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload(['price_in_cent' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price_in_cent']);
    }

    public function test_store_rejects_negative_price_in_cent(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload(['price_in_cent' => -1]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price_in_cent']);
    }

    public function test_store_accepts_zero_price_in_cent(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload(['price_in_cent' => 0]))
            ->assertStatus(201)
            ->assertJsonPath('data.price_in_cent', 0);
    }

    public function test_store_requires_valid_from(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload(['valid_from' => null]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['valid_from']);
    }

    public function test_store_rejects_invalid_date_for_valid_from(): void
    {
        $this->asManager()->postJson('/api/settings/article-prices', $this->pricePayload(['valid_from' => 'not-a-date']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['valid_from']);
    }

    // --- destroy ---

    public function test_can_delete_article_price(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = ArticlePrice::create([
                'article_id'    => $this->articleId,
                'price_in_cent' => 2000,
                'valid_from'    => '2025-01-01',
            ])->id;
        });

        $this->asManager()->deleteJson("/api/settings/article-prices/{$id}")
            ->assertStatus(204);

        $this->tenant->run(function () use ($id) {
            $this->assertDatabaseMissing('article_prices', ['id' => $id]);
        });
    }

    public function test_delete_returns_404_for_nonexistent_price(): void
    {
        $this->asManager()->deleteJson('/api/settings/article-prices/99999')
            ->assertStatus(404);
    }
}
