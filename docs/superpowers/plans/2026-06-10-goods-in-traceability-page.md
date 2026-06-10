# Goods-In Traceability Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a dedicated Traceability page in the Goods In module with two tabs — Article (forward trace: raw material → orders → shipments) and Product (backward trace: finished product → orders → raw materials).

**Architecture:** URL-driven single page at `/goods-in/traceability` with query params persisting tab, search term, and selection state. Three new backend endpoints feed the page; the article trace detail reuses the existing `GoodsInArticleTraceController`. All logic lives in one `.vue` file.

**Tech Stack:** Laravel 12 (PHP), Nuxt 4 / Vue 3 (TypeScript), Tailwind CSS, `useApi` composable, `$fetch`

---

## File Map

**Create:**
- `app/Http/Controllers/GoodsIn/GoodsInArticleSearchController.php`
- `app/Http/Controllers/Traceability/ProductOrderSearchController.php`
- `app/Http/Controllers/Traceability/OrderTraceMaterialsController.php`
- `routes/traceability.php`
- `frontend/app/pages/goods-in/traceability.vue`
- `tests/Feature/GoodsIn/GoodsInArticleSearchTest.php`
- `tests/Feature/Traceability/ProductOrderSearchTest.php`
- `tests/Feature/Traceability/OrderTraceMaterialsTest.php`

**Modify:**
- `routes/goods-in.php` — add `/article-search` route before `/{goodsIn}`
- `routes/api.php` — register `routes/traceability.php`
- `frontend/app/components/GoodsInSidebar.vue` — add Traceability nav link
- `frontend/i18n/locales/en.json` — add `sidebar.goodsIn.traceability` key
- `frontend/i18n/locales/de.json` — add `sidebar.goodsIn.traceability` key

---

## Task 1: Article Search Endpoint

**Files:**
- Create: `app/Http/Controllers/GoodsIn/GoodsInArticleSearchController.php`
- Modify: `routes/goods-in.php`
- Test: `tests/Feature/GoodsIn/GoodsInArticleSearchTest.php`

- [ ] **Step 1: Write the failing tests**

```php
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
use App\Models\GoodsInStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsInArticleSearchTest extends TestCase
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

    private function seedArticleAndGoodsIn(string $articleName, string $articleNumber, string $lotNumber): void
    {
        $base     = ArticleBaseType::create(['name' => 'Base']);
        $type     = ArticleType::create(['name' => 'Type', 'base_type_id' => $base->id]);
        $subType  = ArticleSubType::create(['name' => 'Sub', 'type_id' => $type->id, 'is_brine' => false]);
        $supplier = Supplier::create(['name' => 'Supplier A']);
        $artName  = ArticleName::create(['name' => $articleName, 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
        $article  = Article::create([
            'article_number'    => $articleNumber,
            'supplier_id'       => $supplier->id,
            'article_name_id'   => $artName->id,
            'sub_type_id'       => $subType->id,
            'weight_primary'    => 10,
            'weight_unit'       => 'kg',
            'weight_conversion' => 1,
        ]);
        $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
        $goodsIn = GoodsIn::create(['supplier_id' => $supplier->id, 'status_id' => $status->id, 'delivery_date' => '2026-05-01']);
        GoodsInArticle::create([
            'goods_in_id'            => $goodsIn->id,
            'article_id'             => $article->id,
            'lot_number'             => $lotNumber,
            'mhd'                    => '2027-06-30',
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
        ]);
    }

    public function test_returns_articles_matching_article_name(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Strawberry Puree', 'ART-001', 'LOT-A'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=Strawberry')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.article_name', 'Strawberry Puree')
            ->assertJsonPath('data.0.article_number', 'ART-001')
            ->assertJsonPath('data.0.lot_number', 'LOT-A')
            ->assertJsonPath('data.0.supplier_name', 'Supplier A')
            ->assertJsonStructure(['data' => [['goods_in_article_id', 'goods_in_id', 'article_name', 'article_number', 'lot_number', 'mhd', 'delivered_quantity', 'weight_unit', 'supplier_name', 'delivery_date']]]);
    }

    public function test_returns_articles_matching_article_number(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Tomato Paste', 'ART-042', 'LOT-B'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=ART-042')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.article_number', 'ART-042');
    }

    public function test_returns_empty_when_no_match(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Carrot Juice', 'ART-099', 'LOT-C'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=Banana')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_returns_empty_for_query_shorter_than_two_chars(): void
    {
        $this->tenant->run(fn () => $this->seedArticleAndGoodsIn('Mango Puree', 'ART-010', 'LOT-D'));

        $this->asManager()->getJson('/api/goods-in/article-search?q=M')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
```

