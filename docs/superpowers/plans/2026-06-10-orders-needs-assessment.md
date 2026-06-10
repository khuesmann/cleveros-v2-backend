# Orders — Needs Assessment Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a `/orders/needs` page that shows total ingredient requirements across confirmed upcoming orders, compared against current warehouse stock.

**Architecture:** A new `needs` endpoint on `OrderController` computes remaining production per order (planned − already-committed shifts), multiplies by recipe article amounts, groups by `article_name_id`, and joins warehouse stock in a single query. The frontend is a standalone Nuxt page with a date range filter and an expandable article table.

**Tech Stack:** Laravel 12 (PHP), Nuxt 4 / Vue 3 (TypeScript), existing `useApi()` composable, vue-i18n

---

## File Map

| File | Action | Purpose |
|------|--------|---------|
| `app/Http/Controllers/Orders/OrderController.php` | Modify | Add `needs()` method |
| `routes/orders.php` | Modify | Register `GET /orders/needs` route |
| `tests/Feature/Orders/OrderTest.php` | Modify | Add needs assessment test |
| `frontend/app/pages/orders/needs.vue` | Create | Needs assessment page |
| `frontend/app/components/OrdersSidebar.vue` | Modify | Add sidebar link + fix `isActive` |
| `frontend/i18n/locales/en.json` | Modify | Add `needsAssessment` key |
| `frontend/i18n/locales/de.json` | Modify | Add `needsAssessment` key |

---

## Task 1: Backend — route, controller method, test

**Files:**
- Modify: `routes/orders.php`
- Modify: `app/Http/Controllers/Orders/OrderController.php`
- Modify: `tests/Feature/Orders/OrderTest.php`

- [ ] **Step 1: Write the failing test**

Add to `tests/Feature/Orders/OrderTest.php`. Insert the new imports at the top alongside the existing ones:

```php
use App\Models\Article;
use App\Models\ArticleName;
use App\Models\GoodsInArticle;
use App\Models\GoodsIn;
use App\Models\GoodsInStatus;
use App\Models\RecipeArticle;
use App\Models\Supplier;
use App\Models\WarehouseItem;
use App\Models\WarehouseSlot;
use App\Models\WarehouseRow;
use App\Models\WarehouseColumn;
use App\Models\Warehouse;
```

Then add this test method to the class:

