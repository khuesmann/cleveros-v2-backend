# Goods-In Article Trace Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a "Trace" action to each article row on the Goods-In detail page that opens a modal showing warehouse stock, production orders, and goods-out shipments for that delivery — enabling food recall tracing.

**Architecture:** New backend endpoint `GET /api/goods-in/{goodsIn}/articles/{goodsInArticle}/trace` resolves the chain via raw DB queries (no ORM models for the documentation pivot tables). The frontend adds a trace modal to the existing goods-in detail page, lazy-fetching trace data when triggered.

**Tech Stack:** Laravel 13 / PHP 8.4 (backend), Nuxt 4 / Vue 3 (frontend), PHPUnit feature tests.

---

## File Map

| Action | File |
|--------|------|
| Create | `app/Http/Controllers/GoodsIn/GoodsInArticleTraceController.php` |
| Modify | `routes/goods-in.php` |
| Create | `tests/Feature/GoodsIn/GoodsInArticleTraceTest.php` |
| Modify | `frontend/app/pages/goods-in/[id].vue` |

---

## Task 1: Backend — Controller + Route

**Files:**
- Create: `app/Http/Controllers/GoodsIn/GoodsInArticleTraceController.php`
- Modify: `routes/goods-in.php`

- [ ] **Step 1: Create the controller**

Create `app/Http/Controllers/GoodsIn/GoodsInArticleTraceController.php`:

```php
<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class GoodsInArticleTraceController extends Controller
{
    public function show(GoodsIn $goodsIn, GoodsInArticle $goodsInArticle): JsonResponse
    {
        abort_if($goodsInArticle->goods_in_id !== $goodsIn->id, 404);

        $goodsInArticle->load(['article.articleName']);

        $orderRows = DB::table('shift_item_documentation_article_goods_in_articles as sidagia')
            ->join('shift_item_documentation_articles as sida', 'sida.id', '=', 'sidagia.shift_item_documentation_article_id')
            ->join('shift_items as si', 'si.id', '=', 'sida.shift_item_id')
            ->join('orders as o', 'o.id', '=', 'si.order_id')
            ->join('products as p', 'p.id', '=', 'o.product_id')
            ->where('sidagia.goods_in_article_id', $goodsInArticle->id)
            ->select('o.id as order_id', 'o.order_number', 'o.product_id', 'p.name as product_name', 'si.shift_date')
            ->distinct()
            ->get();

        $orders = $orderRows->map(function ($row) {
            $goodsOuts = DB::table('goods_out_products as gop')
                ->join('goods_outs as go', 'go.id', '=', 'gop.goods_out_id')
                ->join('customer_addresses as ca', 'ca.id', '=', 'go.customer_address_id')
                ->join('customers as c', 'c.id', '=', 'ca.customer_id')
                ->where('gop.saleable_type', 'App\Models\Product')
                ->where('gop.saleable_id', $row->product_id)
                ->select('go.id as goods_out_id', 'go.delivery_at', 'c.name as customer')
                ->distinct()
                ->get()
                ->map(fn ($g) => [
                    'goods_out_id' => $g->goods_out_id,
                    'delivery_at'  => $g->delivery_at,
                    'customer'     => $g->customer,
                ])
                ->values();

            return [
                'order_id'     => $row->order_id,
                'order_number' => $row->order_number,
                'product_name' => $row->product_name,
                'shift_date'   => $row->shift_date,
                'goods_outs'   => $goodsOuts,
            ];
        })->values();

        $warehouseRow = DB::table('warehouse_items as wi')
            ->leftJoin('warehouse_slots as ws', 'ws.id', '=', 'wi.warehouse_slot_id')
            ->where('wi.item_type', 'App\Models\GoodsInArticle')
            ->where('wi.item_id', $goodsInArticle->id)
            ->select('wi.amount', 'wi.reserved', 'wi.blocked', 'ws.code as slot')
            ->first();

        $warehouse = $warehouseRow ? [
            'amount'   => (float) $warehouseRow->amount,
            'reserved' => (float) $warehouseRow->reserved,
            'blocked'  => (float) $warehouseRow->blocked,
            'slot'     => $warehouseRow->slot,
        ] : null;

        return response()->json([
            'data' => [
                'article_name'       => $goodsInArticle->article?->articleName?->name,
                'article_number'     => $goodsInArticle->article?->article_number,
                'lot_number'         => $goodsInArticle->lot_number,
                'mhd'                => $goodsInArticle->mhd?->toDateString(),
                'delivered_quantity' => (float) $goodsInArticle->delivered_quantity,
                'weight_unit'        => $goodsInArticle->article?->weight_unit,
                'warehouse'          => $warehouse,
                'orders'             => $orders,
            ],
        ]);
    }
}
```