- [ ] **Step 2: Run tests to confirm they fail**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInArticleSearchTest.php
```

Expected: FAIL — controller class not found / route not defined

- [ ] **Step 3: Create the controller**

```php
<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GoodsInArticleSearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('goods_in_articles as gia')
            ->join('articles as a', 'a.id', '=', 'gia.article_id')
            ->join('article_names as an', 'an.id', '=', 'a.article_name_id')
            ->join('goods_ins as gi', 'gi.id', '=', 'gia.goods_in_id')
            ->join('suppliers as s', 's.id', '=', 'gi.supplier_id')
            ->where(function ($query) use ($q) {
                $query->where('an.name', 'like', "%{$q}%")
                      ->orWhere('a.article_number', 'like', "%{$q}%");
            })
            ->select(
                'gia.id as goods_in_article_id',
                'gia.goods_in_id',
                'an.name as article_name',
                'a.article_number',
                'a.weight_unit',
                'gia.lot_number',
                'gia.mhd',
                'gia.delivered_quantity',
                's.name as supplier_name',
                'gi.delivery_date'
            )
            ->orderByDesc('gi.delivery_date')
            ->limit(50)
            ->get();

        return response()->json(['data' => $rows]);
    }
}
```

- [ ] **Step 4: Register the route — add BEFORE `/{goodsIn}` in `routes/goods-in.php`**

Add this import at the top with the others:
```php
use App\Http\Controllers\GoodsIn\GoodsInArticleSearchController;
```

Add this line inside the middleware group, BEFORE `Route::get('/{goodsIn}', ...)`:
```php
Route::get('/article-search',               [GoodsInArticleSearchController::class, 'index']);
```

- [ ] **Step 5: Run tests to confirm they pass**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInArticleSearchTest.php
```

Expected: 4 tests, 4 passed

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/GoodsIn/GoodsInArticleSearchController.php routes/goods-in.php tests/Feature/GoodsIn/GoodsInArticleSearchTest.php
git commit -m "feat: add goods-in article search endpoint"
```

---

## Task 2: Product Order Search Endpoint

**Files:**
- Create: `routes/traceability.php`
- Create: `app/Http/Controllers/Traceability/ProductOrderSearchController.php`
- Modify: `routes/api.php`
- Test: `tests/Feature/Traceability/ProductOrderSearchTest.php`

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature\Traceability;

use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductOrderSearchTest extends TestCase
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

    private function seedProductAndOrder(string $productName, string $productNumber, string $orderNumber): void
    {
        $product   = Product::create(['product_number' => $productNumber, 'name' => $productName, 'weight_primary' => 0.5, 'mhd_days' => 14]);
        Order::create(['order_number' => $orderNumber, 'product_id' => $product->id, 'planned_quantity_units' => 100, 'planned_quantity_kg' => 50]);
    }

    public function test_returns_orders_matching_product_name(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Strawberry Yoghurt', 'PROD-001', 'ORD-001'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=Strawberry')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_name', 'Strawberry Yoghurt')
            ->assertJsonPath('data.0.order_number', 'ORD-001')
            ->assertJsonStructure(['data' => [['order_id', 'order_number', 'product_id', 'product_name', 'product_number']]]);
    }

    public function test_returns_orders_matching_product_number(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Tomato Sauce', 'PROD-099', 'ORD-002'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=PROD-099')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_number', 'PROD-099');
    }

    public function test_returns_empty_when_no_match(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Apple Jam', 'PROD-010', 'ORD-003'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=Banana')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }

    public function test_returns_empty_for_query_shorter_than_two_chars(): void
    {
        $this->tenant->run(fn () => $this->seedProductAndOrder('Mango Chutney', 'PROD-020', 'ORD-004'));

        $this->asManager()->getJson('/api/traceability/product-orders?q=M')
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
```

