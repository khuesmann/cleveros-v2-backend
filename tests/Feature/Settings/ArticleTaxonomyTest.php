<?php

namespace Tests\Feature\Settings;

use App\Models\ArticleBaseType;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleTaxonomyTest extends TestCase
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

    public function test_can_create_article_base_type(): void
    {
        $this->asManager()->postJson('/api/settings/article-base-types', ['name' => 'Fruit'])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Fruit');
    }

    public function test_can_list_article_base_types(): void
    {
        $this->tenant->run(fn () => ArticleBaseType::create(['name' => 'Vegetable']));

        $this->asManager()->getJson('/api/settings/article-base-types')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_article_base_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = ArticleBaseType::create(['name' => 'Old'])->id;
        });

        $this->asManager()->putJson("/api/settings/article-base-types/{$id}", ['name' => 'New'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'New');
    }

    public function test_can_delete_article_base_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = ArticleBaseType::create(['name' => 'Temp'])->id;
        });

        $this->asManager()->deleteJson("/api/settings/article-base-types/{$id}")->assertStatus(204);
    }

    public function test_can_create_article_type(): void
    {
        $baseTypeId = null;
        $this->tenant->run(function () use (&$baseTypeId) {
            $baseTypeId = ArticleBaseType::create(['name' => 'Fruit'])->id;
        });

        $this->asManager()->postJson('/api/settings/article-types', [
            'name'         => 'Berry',
            'base_type_id' => $baseTypeId,
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Berry')
          ->assertJsonPath('data.base_type_id', $baseTypeId);
    }

    public function test_can_list_article_types(): void
    {
        $this->tenant->run(function () {
            $base = ArticleBaseType::create(['name' => 'Fruit']);
            ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
        });

        $this->asManager()->getJson('/api/settings/article-types')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_article_type(): void
    {
        $typeId     = null;
        $baseTypeId = null;
        $this->tenant->run(function () use (&$typeId, &$baseTypeId) {
            $base       = ArticleBaseType::create(['name' => 'Fruit']);
            $baseTypeId = $base->id;
            $typeId     = ArticleType::create(['name' => 'Old', 'base_type_id' => $base->id])->id;
        });

        $this->asManager()->putJson("/api/settings/article-types/{$typeId}", [
            'name'         => 'New Berry',
            'base_type_id' => $baseTypeId,
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'New Berry');
    }

    public function test_can_delete_article_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $base = ArticleBaseType::create(['name' => 'Fruit']);
            $id   = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id])->id;
        });

        $this->asManager()->deleteJson("/api/settings/article-types/{$id}")->assertStatus(204);
    }

    public function test_can_create_article_sub_type(): void
    {
        $typeId = null;
        $this->tenant->run(function () use (&$typeId) {
            $base   = ArticleBaseType::create(['name' => 'Fruit']);
            $typeId = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id])->id;
        });

        $this->asManager()->postJson('/api/settings/article-sub-types', [
            'name'     => 'Strawberry',
            'type_id'  => $typeId,
            'is_brine' => false,
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Strawberry')
          ->assertJsonPath('data.is_brine', false);
    }

    public function test_can_list_article_sub_types(): void
    {
        $this->tenant->run(function () {
            $base    = ArticleBaseType::create(['name' => 'Fruit']);
            $type    = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
        });

        $this->asManager()->getJson('/api/settings/article-sub-types')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_article_sub_type(): void
    {
        $subTypeId = null;
        $typeId    = null;
        $this->tenant->run(function () use (&$subTypeId, &$typeId) {
            $base      = ArticleBaseType::create(['name' => 'Fruit']);
            $type      = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $typeId    = $type->id;
            $subTypeId = ArticleSubType::create(['name' => 'Old', 'type_id' => $type->id, 'is_brine' => false])->id;
        });

        $this->asManager()->putJson("/api/settings/article-sub-types/{$subTypeId}", [
            'name'     => 'Blueberry',
            'type_id'  => $typeId,
            'is_brine' => true,
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'Blueberry')
          ->assertJsonPath('data.is_brine', true);
    }

    public function test_can_delete_article_sub_type(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $base = ArticleBaseType::create(['name' => 'Fruit']);
            $type = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $id   = ArticleSubType::create(['name' => 'Old', 'type_id' => $type->id, 'is_brine' => false])->id;
        });

        $this->asManager()->deleteJson("/api/settings/article-sub-types/{$id}")->assertStatus(204);
    }
}