- [ ] **Step 2: Register the route**

In `routes/goods-in.php`, add after the existing trace route (line 18):

```php
Route::get('/{goodsIn}/articles/{goodsInArticle}/trace', [GoodsInArticleTraceController::class, 'show']);
```

Also add the import at the top of the file with the other use statements:

```php
use App\Http\Controllers\GoodsIn\GoodsInArticleTraceController;
```

- [ ] **Step 3: Commit**

```bash
git add app/Http/Controllers/GoodsIn/GoodsInArticleTraceController.php routes/goods-in.php
git commit -m "feat: add GoodsInArticleTraceController with route"
```

---

## Task 2: Backend — Tests

**Files:**
- Create: `tests/Feature/GoodsIn/GoodsInArticleTraceTest.php`

- [ ] **Step 1: Write the test file**

Create `tests/Feature/GoodsIn/GoodsInArticleTraceTest.php`:

```php
<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\GoodsOutStatus;
use App\Models\Order;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GoodsInArticleTraceTest extends TestCase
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

    private function createArticleChain(): array
    {
        $base     = ArticleBaseType::create(['name' => 'Fruit']);
        $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
        $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
        $supplier = Supplier::create(['name' => 'Test Supplier']);
        $artName  = ArticleName::create(['name' => 'Strawberry Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
        $article  = Article::create([
            'article_number'  => 'ART-001',
            'supplier_id'     => $supplier->id,
            'article_name_id' => $artName->id,
            'sub_type_id'     => $subType->id,
            'weight_primary'  => 10,
            'weight_unit'     => 'kg',
            'weight_conversion' => 1,
        ]);

        return compact('supplier', 'article', 'artName');
    }

    private function createGoodsInArticle(array $chain): array
    {
        $status  = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
        $goodsIn = GoodsIn::create(['supplier_id' => $chain['supplier']->id, 'status_id' => $status->id]);
        $gia     = GoodsInArticle::create([
            'goods_in_id'           => $goodsIn->id,
            'article_id'            => $chain['article']->id,
            'lot_number'            => 'LOT-001',
            'mhd'                   => '2027-06-30',
            'delivered_quantity'    => 100,
            'amount_of_units'       => 4,
            'units_per_storage_area' => 1,
        ]);

        return compact('goodsIn', 'gia');
    }

    private function createOrderChain(array $giaData): array
    {
        $product    = Product::create([
            'product_number'   => 'PROD-001',
            'name'             => 'Strawberry Yoghurt',
            'weight_primary'   => 0.5,
            'mhd_days'         => 14,
        ]);
        $shiftType  = ShiftType::firstOrCreate(['code' => 'early'], ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 30]);
        $shiftState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);
        $order      = Order::create([
            'order_number'    => 'ORD-2026-001',
            'product_id'      => $product->id,
            'planned_quantity_units' => 100,
            'planned_quantity_kg'    => 50,
        ]);
        $shiftItem  = ShiftItem::create([
            'order_id'       => $order->id,
            'shift_type_id'  => $shiftType->id,
            'shift_state_id' => $shiftState->id,
            'shift_date'     => '2026-04-01',
        ]);

        // Insert documentation pivot records (no Eloquent models for these)
        $sidaId = DB::table('shift_item_documentation_articles')->insertGetId([
            'shift_item_id'  => $shiftItem->id,
            'article_name_id' => $giaData['gia']->article->articleName->id,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        DB::table('shift_item_documentation_article_goods_in_articles')->insert([
            'shift_item_documentation_article_id' => $sidaId,
            'goods_in_article_id'                 => $giaData['gia']->id,
            'created_at'                          => now(),
            'updated_at'                          => now(),
        ]);

        return compact('product', 'order', 'shiftItem');
    }

    private function createGoodsOut(Product $product): GoodsOut
    {
        $customer        = Customer::create(['name' => 'REWE Berlin', 'legal_form_id' => null]);
        $customerAddress = CustomerAddress::create([
            'customer_id' => $customer->id,
            'name'        => 'Main',
            'street'      => 'Berliner Str. 1',
            'city'        => 'Berlin',
            'postal_code' => '10115',
            'country'     => 'DE',
        ]);
        $status   = GoodsOutStatus::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);
        $goodsOut = GoodsOut::create([
            'customer_address_id' => $customerAddress->id,
            'goods_out_status_id' => $status->id,
            'delivery_at'         => '2026-04-10 10:00:00',
        ]);
        GoodsOutProduct::create([
            'goods_out_id'    => $goodsOut->id,
            'saleable_type'   => 'App\Models\Product',
            'saleable_id'     => $product->id,
            'ordered_amount'  => 100,
            'units_per_pallet' => 20,
            'is_external'     => false,
            'sequence_number' => 1,
        ]);

        return $goodsOut;
    }

    public function test_returns_full_trace_with_orders_and_goods_out(): void
    {
        $this->tenant->run(function () {
            $chain      = $this->createArticleChain();
            $giaData    = $this->createGoodsInArticle($chain);
            $giaData['gia']->load('article.articleName');
            $orderChain = $this->createOrderChain($giaData);
            $this->createGoodsOut($orderChain['product']);
        });

        [$goodsInId, $giaId] = $this->tenant->run(fn () => [GoodsIn::first()->id, GoodsInArticle::first()->id]);

        $response = $this->asManager()->getJson("/api/goods-in/{$goodsInId}/articles/{$giaId}/trace");

        $response->assertStatus(200)
            ->assertJsonPath('data.article_name', 'Strawberry Puree')
            ->assertJsonPath('data.lot_number', 'LOT-001')
            ->assertJsonPath('data.warehouse', null)
            ->assertJsonCount(1, 'data.orders')
            ->assertJsonPath('data.orders.0.order_number', 'ORD-2026-001')
            ->assertJsonPath('data.orders.0.product_name', 'Strawberry Yoghurt')
            ->assertJsonCount(1, 'data.orders.0.goods_outs')
            ->assertJsonPath('data.orders.0.goods_outs.0.customer', 'REWE Berlin');
    }

    public function test_returns_empty_orders_when_article_not_used_in_production(): void
    {
        $this->tenant->run(function () {
            $chain   = $this->createArticleChain();
            $giaData = $this->createGoodsInArticle($chain);
        });

        [$goodsInId, $giaId] = $this->tenant->run(fn () => [GoodsIn::first()->id, GoodsInArticle::first()->id]);

        $response = $this->asManager()->getJson("/api/goods-in/{$goodsInId}/articles/{$giaId}/trace");

        $response->assertStatus(200)
            ->assertJsonCount(0, 'data.orders')
            ->assertJsonPath('data.warehouse', null);
    }

    public function test_returns_warehouse_stock_when_present(): void
    {
        $this->tenant->run(function () {
            $chain   = $this->createArticleChain();
            $giaData = $this->createGoodsInArticle($chain);
            WarehouseItem::create([
                'item_type' => 'App\Models\GoodsInArticle',
                'item_id'   => $giaData['gia']->id,
                'amount'    => 75.000,
                'reserved'  => 10.000,
                'blocked'   => 0.000,
            ]);
        });

        [$goodsInId, $giaId] = $this->tenant->run(fn () => [GoodsIn::first()->id, GoodsInArticle::first()->id]);

        $response = $this->asManager()->getJson("/api/goods-in/{$goodsInId}/articles/{$giaId}/trace");

        $response->assertStatus(200)
            ->assertJsonPath('data.warehouse.amount', 75.0)
            ->assertJsonPath('data.warehouse.reserved', 10.0)
            ->assertJsonPath('data.warehouse.slot', null);
    }

    public function test_returns_404_when_article_does_not_belong_to_goods_in(): void
    {
        $this->tenant->run(function () {
            $chain    = $this->createArticleChain();
            $status   = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            $goodsIn1 = GoodsIn::create(['supplier_id' => $chain['supplier']->id, 'status_id' => $status->id]);
            $goodsIn2 = GoodsIn::create(['supplier_id' => $chain['supplier']->id, 'status_id' => $status->id]);
            GoodsInArticle::create([
                'goods_in_id'            => $goodsIn2->id,
                'article_id'             => $chain['article']->id,
                'delivered_quantity'     => 10,
                'amount_of_units'        => 1,
                'units_per_storage_area' => 1,
            ]);
        });

        [$gi1Id, $giaId] = $this->tenant->run(fn () => [
            GoodsIn::orderBy('id')->first()->id,
            GoodsInArticle::first()->id,
        ]);

        $this->asManager()->getJson("/api/goods-in/{$gi1Id}/articles/{$giaId}/trace")
            ->assertStatus(404);
    }
}
```