- [ ] **Step 2: Run tests to confirm they fail**

```bash
php artisan test tests/Feature/Traceability/ProductOrderSearchTest.php
```

Expected: FAIL — route not defined

- [ ] **Step 3: Create the controller directory and controller**

```bash
mkdir -p app/Http/Controllers/Traceability
```

```php
<?php

namespace App\Http\Controllers\Traceability;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductOrderSearchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = (string) $request->query('q', '');

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $rows = DB::table('orders as o')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->where(function ($query) use ($q) {
                $query->where('p.name', 'like', "%{$q}%")
                      ->orWhere('p.product_number', 'like', "%{$q}%");
            })
            ->select(
                'o.id as order_id',
                'o.order_number',
                'p.id as product_id',
                'p.name as product_name',
                'p.product_number'
            )
            ->orderByDesc('o.id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $rows]);
    }
}
```

- [ ] **Step 4: Create `routes/traceability.php`**

```php
<?php

use App\Http\Controllers\Traceability\OrderTraceMaterialsController;
use App\Http\Controllers\Traceability\ProductOrderSearchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('traceability')->group(function () {
    Route::get('/product-orders',            [ProductOrderSearchController::class, 'index']);
    Route::get('/orders/{order}/materials',  [OrderTraceMaterialsController::class, 'show']);
});
```

- [ ] **Step 5: Register the routes file in `routes/api.php`**

Add inside the `Route::middleware(['tenancy'])` group, after the `routes/goods-in.php` line:
```php
Route::group([], base_path('routes/traceability.php'));
```

- [ ] **Step 6: Run tests to confirm they pass**

```bash
php artisan test tests/Feature/Traceability/ProductOrderSearchTest.php
```

Expected: 4 tests, 4 passed

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Traceability/ProductOrderSearchController.php routes/traceability.php routes/api.php tests/Feature/Traceability/ProductOrderSearchTest.php
git commit -m "feat: add traceability product-order search endpoint"
```

---

## Task 3: Order Trace Materials Endpoint

**Files:**
- Create: `app/Http/Controllers/Traceability/OrderTraceMaterialsController.php`
- Test: `tests/Feature/Traceability/OrderTraceMaterialsTest.php`

- [ ] **Step 1: Write the failing tests**

```php
<?php