```php
public function test_needs_assessment_returns_correct_totals(): void
{
    $this->tenant->run(function () {
        $articleName = ArticleName::create(['name' => 'Apfel', 'weight_unit' => 'kg']);
        $supplier    = Supplier::create(['name' => 'Test Supplier']);
        $article     = Article::create([
            'article_number'  => 'ART-001',
            'article_name_id' => $articleName->id,
            'supplier_id'     => $supplier->id,
            'weight_unit'     => 'kg',
        ]);

        // Recipe with 2 kg of Apfel per unit
        $recipe = Recipe::create(['recipe_number' => 'R-APFEL', 'name' => 'Apfelpüree', 'unit_type' => 'kg']);
        RecipeArticle::create([
            'recipe_id'           => $recipe->id,
            'article_name_id'     => $articleName->id,
            'planned_amount_units'=> 2.0,
            'sort_number'         => 1,
        ]);
        $product = Product::create(['product_number' => 'P-APF', 'name' => 'Apfelpüree', 'recipe_id' => $recipe->id]);

        // Order 1: 100 units planned, 30 already in a shift → 70 remaining → needs 140 kg
        $order1 = Order::create([
            'order_number'           => 'ORD-N-001',
            'product_id'             => $product->id,
            'confirmed'              => true,
            'completion_date'        => now()->addDays(10)->toDateString(),
            'planned_quantity_units' => 100,
            'current_order_state'    => 2,
        ]);
        $shiftType  = \App\Models\ShiftType::first();
        $shiftState = \App\Models\ShiftState::where('code', 'production')->first();
        \App\Models\ShiftItem::create([
            'order_id'               => $order1->id,
            'shift_type_id'          => $shiftType->id,
            'shift_state_id'         => $shiftState->id,
            'shift_date'             => now()->toDateString(),
            'planned_quantity_units' => 30,
        ]);

        // Order 2: 50 units planned, no shifts → 50 remaining → needs 100 kg
        Order::create([
            'order_number'           => 'ORD-N-002',
            'product_id'             => $product->id,
            'confirmed'              => true,
            'completion_date'        => now()->addDays(20)->toDateString(),
            'planned_quantity_units' => 50,
            'current_order_state'    => 1,
        ]);

        // Order 3: fully produced (state 3) — must be excluded
        Order::create([
            'order_number'           => 'ORD-N-003',
            'product_id'             => $product->id,
            'confirmed'              => true,
            'completion_date'        => now()->addDays(5)->toDateString(),
            'planned_quantity_units' => 10,
            'current_order_state'    => 3,
        ]);

        // Order 4: unconfirmed — must be excluded
        Order::create([
            'order_number'           => 'ORD-N-004',
            'product_id'             => $product->id,
            'confirmed'              => false,
            'completion_date'        => now()->addDays(5)->toDateString(),
            'planned_quantity_units' => 20,
            'current_order_state'    => 1,
        ]);

        // Warehouse stock: 80 kg of Apfel
        $status        = GoodsInStatus::firstOrCreate(['name' => 'Received'], ['sort_number' => 1]);
        $goodsIn       = GoodsIn::create(['delivery_date' => now()->toDateString(), 'goods_in_status_id' => $status->id]);
        $goodsInArticle = GoodsInArticle::create([
            'goods_in_id'        => $goodsIn->id,
            'article_id'         => $article->id,
            'delivered_quantity' => 80,
            'amount_of_units'    => 1,
        ]);
        $warehouse = Warehouse::create(['slug' => 'main', 'name' => 'Main', 'sort_number' => 1]);
        $row       = WarehouseRow::create(['warehouse_id' => $warehouse->id, 'name' => 'R1', 'sort_number' => 1]);
        $col       = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C1', 'sort_number' => 1]);
        $slot      = WarehouseSlot::create(['warehouse_column_id' => $col->id, 'name' => 'S1']);
        WarehouseItem::create([
            'warehouse_slot_id' => $slot->id,
            'item_type'         => GoodsInArticle::class,
            'item_id'           => $goodsInArticle->id,
            'amount'            => 80,
        ]);
    });

    $from = now()->toDateString();
    $to   = now()->addDays(30)->toDateString();

    $response = $this->asManager()->getJson("/api/orders/needs?from={$from}&to={$to}");

    $response->assertStatus(200);

    // Total needed = 140 + 100 = 240 kg; in stock = 80; diff = -160
    $response->assertJsonPath('data.0.article_name', 'Apfel')
             ->assertJsonPath('data.0.weight_unit', 'kg')
             ->assertJsonPath('data.0.needed', 240.0)
             ->assertJsonPath('data.0.in_stock', 80.0)
             ->assertJsonPath('data.0.diff', -160.0)
             ->assertJsonCount(2, 'data.0.orders')
             ->assertJsonPath('meta.order_count', 2)
             ->assertJsonPath('meta.shortfall_count', 1);
}
```

- [ ] **Step 2: Run the test to confirm it fails**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Orders/OrderTest.php --filter test_needs_assessment_returns_correct_totals
```

Expected: FAIL — 404 (route does not exist yet).

- [ ] **Step 3: Register the route**

In `routes/orders.php`, add before the `/{order}` wildcard lines:

```php
Route::get('/needs', [OrderController::class, 'needs']);
```

Full file after change:

```php
<?php