- [ ] **Step 2: Run the tests — expect them to fail**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInArticleTraceTest.php
```

Expected: 4 tests fail with route not found or similar errors.

- [ ] **Step 3: Run tests again after Task 1 is complete — expect them to pass**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInArticleTraceTest.php
```

Expected output:
```
✓ returns full trace with orders and goods out
✓ returns empty orders when article not used in production
✓ returns warehouse stock when present
✓ returns 404 when article does not belong to goods in

Tests: 4 passed
```

- [ ] **Step 4: Run the full GoodsIn test suite to check for regressions**

```bash
php artisan test tests/Feature/GoodsIn/
```

Expected: all tests pass.

- [ ] **Step 5: Commit**

```bash
git add tests/Feature/GoodsIn/GoodsInArticleTraceTest.php
git commit -m "test: add feature tests for GoodsInArticleTraceController"
```

---

## Task 3: Frontend — Trace Modal on Goods-In Detail Page

**Files:**
- Modify: `frontend/app/pages/goods-in/[id].vue`

- [ ] **Step 1: Add TypeScript interfaces after the existing interfaces (after line ~33)**

In the `<script setup lang="ts">` block, after the existing `GoodsInLog` interface, add:

```typescript
interface TraceWarehouse {
  amount: number
  reserved: number
  blocked: number
  slot: string | null
}
interface TraceGoodsOut {
  goods_out_id: number
  delivery_at: string | null
  customer: string
}
interface TraceOrder {
  order_id: number
  order_number: string
  product_name: string
  shift_date: string
  goods_outs: TraceGoodsOut[]
}
interface TraceResult {
  article_name: string | null
  article_number: string | null
  lot_number: string | null
  mhd: string | null
  delivered_quantity: number
  weight_unit: string | null
  warehouse: TraceWarehouse | null
  orders: TraceOrder[]
}
```