namespace Tests\Feature\Traceability;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderTraceMaterialsTest extends TestCase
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

    private function seedFullChain(): array
    {
        $base     = ArticleBaseType::create(['name' => 'Fruit']);
        $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
        $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
        $supplier = Supplier::create(['name' => 'Berry Farm']);
        $artName  = ArticleName::create(['name' => 'Strawberry Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
        $article  = Article::create([
            'article_number'    => 'ART-001',
            'supplier_id'       => $supplier->id,
            'article_name_id'   => $artName->id,
            'sub_type_id'       => $subType->id,
            'weight_primary'    => 10,
            'weight_unit'       => 'kg',
            'weight_conversion' => 1,
        ]);
        $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
        $goodsIn = GoodsIn::create(['supplier_id' => $supplier->id, 'status_id' => $status->id, 'delivery_date' => '2026-04-01']);
        $gia     = GoodsInArticle::create([
            'goods_in_id'            => $goodsIn->id,
            'article_id'             => $article->id,
            'lot_number'             => 'LOT-001',
            'mhd'                    => '2027-06-30',
            'delivered_quantity'     => 100,
            'amount_of_units'        => 4,
            'units_per_storage_area' => 1,
        ]);

        $product    = Product::create(['product_number' => 'PROD-001', 'name' => 'Strawberry Yoghurt', 'weight_primary' => 0.5, 'mhd_days' => 14]);
        $shiftType  = ShiftType::firstOrCreate(['code' => 'early'], ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 30]);
        $shiftState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);
        $order      = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id, 'planned_quantity_units' => 100, 'planned_quantity_kg' => 50]);
        $shiftItem  = ShiftItem::create(['order_id' => $order->id, 'shift_type_id' => $shiftType->id, 'shift_state_id' => $shiftState->id, 'shift_date' => '2026-04-10']);

        $sidaId = DB::table('shift_item_documentation_articles')->insertGetId([
            'shift_item_id'   => $shiftItem->id,
            'article_name_id' => $artName->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
        DB::table('shift_item_documentation_article_goods_in_articles')->insert([
            'shift_item_documentation_article_id' => $sidaId,
            'goods_in_article_id'                 => $gia->id,
            'created_at'                          => now(),
            'updated_at'                          => now(),
        ]);

        return ['order' => $order, 'gia' => $gia, 'supplier' => $supplier, 'goodsIn' => $goodsIn];
    }

    public function test_returns_materials_used_in_order(): void
    {
        $orderId = $this->tenant->run(function () {
            $data = $this->seedFullChain();
            return $data['order']->id;
        });

        $this->asManager()->getJson("/api/traceability/orders/{$orderId}/materials")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.article_name', 'Strawberry Puree')
            ->assertJsonPath('data.0.article_number', 'ART-001')
            ->assertJsonPath('data.0.lot_number', 'LOT-001')
            ->assertJsonPath('data.0.supplier_name', 'Berry Farm')
            ->assertJsonPath('data.0.delivery_date', '2026-04-01')
            ->assertJsonStructure(['data' => [['goods_in_article_id', 'goods_in_id', 'article_name', 'article_number', 'lot_number', 'mhd', 'supplier_name', 'delivery_date']]]);
    }

    public function test_returns_empty_when_order_has_no_production_records(): void
    {
        $orderId = $this->tenant->run(function () {
            $product = Product::create(['product_number' => 'PROD-002', 'name' => 'Plain Yoghurt', 'weight_primary' => 0.5, 'mhd_days' => 14]);
            $order   = Order::create(['order_number' => 'ORD-002', 'product_id' => $product->id, 'planned_quantity_units' => 50, 'planned_quantity_kg' => 25]);
            return $order->id;
        });

        $this->asManager()->getJson("/api/traceability/orders/{$orderId}/materials")
            ->assertStatus(200)
            ->assertJsonCount(0, 'data');
    }
}
```

- [ ] **Step 2: Run tests to confirm they fail**

```bash
php artisan test tests/Feature/Traceability/OrderTraceMaterialsTest.php
```

Expected: FAIL — controller class not found

- [ ] **Step 3: Create the controller**

```php
<?php

namespace App\Http\Controllers\Traceability;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OrderTraceMaterialsController extends Controller
{
    public function show(Order $order): JsonResponse
    {
        $rows = DB::table('shift_items as si')
            ->join('shift_item_documentation_articles as sida', 'sida.shift_item_id', '=', 'si.id')
            ->join('shift_item_documentation_article_goods_in_articles as sidagia', 'sidagia.shift_item_documentation_article_id', '=', 'sida.id')
            ->join('goods_in_articles as gia', 'gia.id', '=', 'sidagia.goods_in_article_id')
            ->join('goods_ins as gi', 'gi.id', '=', 'gia.goods_in_id')
            ->join('suppliers as s', 's.id', '=', 'gi.supplier_id')
            ->join('articles as a', 'a.id', '=', 'gia.article_id')
            ->join('article_names as an', 'an.id', '=', 'a.article_name_id')
            ->where('si.order_id', $order->id)
            ->select(
                'gia.id as goods_in_article_id',
                'gia.goods_in_id',
                'an.name as article_name',
                'a.article_number',
                'gia.lot_number',
                'gia.mhd',
                's.name as supplier_name',
                'gi.delivery_date'
            )
            ->distinct()
            ->get();

        return response()->json(['data' => $rows]);
    }
}
```

- [ ] **Step 4: Run tests to confirm they pass**

```bash
php artisan test tests/Feature/Traceability/OrderTraceMaterialsTest.php
```

Expected: 2 tests, 2 passed

- [ ] **Step 5: Run the full test suite to check for regressions**

```bash
php artisan test
```

Expected: All existing tests still pass

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Traceability/OrderTraceMaterialsController.php tests/Feature/Traceability/OrderTraceMaterialsTest.php
git commit -m "feat: add order trace-materials endpoint"
```

---

## Task 4: Sidebar & i18n

**Files:**
- Modify: `frontend/app/components/GoodsInSidebar.vue`
- Modify: `frontend/i18n/locales/en.json`
- Modify: `frontend/i18n/locales/de.json`