use App\Http\Controllers\Orders\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('orders')->group(function () {
    Route::get('/',                 [OrderController::class, 'index']);
    Route::post('/',                [OrderController::class, 'store']);
    Route::get('/needs',            [OrderController::class, 'needs']);
    Route::get('/{order}',          [OrderController::class, 'show']);
    Route::patch('/{order}',        [OrderController::class, 'update']);
    Route::delete('/{order}',       [OrderController::class, 'destroy']);
    Route::post('/{order}/confirm', [OrderController::class, 'confirm']);
});
```

- [ ] **Step 4: Add the `needs` method to `OrderController`**

Add these imports to `app/Http/Controllers/Orders/OrderController.php` if not already present:

```php
use App\Models\ArticleName;
use App\Models\GoodsInArticle;
use App\Models\WarehouseItem;
use Carbon\Carbon;
```

Then add the method to the class:

```php
public function needs(Request $request): JsonResponse
{
    $validated = $request->validate([
        'from' => 'required|date',
        'to'   => 'required|date|after_or_equal:from',
    ]);

    $orders = Order::query()
        ->where('confirmed', true)
        ->where('current_order_state', '<', 3)
        ->whereBetween('completion_date', [$validated['from'], $validated['to']])
        ->with(['shiftItems', 'product.recipe.recipeArticles.articleName'])
        ->get();

    // Accumulate needs keyed by article_name_id
    $needs = collect(); // article_name_id => [ article_name, weight_unit, needed, orders[] ]

    foreach ($orders as $order) {
        if (! $order->product?->recipe) {
            continue;
        }

        $committedUnits  = $order->shiftItems->sum('planned_quantity_units');
        $remainingUnits  = max(0, $order->planned_quantity_units - $committedUnits);

        foreach ($order->product->recipe->recipeArticles as $ra) {
            $nameId = $ra->article_name_id;
            if (! $needs->has($nameId)) {
                $needs->put($nameId, [
                    'article_name_id' => $nameId,
                    'article_name'    => $ra->articleName->name,
                    'weight_unit'     => $ra->articleName->weight_unit,
                    'needed'          => 0.0,
                    'in_stock'        => 0.0,
                    'diff'            => 0.0,
                    'orders'          => [],
                ]);
            }

            $needed = $remainingUnits * $ra->planned_amount_units;
            $entry  = $needs->get($nameId);
            $entry['needed'] += $needed;
            $entry['orders'][] = [
                'order_id'        => $order->id,
                'order_number'    => $order->order_number,
                'product_name'    => $order->product->name,
                'completion_date' => $order->completion_date?->toDateString(),
                'needed'          => $needed,
            ];
            $needs->put($nameId, $entry);
        }
    }

    // Fetch warehouse stock for all article names in one query
    if ($needs->isNotEmpty()) {
        $stockRows = WarehouseItem::query()
            ->where('item_type', GoodsInArticle::class)
            ->whereHasMorph('item', [GoodsInArticle::class], function ($q) use ($needs) {
                $q->whereHas('article', fn ($aq) =>
                    $aq->whereIn('article_name_id', $needs->keys())
                );
            })
            ->with(['item.article'])
            ->get()
            ->groupBy(fn ($wi) => $wi->item->article->article_name_id);

        foreach ($stockRows as $nameId => $items) {
            if ($needs->has($nameId)) {
                $entry             = $needs->get($nameId);
                $entry['in_stock'] = $items->sum(fn ($wi) => (float) $wi->amount);
                $needs->put($nameId, $entry);
            }
        }
    }

    // Compute diff for all rows in one pass
    $needs->transform(function ($entry) {
        $entry['diff'] = $entry['in_stock'] - $entry['needed'];
        return $entry;
    });

    // Sort: shortfalls first (diff ascending), then by article name
    $sorted = $needs->values()->sortBy([
        fn ($a, $b) => $a['diff'] <=> $b['diff'],
        fn ($a, $b) => $a['article_name'] <=> $b['article_name'],
    ])->values();

    return response()->json([
        'data' => $sorted,
        'meta' => [
            'order_count'    => $orders->count(),
            'article_count'  => $sorted->count(),
            'shortfall_count'=> $sorted->where('diff', '<', 0)->count(),
        ],
    ]);
}
```

- [ ] **Step 5: Run the test again to confirm it passes**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Orders/OrderTest.php --filter test_needs_assessment_returns_correct_totals
```

Expected: PASS.

- [ ] **Step 6: Run the full order test suite**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Orders/OrderTest.php
```

Expected: all tests PASS.

- [ ] **Step 7: Commit**

```bash
git add routes/orders.php \
        app/Http/Controllers/Orders/OrderController.php \
        tests/Feature/Orders/OrderTest.php
git commit -m "feat: add needs assessment endpoint GET /api/orders/needs"
```

---

## Task 2: Frontend — i18n keys and sidebar link

**Files:**
- Modify: `frontend/i18n/locales/en.json`
- Modify: `frontend/i18n/locales/de.json`
- Modify: `frontend/app/components/OrdersSidebar.vue`

- [ ] **Step 1: Add i18n keys**

In `frontend/i18n/locales/en.json`, find the `sidebar.orders` block and add the new key:

```json
"orders": {
  "orders": "Orders",
  "allOrders": "All Orders",
  "needsAssessment": "Needs Assessment"
},
```

In `frontend/i18n/locales/de.json`:

```json
"orders": {
  "orders": "Bestellungen",
  "allOrders": "Alle Bestellungen",
  "needsAssessment": "Bedarfsplanung"
},
```

- [ ] **Step 2: Update `OrdersSidebar.vue`**

Replace the entire `<script setup>` section:

```ts
<script setup lang="ts">
const route = useRoute()
const { t } = useI18n()

