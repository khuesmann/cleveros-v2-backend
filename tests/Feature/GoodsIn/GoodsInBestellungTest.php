<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticlePackagingName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\CompanySetting;
use App\Models\DeliveryNoteTemplate;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GoodsInBestellungTest extends TestCase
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
            $supplier    = Supplier::create(['name' => 'Test Supplier GmbH']);
            $packaging   = ArticlePackagingName::create(['name' => 'Karton']);
            $artName     = ArticleName::create(['name' => 'Erdbeerpüree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article     = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'packaging_name_id' => $packaging->id,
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

    public function test_downloads_pdf_when_template_assigned(): void
    {
        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            $template = DeliveryNoteTemplate::create(['name' => 'Main', 'is_default' => false]);
            $goodsIn  = GoodsIn::create([
                'supplier_id'               => $this->supplierId,
                'status_id'                 => $this->openStatusId,
                'planned_delivery_date'     => '2026-06-10',
                'delivery_note_template_id' => $template->id,
            ]);
            GoodsInArticle::create([
                'goods_in_id'            => $goodsIn->id,
                'article_id'             => $this->articleId,
                'amount_of_units'        => 20,
                'delivered_quantity'     => 500,
                'units_per_storage_area' => 1,
            ]);
            $goodsInId = $goodsIn->id;
        });

        $response = $this->asManager()->get("/api/goods-in/{$goodsInId}/bestellung");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_uses_default_template_when_none_assigned(): void
    {
        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            DeliveryNoteTemplate::create(['name' => 'Default', 'is_default' => true]);
            $goodsIn = GoodsIn::create([
                'supplier_id'           => $this->supplierId,
                'status_id'             => $this->openStatusId,
                'planned_delivery_date' => '2026-06-10',
            ]);
            GoodsInArticle::create([
                'goods_in_id'            => $goodsIn->id,
                'article_id'             => $this->articleId,
                'amount_of_units'        => 10,
                'delivered_quantity'     => 250,
                'units_per_storage_area' => 1,
            ]);
            $goodsInId = $goodsIn->id;
        });

        $response = $this->asManager()->get("/api/goods-in/{$goodsInId}/bestellung");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_returns_422_when_no_template_and_no_default(): void
    {
        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            $goodsIn   = GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ]);
            $goodsInId = $goodsIn->id;
        });

        $this->asManager()->get("/api/goods-in/{$goodsInId}/bestellung")
            ->assertStatus(422)
            ->assertJsonPath('message', 'No delivery note template assigned.');
    }

    public function test_uses_company_logo_when_set(): void
    {
        Storage::fake('public');

        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            $logo = UploadedFile::fake()->image('company-logo.png');
            $path = Storage::disk('public')->putFileAs('tenants/test/company', $logo, 'logo.png');
            CompanySetting::firstOrCreate([])->update(['logo_path' => $path]);

            DeliveryNoteTemplate::create(['name' => 'Default', 'is_default' => true]);
            $goodsIn = GoodsIn::create([
                'supplier_id'           => $this->supplierId,
                'status_id'             => $this->openStatusId,
                'planned_delivery_date' => '2026-06-10',
            ]);
            GoodsInArticle::create([
                'goods_in_id'            => $goodsIn->id,
                'article_id'             => $this->articleId,
                'amount_of_units'        => 10,
                'delivered_quantity'     => 250,
                'units_per_storage_area' => 1,
            ]);
            $goodsInId = $goodsIn->id;
        });

        $response = $this->asManager()->get("/api/goods-in/{$goodsInId}/bestellung");
        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }
}