- [ ] **Step 1: Add i18n keys to `frontend/i18n/locales/en.json`**

Inside `"sidebar" > "goodsIn"`, add `"traceability"` after `"allDeliveries"`:
```json
"traceability": "Traceability"
```

- [ ] **Step 2: Add i18n key to `frontend/i18n/locales/de.json`**

Inside `"sidebar" > "goodsIn"`, add `"traceability"` after `"allDeliveries"`:
```json
"traceability": "Rückverfolgbarkeit"
```

- [ ] **Step 3: Add the nav link to `GoodsInSidebar.vue`**

In the `sections` computed, add a new item inside the `deliveries` section items array, after `allDeliveries`:
```ts
{ label: t('sidebar.goodsIn.traceability'), to: '/goods-in/traceability' },
```

The complete `deliveries` section becomes:
```ts
{
  key: 'deliveries',
  label: t('sidebar.goodsIn.deliveries'),
  items: [
    { label: t('sidebar.goodsIn.openDeliveries'), to: '/goods-in/open' },
    { label: t('sidebar.goodsIn.allDeliveries'),  to: '/goods-in' },
    { label: t('sidebar.goodsIn.traceability'),   to: '/goods-in/traceability' },
  ],
},
```

- [ ] **Step 4: Commit**

```bash
git add frontend/app/components/GoodsInSidebar.vue frontend/i18n/locales/en.json frontend/i18n/locales/de.json
git commit -m "feat: add traceability link to goods-in sidebar"
```

---

## Task 5: Traceability Page — Article Tab

**Files:**
- Create: `frontend/app/pages/goods-in/traceability.vue`

- [ ] **Step 1: Create the page with article tab functionality**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Traceability' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface ArticleSearchResult {
  goods_in_article_id: number
  goods_in_id:         number
  article_name:        string
  article_number:      string
  weight_unit:         string
  lot_number:          string | null
  mhd:                 string | null
  delivered_quantity:  number
  supplier_name:       string
  delivery_date:       string | null
}

interface TraceWarehouse {
  amount:         number
  reserved:       number
  blocked:        number
  slot:           string | null
  warehouse_id:   number | null
  warehouse_name: string | null
  row:            string | null
  column:         string | null
}

interface TraceGoodsOut {
  goods_out_id: number
  delivery_at:  string | null
  customer:     string
}

interface TraceOrder {
  order_id:     number
  order_number: string
  product_name: string
  shift_date:   string
  goods_outs:   TraceGoodsOut[]
}

interface ArticleTraceResult {
  article_name:       string | null
  article_number:     string | null
  lot_number:         string | null
  mhd:                string | null
  delivered_quantity: number
  weight_unit:        string | null
  warehouse:          TraceWarehouse | null
  orders:             TraceOrder[]
}

interface ProductOrderResult {
  order_id:       number
  order_number:   string
  product_id:     number
  product_name:   string
  product_number: string
}

interface OrderMaterial {
  goods_in_article_id: number
  goods_in_id:         number
  article_name:        string
  article_number:      string
  lot_number:          string | null
  mhd:                 string | null
  supplier_name:       string
  delivery_date:       string | null
}

// ─── URL state ────────────────────────────────────────────────────────────────

const route  = useRoute()
const router = useRouter()
const api    = useApi()

function updateQuery(patch: Record<string, string | number | undefined>) {
  router.replace({ query: { ...route.query, ...patch } })
}

const activeTab = computed<string>(() => (route.query.tab as string) || 'article')
const q         = computed<string>(() => (route.query.q as string) || '')
const giaId     = computed<number | null>(() => route.query.gia_id ? Number(route.query.gia_id) : null)
const giId      = computed<number | null>(() => route.query.gi_id  ? Number(route.query.gi_id)  : null)
const orderId   = computed<number | null>(() => route.query.order_id ? Number(route.query.order_id) : null)

function setTab(tab: string) {
  updateQuery({ tab, q: undefined, gia_id: undefined, gi_id: undefined, order_id: undefined })
  articleResults.value = []
  articleTrace.value   = null
  orderResults.value   = []
  orderMaterials.value = []
  searchInput.value    = ''
}

// ─── Article tab state ────────────────────────────────────────────────────────

