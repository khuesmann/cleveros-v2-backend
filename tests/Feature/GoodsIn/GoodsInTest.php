<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\DeliveryNoteTemplate;
use App\Models\GoodsIn;
use App\Models\GoodsInStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsInTest extends TestCase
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

            $base        = ArticleBaseType::create(['name' => 'Fruit']);
            $type        = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType     = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $supplier    = Supplier::create(['name' => 'Test Supplier']);
            $artName     = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article     = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);

            $openStatus = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            GoodsInStatus::firstOrCreate(['code' => 'warehoused'], ['name' => 'Warehoused']);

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

    public function test_can_create_goods_in(): void
    {
        $response = $this->asManager()->postJson('/api/goods-in', [
            'supplier_id'           => $this->supplierId,
            'planned_delivery_date' => '2026-05-01',
            'articles'              => [
                [
                    'article_id'             => $this->articleId,
                    'lot_number'             => 'LOT-2026-001',
                    'mhd'                    => '2027-01-31',
                    'delivered_quantity'     => 500.000,
                    'amount_of_units'        => 20,
                    'units_per_storage_area' => 1,
                ],
            ],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.status.code', 'open')
            ->assertJsonPath('data.articles.0.lot_number', 'LOT-2026-001')
            ->assertJsonPath('data.articles.0.mhd', '2027-01-31');
    }

    public function test_can_list_goods_ins(): void
    {
        $this->tenant->run(function () {
            GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ]);
        });

        $this->asManager()->getJson('/api/goods-in')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_goods_in(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->getJson("/api/goods-in/{$id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $id)
            ->assertJsonStructure(['data' => ['supplier', 'status', 'articles']]);
    }

    public function test_can_update_goods_in_metadata(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->patchJson("/api/goods-in/{$id}", [
            'delivery_slip' => 'SLIP-12345',
            'comment'       => 'Arrived on time',
        ])->assertStatus(200)
          ->assertJsonPath('data.delivery_slip', 'SLIP-12345');
    }

    public function test_store_accepts_delivery_note_template_id(): void
    {
        $templateId = null;
        $this->tenant->run(function () use (&$templateId) {
            $templateId = DeliveryNoteTemplate::create(['name' => 'Main', 'is_default' => false])->id;
        });

        $response = $this->asManager()->postJson('/api/goods-in', [
            'supplier_id'                => $this->supplierId,
            'delivery_note_template_id'  => $templateId,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.delivery_note_template_id', $templateId);
    }

    public function test_update_accepts_delivery_note_template_id(): void
    {
        $id = null;
        $templateId = null;
        $this->tenant->run(function () use (&$id, &$templateId) {
            $id = GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ])->id;
            $templateId = DeliveryNoteTemplate::create(['name' => 'Main', 'is_default' => false])->id;
        });

        $this->asManager()->patchJson("/api/goods-in/{$id}", [
            'delivery_note_template_id' => $templateId,
        ])->assertStatus(200)
          ->assertJsonPath('data.delivery_note_template_id', $templateId);
    }

    public function test_can_delete_goods_in(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->deleteJson("/api/goods-in/{$id}")->assertStatus(204);
    }

    public function test_can_advance_status_to_warehoused(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ])->id;
        });

        $this->asManager()->postJson("/api/goods-in/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.status.code', 'warehoused');
    }
}
