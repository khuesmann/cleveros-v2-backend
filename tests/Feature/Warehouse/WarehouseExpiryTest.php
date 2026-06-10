<?php

namespace Tests\Feature\Warehouse;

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
use App\Models\Warehouse;
use App\Models\WarehouseColumn;
use App\Models\WarehouseItem;
use App\Models\WarehouseRow;
use App\Models\WarehouseSlot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WarehouseExpiryTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $articleId;
    private int $supplierId;
    private int $statusId;
    private int $slotId;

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

            $base       = ArticleBaseType::create(['name' => 'Fruit']);
            $type       = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType    = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $supplier   = Supplier::create(['name' => 'Test Supplier']);
            $artName    = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article    = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);
            $status = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);

            $w    = Warehouse::create(['slug' => 'wh', 'name' => 'Main', 'sort_number' => 1, 'is_external' => false]);
            $row  = WarehouseRow::create(['warehouse_id' => $w->id, 'name' => 'R1', 'sort_number' => 1]);
            $col  = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C1', 'sort_number' => 1]);
            $slot = WarehouseSlot::create(['warehouse_column_id' => $col->id, 'name' => 'S1', 'code' => 'A1']);

            $this->articleId  = $article->id;
            $this->supplierId = $supplier->id;
            $this->statusId   = $status->id;
            $this->slotId     = $slot->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function makeWarehouseItem(string|null $mhd): void
    {
        $this->tenant->run(function () use ($mhd) {
            $goodsIn = GoodsIn::create(['supplier_id' => $this->supplierId, 'status_id' => $this->statusId]);
            $gia = GoodsInArticle::create([
                'goods_in_id'            => $goodsIn->id,
                'article_id'             => $this->articleId,
                'delivered_quantity'     => 100,
                'amount_of_units'        => 4,
                'units_per_storage_area' => 1,
                'mhd'                    => $mhd,
            ]);
            WarehouseItem::create([
                'warehouse_slot_id' => $this->slotId,
                'item_type'         => GoodsInArticle::class,
                'item_id'           => $gia->id,
                'amount'            => 100,
            ]);
        });
    }

    public function test_expiry_endpoint_returns_expired_and_expiring_buckets(): void
    {
        Carbon::setTestNow('2026-06-10');

        $this->makeWarehouseItem('2026-06-09'); // expired: yesterday
        $this->makeWarehouseItem('2026-06-20'); // expiring: 10 days out (within 30-day window)
        $this->makeWarehouseItem('2026-07-20'); // outside window: 40 days out
        $this->makeWarehouseItem(null);          // no mhd: excluded

        $response = $this->asManager()->getJson('/api/warehouse/expiry?days=30');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'expired')
            ->assertJsonCount(1, 'expiring')
            ->assertJsonPath('expired.0.mhd', '2026-06-09')
            ->assertJsonPath('expiring.0.mhd', '2026-06-20');

        Carbon::setTestNow();
    }

    public function test_expiry_endpoint_defaults_to_30_days(): void
    {
        Carbon::setTestNow('2026-06-10');

        $this->makeWarehouseItem('2026-07-09'); // exactly 29 days out — inside default window
        $this->makeWarehouseItem('2026-07-11'); // 31 days out — outside default window

        $response = $this->asManager()->getJson('/api/warehouse/expiry');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'expiring');

        Carbon::setTestNow();
    }

    public function test_expiry_response_includes_location_fields(): void
    {
        Carbon::setTestNow('2026-06-10');

        $this->makeWarehouseItem('2026-06-09');

        $response = $this->asManager()->getJson('/api/warehouse/expiry?days=30');

        $response->assertStatus(200)
            ->assertJsonPath('expired.0.slot_code', 'A1')
            ->assertJsonPath('expired.0.warehouse_name', 'Main')
            ->assertJsonPath('expired.0.article_name', 'Puree');

        Carbon::setTestNow();
    }

    public function test_expiry_results_are_sorted_by_mhd_ascending(): void
    {
        Carbon::setTestNow('2026-06-10');

        $this->makeWarehouseItem('2026-06-08');
        $this->makeWarehouseItem('2026-06-05');
        $this->makeWarehouseItem('2026-06-01');

        $response = $this->asManager()->getJson('/api/warehouse/expiry?days=30');

        $response->assertStatus(200)
            ->assertJsonPath('expired.0.mhd', '2026-06-01')
            ->assertJsonPath('expired.1.mhd', '2026-06-05')
            ->assertJsonPath('expired.2.mhd', '2026-06-08');

        Carbon::setTestNow();
    }
}