const articleResults  = ref<ArticleSearchResult[]>([])
const articleLoading  = ref(false)
const articleTrace    = ref<ArticleTraceResult | null>(null)
const traceLoading    = ref(false)
const selectedGiaId   = ref<number | null>(giaId.value)

async function searchArticles(query: string) {
  if (query.length < 2) { articleResults.value = []; return }
  articleLoading.value = true
  try {
    const res = await api.get<{ data: ArticleSearchResult[] }>(`/api/goods-in/article-search?q=${encodeURIComponent(query)}`)
    articleResults.value = res.data ?? []
  } finally {
    articleLoading.value = false
  }
}

async function selectArticle(result: ArticleSearchResult) {
  selectedGiaId.value = result.goods_in_article_id
  updateQuery({ gia_id: result.goods_in_article_id, gi_id: result.goods_in_id })
  traceLoading.value = true
  articleTrace.value = null
  try {
    const res = await api.get<{ data: ArticleTraceResult }>(`/api/goods-in/${result.goods_in_id}/articles/${result.goods_in_article_id}/trace`)
    articleTrace.value = res.data
  } finally {
    traceLoading.value = false
  }
}

// ─── Product tab state ────────────────────────────────────────────────────────

const orderResults     = ref<ProductOrderResult[]>([])
const orderLoading     = ref(false)
const orderMaterials   = ref<OrderMaterial[]>([])
const materialsLoading = ref(false)
const selectedOrderId  = ref<number | null>(orderId.value)

async function searchOrders(query: string) {
  if (query.length < 2) { orderResults.value = []; return }
  orderLoading.value = true
  try {
    const res = await api.get<{ data: ProductOrderResult[] }>(`/api/traceability/product-orders?q=${encodeURIComponent(query)}`)
    orderResults.value = res.data ?? []
  } finally {
    orderLoading.value = false
  }
}

async function selectOrder(order: ProductOrderResult) {
  if (selectedOrderId.value === order.order_id) {
    selectedOrderId.value = null
    updateQuery({ order_id: undefined })
    orderMaterials.value  = []
    return
  }
  selectedOrderId.value = order.order_id
  updateQuery({ order_id: order.order_id })
  materialsLoading.value = true
  orderMaterials.value   = []
  try {
    const res = await api.get<{ data: OrderMaterial[] }>(`/api/traceability/orders/${order.order_id}/materials`)
    orderMaterials.value = res.data ?? []
  } finally {
    materialsLoading.value = false
  }
}

// ─── Search input (shared, driven by tab) ────────────────────────────────────

const searchInput = ref(q.value)

let searchTimer: ReturnType<typeof setTimeout>
watch(searchInput, (val) => {
  updateQuery({ q: val || undefined, gia_id: undefined, gi_id: undefined, order_id: undefined })
  selectedGiaId.value   = null
  selectedOrderId.value = null
  articleTrace.value    = null
  orderMaterials.value  = []
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    if (activeTab.value === 'article') searchArticles(val)
    else searchOrders(val)
  }, 300)
})

// ─── Restore from URL on load ─────────────────────────────────────────────────

onMounted(async () => {
  if (q.value.length >= 2) {
    if (activeTab.value === 'article') {
      await searchArticles(q.value)
      if (giaId.value && giId.value) {
        const match = articleResults.value.find(r => r.goods_in_article_id === giaId.value)
        if (match) await selectArticle(match)
      }
    } else {
      await searchOrders(q.value)
      if (orderId.value) {
        const match = orderResults.value.find(r => r.order_id === orderId.value)
        if (match) await selectOrder(match)
      }
    }
  }
})
</script>