const sections = computed(() => [
  {
    key: 'orders',
    label: t('sidebar.orders.orders'),
    items: [
      { label: t('sidebar.orders.allOrders'),       to: '/orders' },
      { label: t('sidebar.orders.needsAssessment'), to: '/orders/needs' },
    ],
  },
])

function isActive(to: string): boolean {
  if (to === '/orders') return route.path === '/orders'
  return route.path === to || route.path.startsWith(to + '/')
}
</script>
```

- [ ] **Step 3: Commit**

```bash
git add frontend/i18n/locales/en.json \
        frontend/i18n/locales/de.json \
        frontend/app/components/OrdersSidebar.vue
git commit -m "feat: add needs assessment sidebar link and i18n keys"
```

---

## Task 3: Frontend — needs assessment page

**Files:**
- Create: `frontend/app/pages/orders/needs.vue`

- [ ] **Step 1: Create the page**

Create `frontend/app/pages/orders/needs.vue`:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Needs Assessment' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface NeedsOrder {
  order_id: number
  order_number: string
  product_name: string
  completion_date: string | null
  needed: number
}

interface NeedsRow {
  article_name_id: number
  article_name: string
  weight_unit: string
  needed: number
  in_stock: number
  diff: number
  orders: NeedsOrder[]
}

interface NeedsMeta {
  order_count: number
  article_count: number
  shortfall_count: number
}

// ─── State ────────────────────────────────────────────────────────────────────

const api = useApi()

function todayStr() {
  return new Date().toISOString().slice(0, 10)
}
function plusDaysStr(n: number) {
  const d = new Date()
  d.setDate(d.getDate() + n)
  return d.toISOString().slice(0, 10)
}

const from  = ref(todayStr())
const to    = ref(plusDaysStr(30))

const rows     = ref<NeedsRow[]>([])
const meta     = ref<NeedsMeta | null>(null)
const loading  = ref(false)
const expanded = ref(new Set<number>())

async function fetch() {
  loading.value = true
  try {
    const res = await api.get<{ data: NeedsRow[]; meta: NeedsMeta }>(
      `/api/orders/needs?from=${from.value}&to=${to.value}`
    )
    rows.value = res.data ?? []
    meta.value = res.meta ?? null
    expanded.value = new Set()
  } finally {
    loading.value = false
  }
}

await useAsyncData('orders-needs', () => fetch())

function toggleRow(id: number) {
  if (expanded.value.has(id)) expanded.value.delete(id)
  else expanded.value.add(id)
  // Trigger reactivity
  expanded.value = new Set(expanded.value)
}

function fmtAmount(n: number, unit: string) {
  return `${n.toLocaleString('de-DE', { maximumFractionDigits: 1 })} ${unit}`
}

function fmtDate(d: string | null) {
  if (!d) return '—'
  return new Date(d).toLocaleDateString('de-DE')
}
</script>

<template>
  <div class="flex flex-col min-h-0 h-full">

    <!-- Header -->
    <div class="px-8 py-5 border-b border-slate-200 flex items-center justify-between gap-4 flex-wrap">
      <div>
        <h1 class="text-lg font-semibold text-slate-900">Needs Assessment</h1>
        <p class="text-sm text-slate-400 mt-0.5">Required ingredients across confirmed upcoming orders</p>
      </div>

      <!-- Date range filter -->
      <div class="flex items-center gap-2">
        <span class="text-sm text-slate-500">From</span>
        <input
          v-model="from"
          type="date"
          class="border border-slate-200 rounded-lg px-3 py-1.5 text-sm text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
        />
        <span class="text-sm text-slate-500">to</span>
        <input
          v-model="to"
          type="date"
          class="border border-slate-200 rounded-lg px-3 py-1.5 text-sm text-slate-700 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
        />
        <button
          @click="fetch"
          :disabled="loading"
          class="bg-blue-600 text-white text-sm font-medium px-4 py-1.5 rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors"
        >
          {{ loading ? 'Loading…' : 'Apply' }}
        </button>
      </div>
    </div>

    <!-- Summary bar -->
    <div v-if="meta" class="px-8 py-2.5 bg-slate-50 border-b border-slate-200 flex gap-6 text-sm text-slate-500">
      <span><strong class="text-slate-800">{{ meta.order_count }}</strong> orders in range</span>
      <span><strong class="text-slate-800">{{ meta.article_count }}</strong> articles needed</span>
      <span><strong class="text-red-600">{{ meta.shortfall_count }}</strong> shortfalls</span>
    </div>

    <!-- Loading -->
    <div v-if="loading" class="flex-1 flex items-center justify-center text-sm text-slate-400">
      Loading…
    </div>

    <!-- Empty state -->
    <div v-else-if="rows.length === 0" class="flex-1 flex items-center justify-center text-sm text-slate-400">
      No upcoming orders in this date range.
    </div>

    <!-- Table -->
    <div v-else class="flex-1 overflow-auto">
      <!-- Table header -->
      <div class="grid px-8 py-2 bg-slate-100 border-b border-slate-200 text-xs font-semibold text-slate-500 uppercase tracking-wide sticky top-0"
           style="grid-template-columns: 1fr 110px 110px 110px 70px">
        <span>Article</span>
        <span class="text-right">Needed</span>
        <span class="text-right">In stock</span>
        <span class="text-right">Diff</span>
        <span class="text-right">Orders</span>
      </div>

      <template v-for="row in rows" :key="row.article_name_id">
        <!-- Article row -->
        <div
          class="grid px-8 py-2.5 border-b border-slate-100 cursor-pointer hover:bg-slate-50 transition-colors items-center"
          :class="row.diff < 0 ? 'bg-red-50 hover:bg-red-100' : 'bg-white'"
          style="grid-template-columns: 1fr 110px 110px 110px 70px"
          @click="toggleRow(row.article_name_id)"
        >
          <span class="text-sm font-semibold text-slate-800 flex items-center gap-2">
            <span class="text-slate-400 text-xs">{{ expanded.has(row.article_name_id) ? '▼' : '▶' }}</span>
            {{ row.article_name }}
          </span>
          <span class="text-sm font-semibold text-slate-700 text-right">{{ fmtAmount(row.needed, row.weight_unit) }}</span>
          <span class="text-sm text-slate-600 text-right">{{ fmtAmount(row.in_stock, row.weight_unit) }}</span>
          <span
            class="text-sm font-bold text-right"
            :class="row.diff < 0 ? 'text-red-600' : row.diff > 0 ? 'text-green-600' : 'text-slate-400'"
          >
            {{ row.diff > 0 ? '+' : '' }}{{ fmtAmount(row.diff, row.weight_unit) }}
          </span>
          <span class="text-sm text-slate-400 text-right">{{ row.orders.length }}</span>
        </div>

        <!-- Expanded order breakdown -->
        <template v-if="expanded.has(row.article_name_id)">
          <div
            v-for="ord in row.orders"
            :key="ord.order_id"
            class="grid px-8 py-2 border-b border-slate-100 items-center"
            :class="row.diff < 0 ? 'bg-red-50' : 'bg-slate-50'"
            style="grid-template-columns: 1fr 110px 110px 110px 70px"
          >
            <span class="text-xs text-slate-500 pl-5">
              {{ ord.order_number }} · {{ ord.product_name }}
              <span class="text-slate-400 ml-1">· due {{ fmtDate(ord.completion_date) }}</span>
            </span>
            <span class="text-xs text-slate-600 text-right">{{ fmtAmount(ord.needed, row.weight_unit) }}</span>
            <span class="text-xs text-slate-400 text-right">—</span>
            <span class="text-xs text-slate-400 text-right">—</span>
            <span></span>
          </div>
        </template>
      </template>
    </div>

  </div>
</template>
```

- [ ] **Step 2: Verify in the browser**

Start the Nuxt dev server if not running:
```bash
cd /projects/clever-os-v2/frontend && npm run dev
```

Open `http://localhost:3000/orders/needs`:
- "Needs Assessment" link appears in the sidebar, and the `/orders` (All Orders) link is no longer highlighted when on this page.
- Default date range is today to +30 days and data loads automatically.
- Rows with shortfalls have a red tint; diff shows in red.
- Clicking a row expands it to show per-order breakdown with order number, product name, and due date.
- Changing the date range and clicking Apply re-fetches.
- Empty state shows when no orders match the range.

- [ ] **Step 3: Commit**

```bash
git add frontend/app/pages/orders/needs.vue
git commit -m "feat: add needs assessment page at /orders/needs"
```
