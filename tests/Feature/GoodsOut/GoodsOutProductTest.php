<?php

namespace Tests\Feature\GoodsOut;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\GoodsOutStatus;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsOutProductTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $goodsOutId;
    private int $productId;
    private int $articleId;
    private int $palletTypeId;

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

            $customer   = Customer::create(['name' => 'Test Customer']);
            $address    = CustomerAddress::create(['customer_id' => $customer->id, 'city' => 'Berlin']);
            $openStatus = GoodsOutStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);

            $goodsOut = GoodsOut::create([
                'customer_address_id' => $address->id,
                'goods_out_status_id' => $openStatus->id,
            ]);

            $recipe     = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Mix', 'unit_type' => 'kg']);
            $product    = Product::create(['product_number' => 'P-001', 'name' => 'Berry Puree', 'recipe_id' => $recipe->id]);
            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);

            $base    = ArticleBaseType::create(['name' => 'Fruit']);
            $type    = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $artName = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $supplier = Supplier::create(['name' => 'Supplier A']);
            $article  = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);

            $this->goodsOutId   = $goodsOut->id;
            $this->productId    = $product->id;
            $this->articleId    = $article->id;
            $this->palletTypeId = $palletType->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_can_add_product_as_line_item(): void
    {
        $this->asManager()->postJson("/api/goods-out/{$this->goodsOutId}/products", [
            'saleable_type'   => 'product',
            'saleable_id'     => $this->productId,
            'pallet_type_id'  => $this->palletTypeId,
            'ordered_amount'  => 100.0,
            'units_per_pallet'=> 20,
            'is_external'     => false,
            'sequence_number' => 1,
        ])->assertStatus(201)
          ->assertJsonPath('data.saleable_type', 'product');
    }

    public function test_can_add_article_as_line_item(): void
    {
        $this->asManager()->postJson("/api/goods-out/{$this->goodsOutId}/products", [
            'saleable_type'   => 'article',
            'saleable_id'     => $this->articleId,
            'ordered_amount'  => 50.0,
            'units_per_pallet'=> 10,
            'is_external'     => true,
            'sequence_number' => 2,
        ])->assertStatus(201)
          ->assertJsonPath('data.saleable_type', 'article');
    }

    public function test_can_update_line_item(): void
    {
        $lineId = $this->tenant->run(fn () => GoodsOutProduct::create([
            'goods_out_id'    => $this->goodsOutId,
            'saleable_type'   => 'App\\Models\\Product',
            'saleable_id'     => $this->productId,
            'ordered_amount'  => 50.0,
            'units_per_pallet'=> 10,
            'is_external'     => false,
            'sequence_number' => 1,
        ])->id);

        $this->asManager()->patchJson("/api/goods-out/{$this->goodsOutId}/products/{$lineId}", [
            'ordered_amount'  => 75.0,
            'units_per_pallet'=> 15,
        ])->assertStatus(200)
          ->assertJsonPath('data.ordered_amount', 75.0);
    }

    public function test_can_delete_line_item(): void
    {
        $lineId = $this->tenant->run(fn () => GoodsOutProduct::create([
            'goods_out_id'    => $this->goodsOutId,
            'saleable_type'   => 'App\\Models\\Product',
            'saleable_id'     => $this->productId,
            'ordered_amount'  => 10.0,
            'units_per_pallet'=> 5,
            'is_external'     => false,
            'sequence_number' => 1,
        ])->id);

        $this->asManager()->deleteJson("/api/goods-out/{$this->goodsOutId}/products/{$lineId}")
            ->assertStatus(204);
    }

    public function test_goods_out_show_includes_products(): void
    {
        $this->tenant->run(fn () => GoodsOutProduct::create([
            'goods_out_id'    => $this->goodsOutId,
            'saleable_type'   => 'App\\Models\\Product',
            'saleable_id'     => $this->productId,
            'ordered_amount'  => 10.0,
            'units_per_pallet'=> 5,
            'is_external'     => false,
            'sequence_number' => 1,
        ]));

        $this->asManager()->getJson("/api/goods-out/{$this->goodsOutId}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['products']]);
    }

    public function test_cannot_update_line_item_from_different_goods_out(): void
    {
        // Create a second GoodsOut and a product line item belonging to it
        [$otherGoodsOutId, $lineId] = $this->tenant->run(function () {
            $customer   = \App\Models\Customer::create(['name' => 'Other Customer']);
            $address    = \App\Models\CustomerAddress::create(['customer_id' => $customer->id, 'city' => 'Hamburg']);
            $openStatus = \App\Models\GoodsOutStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            $otherGoodsOut = \App\Models\GoodsOut::create([
                'customer_address_id' => $address->id,
                'goods_out_status_id' => $openStatus->id,
            ]);
            $lineItem = \App\Models\GoodsOutProduct::create([
                'goods_out_id'    => $otherGoodsOut->id,
                'saleable_type'   => 'App\\Models\\Product',
                'saleable_id'     => $this->productId,
                'ordered_amount'  => 10.0,
                'units_per_pallet'=> 5,
                'is_external'     => false,
                'sequence_number' => 1,
            ]);
            return [$otherGoodsOut->id, $lineItem->id];
        });

        // Try to PATCH the line item via the WRONG GoodsOut ID — should get 404
        $this->asManager()
            ->patchJson("/api/goods-out/{$this->goodsOutId}/products/{$lineId}", [
                'ordered_amount' => 99.0,
            ])
            ->assertStatus(404);
    }
}
