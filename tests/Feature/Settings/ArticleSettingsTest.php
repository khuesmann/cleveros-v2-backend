<?php

namespace Tests\Feature\Settings;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $supplierId;
    private int $articleNameId;
    private int $subTypeId;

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

            $base               = ArticleBaseType::create(['name' => 'Fruit']);
            $type               = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $this->subTypeId    = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false])->id;
            $this->supplierId   = Supplier::create(['name' => 'Test Supplier'])->id;
            $this->articleNameId = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $this->subTypeId])->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function articlePayload(array $overrides = []): array
    {
        return array_merge([
            'article_number'    => 'ART-001',
            'supplier_id'       => $this->supplierId,
            'article_name_id'   => $this->articleNameId,
            'sub_type_id'       => $this->subTypeId,
            'weight_primary'    => 25.000,
            'weight_unit'       => 'kg',
            'weight_conversion' => 1.0,
        ], $overrides);
    }

    public function test_can_create_article(): void
    {
        $this->asManager()->postJson('/api/settings/articles', $this->articlePayload())
            ->assertStatus(201)
            ->assertJsonPath('data.article_number', 'ART-001')
            ->assertJsonPath('data.weight_unit', 'kg');
    }

    public function test_can_create_article_with_allergenics(): void
    {
        $this->asManager()->postJson('/api/settings/articles', $this->articlePayload([
            'article_number' => 'ART-002',
            'allergenics'    => ['gluten', 'nuts'],
        ]))->assertStatus(201)
           ->assertJsonPath('data.allergenics.0', 'gluten');
    }

    public function test_can_list_articles(): void
    {
        $this->tenant->run(fn () => Article::create($this->articlePayload()));

        $this->asManager()->getJson('/api/settings/articles')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_article(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Article::create($this->articlePayload())->id;
        });

        $this->asManager()->getJson("/api/settings/articles/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('data.article_number', 'ART-001')
            ->assertJsonStructure(['data' => ['supplier', 'article_name']]);
    }

    public function test_can_update_article(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Article::create($this->articlePayload())->id;
        });

        $this->asManager()->putJson("/api/settings/articles/{$id}", $this->articlePayload([
            'article_number' => 'ART-001-V2',
            'weight_primary' => 30.000,
        ]))->assertStatus(200)
           ->assertJsonPath('data.article_number', 'ART-001-V2')
           ->assertJsonPath('data.weight_primary', '30.000');
    }

    public function test_can_delete_article(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = Article::create($this->articlePayload())->id;
        });

        $this->asManager()->deleteJson("/api/settings/articles/{$id}")->assertStatus(204);
    }
}