<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">
    <main class="flex-1 overflow-auto p-8">
      <div class="max-w-4xl mx-auto space-y-6">

        <!-- Header -->
        <div>
          <h1 class="text-xl font-semibold text-slate-900">Traceability</h1>
          <p class="text-sm text-slate-500 mt-1">Trace raw materials to shipments, or products back to their ingredients.</p>
        </div>

        <!-- Tabs -->
        <div class="flex gap-1 bg-slate-100 p-1 rounded-lg w-fit">
          <button
            v-for="tab in [{ key: 'article', label: 'Article (forward)' }, { key: 'product', label: 'Product (backward)' }]"
            :key="tab.key"
            @click="setTab(tab.key)"
            class="px-4 py-1.5 text-sm font-medium rounded-md transition-colors"
            :class="activeTab === tab.key ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-700'"
          >{{ tab.label }}</button>
        </div>

        <!-- Search input -->
        <div class="relative max-w-sm">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <input
            v-model="searchInput"
            type="text"
            :placeholder="activeTab === 'article' ? 'Article name or number…' : 'Product name or number…'"
            class="w-full pl-9 pr-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500 bg-white"
          />
        </div>

        <!-- ── ARTICLE TAB ── -->
        <template v-if="activeTab === 'article'">

          <!-- Results list -->
          <div v-if="articleLoading" class="space-y-2">
            <div v-for="i in 3" :key="i" class="h-14 bg-white border border-slate-200 rounded-lg animate-pulse" />
          </div>

          <div v-else-if="articleResults.length" class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div
              v-for="result in articleResults"
              :key="result.goods_in_article_id"
              @click="selectArticle(result)"
              class="flex items-center justify-between px-4 py-3 border-b border-slate-100 last:border-0 cursor-pointer transition-colors"
              :class="selectedGiaId === result.goods_in_article_id ? 'bg-blue-50' : 'hover:bg-slate-50'"
            >
              <div>
                <p class="text-sm font-medium text-slate-900">{{ result.article_name }}</p>
                <p class="text-xs text-slate-500">
                  {{ result.article_number }}
                  <template v-if="result.lot_number"> &middot; Lot {{ result.lot_number }}</template>
                  <template v-if="result.mhd"> &middot; MHD {{ result.mhd }}</template>
                </p>
              </div>
              <div class="text-right text-xs text-slate-500 shrink-0 ml-4">
                <p>{{ result.supplier_name }}</p>
                <p>{{ result.delivery_date ?? '—' }}</p>
              </div>
            </div>
          </div>

          <p v-else-if="searchInput.length >= 2 && !articleLoading" class="text-sm text-slate-400">No articles found.</p>

          <!-- Trace result -->
          <div v-if="traceLoading" class="h-32 bg-white border border-slate-200 rounded-xl animate-pulse" />

          <div v-else-if="articleTrace" class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <!-- Article header -->
            <div class="px-5 py-4 border-b border-slate-100 bg-slate-50">
              <p class="font-semibold text-slate-800">{{ articleTrace.article_name }}</p>
              <p class="text-xs text-slate-500 mt-0.5">
                {{ articleTrace.article_number }}
                <template v-if="articleTrace.lot_number"> &middot; Lot {{ articleTrace.lot_number }}</template>
                <template v-if="articleTrace.mhd"> &middot; MHD {{ articleTrace.mhd }}</template>
                <template v-if="articleTrace.weight_unit"> &middot; {{ articleTrace.delivered_quantity }} {{ articleTrace.weight_unit }}</template>
              </p>
            </div>

            <!-- Warehouse -->
            <div v-if="articleTrace.warehouse" class="px-5 py-3 border-b border-slate-100 text-sm">
              <span class="text-slate-500">In warehouse:</span>
              <span class="ml-2 text-slate-900 font-medium">{{ articleTrace.warehouse.amount }} remaining</span>
              <span v-if="articleTrace.warehouse.warehouse_name" class="ml-2 text-slate-500">@ {{ articleTrace.warehouse.warehouse_name }}</span>
            </div>

            <!-- Orders -->
            <div v-if="articleTrace.orders.length === 0" class="px-5 py-8 text-center text-sm text-slate-400">
              Not used in any production order yet.
            </div>

            <template v-else>
              <div
                v-for="order in articleTrace.orders"
                :key="order.order_id"
                class="px-5 py-4 border-b border-slate-100 last:border-0"
              >
                <div class="flex items-center justify-between mb-2">
                  <div>
                    <p class="text-sm font-medium text-slate-900">{{ order.order_number }}</p>
                    <p class="text-xs text-slate-500">{{ order.product_name }} &middot; {{ order.shift_date }}</p>
                  </div>
                </div>
                <div v-if="order.goods_outs.length" class="mt-2 pl-3 border-l-2 border-slate-200 space-y-1">
                  <p class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Shipped to</p>
                  <div v-for="go in order.goods_outs" :key="go.goods_out_id" class="text-xs text-slate-600">
                    {{ go.customer }} <span class="text-slate-400">&middot; {{ go.delivery_at ?? '—' }}</span>
                  </div>
                </div>
                <p v-else class="text-xs text-slate-400 mt-1 pl-3">No shipments recorded.</p>
              </div>
            </template>
          </div>

        </template>

        <!-- ── PRODUCT TAB ── -->
        <template v-else>

          <!-- Results list -->
          <div v-if="orderLoading" class="space-y-2">
            <div v-for="i in 3" :key="i" class="h-14 bg-white border border-slate-200 rounded-lg animate-pulse" />
          </div>

          <div v-else-if="orderResults.length" class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div v-for="order in orderResults" :key="order.order_id">
              <div
                @click="selectOrder(order)"
                class="flex items-center justify-between px-4 py-3 border-b border-slate-100 cursor-pointer transition-colors"
                :class="selectedOrderId === order.order_id ? 'bg-blue-50' : 'hover:bg-slate-50'"
              >
                <div>
                  <p class="text-sm font-medium text-slate-900">{{ order.order_number }}</p>
                  <p class="text-xs text-slate-500">{{ order.product_name }} &middot; {{ order.product_number }}</p>
                </div>
                <svg
                  class="w-4 h-4 text-slate-400 transition-transform shrink-0"
                  :class="selectedOrderId === order.order_id ? 'rotate-180' : ''"
                  fill="none" viewBox="0 0 24 24" stroke="currentColor"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
              </div>

              <!-- Inline materials panel -->
              <div v-if="selectedOrderId === order.order_id" class="border-b border-slate-100 bg-slate-50 px-5 py-4">
                <div v-if="materialsLoading" class="h-12 bg-slate-200 rounded animate-pulse" />
                <p v-else-if="orderMaterials.length === 0" class="text-sm text-slate-400">No production records found for this order.</p>
                <table v-else class="w-full text-xs">
                  <thead>
                    <tr class="text-left text-slate-500">
                      <th class="pb-2 font-medium">Article</th>
                      <th class="pb-2 font-medium">Lot</th>
                      <th class="pb-2 font-medium">MHD</th>
                      <th class="pb-2 font-medium">Supplier</th>
                      <th class="pb-2 font-medium">Delivery</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-100">
                    <tr v-for="mat in orderMaterials" :key="mat.goods_in_article_id" class="text-slate-700">
                      <td class="py-1.5">
                        <p class="font-medium">{{ mat.article_name }}</p>
                        <p class="text-slate-400">{{ mat.article_number }}</p>
                      </td>
                      <td class="py-1.5">{{ mat.lot_number ?? '—' }}</td>
                      <td class="py-1.5">{{ mat.mhd ?? '—' }}</td>
                      <td class="py-1.5">{{ mat.supplier_name }}</td>
                      <td class="py-1.5">{{ mat.delivery_date ?? '—' }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <p v-else-if="searchInput.length >= 2 && !orderLoading" class="text-sm text-slate-400">No orders found.</p>

        </template>

      </div>
    </main>
  </div>
</template>
```

- [ ] **Step 2: Commit**

```bash
git add frontend/app/pages/goods-in/traceability.vue
git commit -m "feat: add goods-in traceability page with article and product tabs"
```

---

## Task 6: Final verification

- [ ] **Step 1: Run the full backend test suite**

```bash
php artisan test
```

Expected: All tests pass including the three new test classes

- [ ] **Step 2: Start the frontend dev server and verify the page**

```bash
cd frontend && npm run dev
```

Open the app, navigate to Goods In → Traceability. Verify:
- Sidebar shows "Traceability" link
- Article tab: type an article name → results appear → click a result → trace displays with orders and shipments
- Product tab: type a product name → orders appear → click an order → materials expand inline
- Reload the page with `?tab=article&q=...&gia_id=...&gi_id=...` in the URL → state restores correctly
- Tab switch clears previous results and search input

- [ ] **Step 3: Commit if any frontend fixes were needed**

```bash
git add -p
git commit -m "fix: traceability page polish"
```