- [ ] **Step 2: Add trace state and functions after the `removeArticle` function**

After the `removeArticle` function, add:

```typescript
// ─── Trace ────────────────────────────────────────────────────────────────────

const traceArticle = ref<GoodsInArticle | null>(null)
const traceResult  = ref<TraceResult | null>(null)
const traceLoading = ref(false)
const traceError   = ref('')

async function openTrace(a: GoodsInArticle) {
  traceArticle.value = a
  traceResult.value  = null
  traceError.value   = ''
  traceLoading.value = true
  try {
    const res = await api.get<{ data: TraceResult }>(`/api/goods-in/${id}/articles/${a.id}/trace`)
    traceResult.value = res.data
  } catch {
    traceError.value = 'Failed to load trace data.'
  } finally {
    traceLoading.value = false
  }
}

function closeTrace() {
  traceArticle.value = null
  traceResult.value  = null
}
```

- [ ] **Step 3: Add "Trace" button to each article row**

In the article table, find the action cell for each row (the `<td>` containing the edit and remove buttons). It currently looks like:

```html
<td class="px-5 py-3">
  <div class="flex items-center gap-2 justify-end">
    <button
      @click="openEditArticle(a)"
```

Add a "Trace" button as the first item in that div:

```html
<td class="px-5 py-3">
  <div class="flex items-center gap-2 justify-end">
    <button
      @click="openTrace(a)"
      class="text-xs font-medium text-violet-600 hover:text-violet-800 transition-colors"
    >Trace</button>
    <button
      @click="openEditArticle(a)"
```

- [ ] **Step 4: Add the trace modal**

At the very end of the `<template>`, before the closing `</div>` of the root element, add:

