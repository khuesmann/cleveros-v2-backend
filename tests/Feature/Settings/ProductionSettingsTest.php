<?php

namespace Tests\Feature\Settings;

use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\ProductWorkStep;
use App\Models\Recipe;
use App\Models\RecipeArticle;
use App\Models\RecipeProduct;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkStep;
use App\Models\WorkStepType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $recipeId;
    private int $lineId;
    private int $palletTypeId;
    private int $articleNameId;
    private int $supplierId;
    private int $workStepId;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($p) => @unlink($p));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;

            $line       = ProductionLine::create(['name' => 'Line A']);
            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);
            $recipe     = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Berry Mix', 'unit_type' => 'kg']);

            $base    = ArticleBaseType::create(['name' => 'Fruit']);
            $type    = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $artName = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $supplier = Supplier::create(['name' => 'Supplier A']);

            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);

            $product = Product::create([
                'product_number'     => 'P-001',
                'name'               => 'Strawberry Puree',
                'recipe_id'          => $recipe->id,
                'production_line_id' => $line->id,
                'pallet_type_id'     => $palletType->id,
            ]);

            $this->lineId        = $line->id;
            $this->palletTypeId  = $palletType->id;
            $this->recipeId      = $recipe->id;
            $this->articleNameId = $artName->id;
            $this->supplierId    = $supplier->id;
            $this->workStepId    = $workStep->id;
            $this->productId     = $product->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    // --- Production Lines ---

    public function test_can_create_production_line(): void
    {
        $this->asManager()->postJson('/api/settings/production-lines', ['name' => 'Line B'])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Line B');
    }

    public function test_can_list_production_lines(): void
    {
        $this->asManager()->getJson('/api/settings/production-lines')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_production_line(): void
    {
        $this->asManager()->getJson("/api/settings/production-lines/{$this->lineId}")
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Line A');
    }

    public function test_can_update_production_line(): void
    {
        $this->asManager()->putJson("/api/settings/production-lines/{$this->lineId}", ['name' => 'Line Updated'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Line Updated');
    }

    public function test_can_delete_production_line(): void
    {
        $id = $this->tenant->run(fn () => ProductionLine::create(['name' => 'Temp'])->id);

        $this->asManager()->deleteJson("/api/settings/production-lines/{$id}")
            ->assertStatus(204);
    }

    // --- Recipes ---

    public function test_can_create_recipe(): void
    {
        $this->asManager()->postJson('/api/settings/recipes', [
            'recipe_number' => 'R-002',
            'name'          => 'Brine Mix',
            'unit_type'     => 'kg',
        ])->assertStatus(201)
          ->assertJsonPath('data.recipe_number', 'R-002');
    }

    public function test_can_show_recipe_with_articles_and_products(): void
    {
        $this->tenant->run(function () {
            RecipeArticle::create([
                'recipe_id'           => $this->recipeId,
                'article_name_id'     => $this->articleNameId,
                'supplier_id'         => $this->supplierId,
                'usage_type'          => 'mixture',
                'sort_number'         => 1,
                'planned_amount_units' => 10,
            ]);
        });

        $this->asManager()->getJson("/api/settings/recipes/{$this->recipeId}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['recipe_articles', 'recipe_products']]);
    }

    public function test_can_add_recipe_article(): void
    {
        $this->asManager()->postJson("/api/settings/recipes/{$this->recipeId}/articles", [
            'article_name_id'      => $this->articleNameId,
            'supplier_id'          => $this->supplierId,
            'usage_type'           => 'mixture',
            'sort_number'          => 1,
            'planned_amount_units' => 5.5,
        ])->assertStatus(201)
          ->assertJsonPath('data.usage_type', 'mixture');
    }

    public function test_can_remove_recipe_article(): void
    {
        $articleId = $this->tenant->run(fn () => RecipeArticle::create([
            'recipe_id'           => $this->recipeId,
            'article_name_id'     => $this->articleNameId,
            'usage_type'          => 'brine',
            'sort_number'         => 2,
            'planned_amount_units' => 2,
        ])->id);

        $this->asManager()->deleteJson("/api/settings/recipes/{$this->recipeId}/articles/{$articleId}")
            ->assertStatus(204);
    }

    public function test_can_add_recipe_product(): void
    {
        $this->asManager()->postJson("/api/settings/recipes/{$this->recipeId}/products", [
            'product_id'           => $this->productId,
            'planned_amount_units' => 3.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.product_id', $this->productId);
    }

    public function test_can_remove_recipe_product(): void
    {
        $rpId = $this->tenant->run(fn () => RecipeProduct::create([
            'recipe_id'           => $this->recipeId,
            'product_id'          => $this->productId,
            'planned_amount_units' => 1,
        ])->id);

        $this->asManager()->deleteJson("/api/settings/recipes/{$this->recipeId}/products/{$rpId}")
            ->assertStatus(204);
    }

    // --- Products ---

    public function test_can_create_product(): void
    {
        $this->asManager()->postJson('/api/settings/products', [
            'product_number'         => 'P-NEW',
            'name'                   => 'New Product',
            'recipe_id'              => $this->recipeId,
            'production_line_id'     => $this->lineId,
            'pallet_type_id'         => $this->palletTypeId,
            'mhd_days'               => 30,
            'work_shift_capacity'    => 200,
            'weight_primary'         => 1.5,
            'price_per_kg_in_cent'   => 250,
            'is_archived'            => false,
            'default_loss_mixture'   => 1.5,
            'default_loss_fruits'    => 2.0,
            'default_loss_packaging' => 0.5,
        ])->assertStatus(201)
          ->assertJsonPath('data.product_number', 'P-NEW');
    }

    public function test_can_add_product_work_step(): void
    {
        $this->asManager()->postJson("/api/settings/products/{$this->productId}/work-steps", [
            'work_step_id' => $this->workStepId,
            'sort_number'  => 1,
        ])->assertStatus(201)
          ->assertJsonPath('data.work_step_id', $this->workStepId);
    }

    public function test_can_remove_product_work_step(): void
    {
        $pwsId = $this->tenant->run(fn () => ProductWorkStep::create([
            'product_id'   => $this->productId,
            'work_step_id' => $this->workStepId,
            'sort_number'  => 1,
        ])->id);

        $this->asManager()->deleteJson("/api/settings/products/{$this->productId}/work-steps/{$pwsId}")
            ->assertStatus(204);
    }
}
