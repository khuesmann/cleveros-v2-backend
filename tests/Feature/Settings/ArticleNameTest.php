<?php

namespace Tests\Feature\Settings;

use App\Models\ArticleName;
use App\Models\ArticlePackagingName;
use App\Models\ArticleBaseType;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleNameTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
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

            $base          = ArticleBaseType::create(['name' => 'Fruit']);
            $type          = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $this->subTypeId = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false])->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_can_create_article_name(): void
    {
        $this->asManager()->postJson('/api/settings/article-names', [
            'name'        => 'Strawberry Puree',
            'weight_unit' => 'kg',
            'is_rework'   => false,
            'sub_type_id' => $this->subTypeId,
        ])->assertStatus(201)
          ->assertJsonPath('data.name', 'Strawberry Puree')
          ->assertJsonPath('data.is_rework', false);
    }

    public function test_can_list_article_names(): void
    {
        $this->tenant->run(fn () => ArticleName::create([
            'name' => 'Sugar', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $this->subTypeId,
        ]));

        $this->asManager()->getJson('/api/settings/article-names')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_article_name(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = ArticleName::create(['name' => 'Old', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $this->subTypeId])->id;
        });

        $this->asManager()->putJson("/api/settings/article-names/{$id}", [
            'name'        => 'New Name',
            'weight_unit' => 'l',
            'is_rework'   => true,
            'sub_type_id' => $this->subTypeId,
        ])->assertStatus(200)
          ->assertJsonPath('data.name', 'New Name')
          ->assertJsonPath('data.is_rework', true);
    }

    public function test_can_delete_article_name(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = ArticleName::create(['name' => 'Temp', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $this->subTypeId])->id;
        });

        $this->asManager()->deleteJson("/api/settings/article-names/{$id}")->assertStatus(204);
    }

    public function test_can_create_article_packaging_name(): void
    {
        $this->asManager()->postJson('/api/settings/article-packaging-names', ['name' => 'IBC'])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'IBC');
    }

    public function test_can_list_article_packaging_names(): void
    {
        $this->tenant->run(fn () => ArticlePackagingName::create(['name' => 'Pallet']));

        $this->asManager()->getJson('/api/settings/article-packaging-names')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_update_article_packaging_name(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = ArticlePackagingName::create(['name' => 'Old'])->id;
        });

        $this->asManager()->putJson("/api/settings/article-packaging-names/{$id}", ['name' => 'Drum'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Drum');
    }

    public function test_can_delete_article_packaging_name(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = ArticlePackagingName::create(['name' => 'Temp'])->id;
        });

        $this->asManager()->deleteJson("/api/settings/article-packaging-names/{$id}")->assertStatus(204);
    }
}
