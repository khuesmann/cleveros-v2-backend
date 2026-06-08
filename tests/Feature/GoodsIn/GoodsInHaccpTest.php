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
use App\Models\GoodsInHaccp;
use App\Models\GoodsInStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsInHaccpTest extends TestCase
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

            $supplier = Supplier::create(['name' => 'Test Supplier']);
            $base     = ArticleBaseType::create(['name' => 'Fruit']);
            $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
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

    private function makeGoodsIn(): int
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $goodsIn = GoodsIn::create([
                'supplier_id'   => $this->supplierId,
                'status_id'     => $this->openStatusId,
                'delivery_slip' => 'LS-001',
            ]);
            $id = $goodsIn->id;
        });
        return $id;
    }

    private function haccpPayload(): array
    {
        return [
            'view_control' => [
                'is_truck_clean'       => true,
                'is_packaging_clean'   => true,
                'is_damaged'           => false,
                'is_labeled_correctly' => true,
                'is_mhd_correct'       => true,
                'is_looking_typically' => true,
            ],
            'temperature_cargo'         => 4.5,
            'temperature_between_goods' => 5.2,
        ];
    }

    public function test_goods_in_show_includes_haccp_key(): void
    {
        $goodsInId = $this->makeGoodsIn();

        $this->asManager()->getJson("/api/goods-in/{$goodsInId}")
            ->assertStatus(200)
            ->assertJsonPath('data.haccp', null);
    }
}