```html
    <!-- TRACE MODAL -->
    <div v-if="traceArticle" class="fixed inset-0 bg-black/50 z-50 overflow-y-auto flex items-start justify-center p-8">
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl">

        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
          <div>
            <h2 class="font-semibold text-slate-800">
              Trace: {{ traceArticle.article?.article_name?.name ?? '—' }}
            </h2>
            <p class="text-xs text-slate-400 mt-0.5">
              {{ traceArticle.article?.article_number }}
              <span v-if="traceArticle.lot_number"> · Lot {{ traceArticle.lot_number }}</span>
              <span v-if="traceArticle.mhd"> · MHD {{ traceArticle.mhd }}</span>
            </p>
          </div>
          <button @click="closeTrace" class="text-slate-400 hover:text-slate-700">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div v-if="traceLoading" class="p-10 text-center">
          <div class="animate-spin w-6 h-6 border-2 border-blue-500 border-t-transparent rounded-full mx-auto" />
          <p class="text-sm text-slate-400 mt-3">Loading trace…</p>
        </div>

        <div v-else-if="traceError" class="p-6">
          <p class="text-sm text-red-600">{{ traceError }}</p>
        </div>

        <div v-else-if="traceResult" class="p-6 space-y-5">

          <div class="flex flex-wrap gap-2">
            <span
              v-if="traceResult.warehouse && traceResult.warehouse.amount > 0"
              class="inline-flex items-center gap-1.5 text-xs font-medium bg-amber-100 text-amber-700 px-3 py-1 rounded-full"
            >
              {{ traceResult.warehouse.amount }} {{ traceResult.weight_unit }} in stock
              <span v-if="traceResult.warehouse.slot" class="opacity-75">({{ traceResult.warehouse.slot }})</span>
            </span>
            <span v-else class="inline-flex items-center gap-1.5 text-xs font-medium bg-slate-100 text-slate-500 px-3 py-1 rounded-full">
              Not in stock
            </span>

            <span
              v-if="traceResult.orders.length > 0"
              class="inline-flex items-center gap-1.5 text-xs font-medium bg-blue-100 text-blue-700 px-3 py-1 rounded-full"
            >
              {{ traceResult.orders.length }} order{{ traceResult.orders.length !== 1 ? 's' : '' }}
            </span>
            <span v-else class="inline-flex items-center gap-1.5 text-xs font-medium bg-slate-100 text-slate-500 px-3 py-1 rounded-full">
              No production use
            </span>

            <template v-if="traceResult.orders.length > 0">
              <span
                v-if="traceResult.orders.some(o => o.goods_outs.length > 0)"
                class="inline-flex items-center gap-1.5 text-xs font-medium bg-red-100 text-red-700 px-3 py-1 rounded-full"
              >
                {{ traceResult.orders.reduce((acc, o) => acc + o.goods_outs.length, 0) }}
                shipment{{ traceResult.orders.reduce((acc, o) => acc + o.goods_outs.length, 0) !== 1 ? 's' : '' }}
              </span>
              <span v-else class="inline-flex items-center gap-1.5 text-xs font-medium bg-slate-100 text-slate-500 px-3 py-1 rounded-full">
                Not shipped
              </span>
            </template>
          </div>

          <div v-if="traceResult.orders.length" class="space-y-3">
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide">Orders</p>
            <div
              v-for="order in traceResult.orders"
              :key="order.order_id"
              class="border border-slate-200 rounded-xl overflow-hidden"
            >
              <div class="flex items-center gap-3 px-4 py-3 bg-slate-50">
                <div class="flex-1">
                  <span class="text-sm font-semibold text-slate-800">{{ order.order_number }}</span>
                  <span class="text-sm text-slate-500 ml-2">{{ order.product_name }}</span>
                </div>
                <span class="text-xs text-slate-400">{{ order.shift_date }}</span>
              </div>
              <div v-if="order.goods_outs.length" class="divide-y divide-slate-100">
                <div
                  v-for="go in order.goods_outs"
                  :key="go.goods_out_id"
                  class="flex items-center gap-3 px-4 py-2.5 pl-8"
                >
                  <div class="w-1.5 h-1.5 rounded-full bg-red-400 shrink-0" />
                  <div class="flex-1 text-sm text-slate-700">{{ go.customer }}</div>
                  <span class="text-xs text-slate-400">{{ go.delivery_at ?? '—' }}</span>
                  <NuxtLink
                    :to="`/goods-out/${go.goods_out_id}`"
                    class="text-xs text-blue-600 hover:text-blue-800"
                  >#{{ go.goods_out_id }}</NuxtLink>
                </div>
              </div>
              <div v-else class="px-4 py-2.5 pl-8 text-xs text-slate-400">Not yet shipped</div>
            </div>
          </div>

          <p
            v-else-if="!traceResult.warehouse || traceResult.warehouse.amount === 0"
            class="text-sm text-slate-400 text-center py-4"
          >
            No production usage or warehouse stock recorded for this delivery.
          </p>

        </div>
      </div>
    </div>
```

- [ ] **Step 5: Commit**

```bash
git add frontend/app/pages/goods-in/\[id\].vue
git commit -m "feat: add trace modal to goods-in article rows"
```

---

## Task 4: Verification

- [ ] **Step 1: Run the full test suite**

```bash
php artisan test tests/Feature/GoodsIn/
```

Expected: all tests pass including the 4 new trace tests.

- [ ] **Step 2: Manual smoke test**

1. Open a goods-in detail page with at least one article
2. Confirm each article row shows a "Trace" link in the action column
3. Click "Trace" — confirm the modal opens with a loading spinner
4. Confirm the modal shows the correct status chips (warehouse / orders / shipments)
5. If the article has orders: confirm each order shows product name + date, with nested goods-out rows linking to `/goods-out/{id}`
6. If the article has no production use: confirm the empty state message appears
7. Confirm clicking the × closes the modal cleanly
