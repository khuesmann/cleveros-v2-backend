# Warehouse Expiry Page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a `/warehouse/expiry` page that lists all warehoused items whose MHD (best-by date) is expiring within a user-specified number of days, with a separate section for already-expired items.

**Architecture:** New `GET /api/warehouse/expiry?days=N` endpoint backed by `WarehouseExpiryController`, which eager-loads `WarehouseItem` records with their morph targets and filters in PHP. The frontend page persists the `days` value to `localStorage` and uses a shared `WarehouseSlotItemsModal` component extracted from the existing overview page.

**Tech Stack:** Laravel 12 (PHP), PHPUnit 12, Nuxt 4 / Vue 3, Tailwind CSS, useI18n

---

## File Map

| Action  | Path |
|---------|------|
| Create  | `routes/warehouse.php` |
| Modify  | `routes/api.php` |
| Create  | `app/Http/Controllers/Warehouse/WarehouseExpiryController.php` |
| Create  | `tests/Feature/Warehouse/WarehouseExpiryTest.php` |
| Create  | `frontend/app/components/WarehouseSlotItemsModal.vue` |
| Modify  | `frontend/app/pages/warehouse/index.vue` |
| Create  | `frontend/app/pages/warehouse/expiry.vue` |
| Modify  | `frontend/app/components/WarehouseSidebar.vue` |
| Modify  | `frontend/i18n/locales/en.json` |
| Modify  | `frontend/i18n/locales/de.json` |

---

## Task 1: Backend expiry endpoint

**Files:**
- Create: `routes/warehouse.php`
- Modify: `routes/api.php`
- Create: `app/Http/Controllers/Warehouse/WarehouseExpiryController.php`
- Create: `tests/Feature/Warehouse/WarehouseExpiryTest.php`

---

- [ ] **Step 1.1 — Write the failing test**

Create `tests/Feature/Warehouse/WarehouseExpiryTest.php`:

```php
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
```

- [ ] **Step 1.2 — Run tests to verify they fail**

```bash
php artisan test tests/Feature/Warehouse/WarehouseExpiryTest.php
```

Expected: FAIL — `Route [api/warehouse/expiry] not found` or similar 404.

- [ ] **Step 1.3 — Create the route file**

Create `routes/warehouse.php`:

```php
<?php

use App\Http\Controllers\Warehouse\WarehouseExpiryController;

Route::middleware(['auth:sanctum', 'role:manager,admin'])->prefix('warehouse')->group(function () {
    Route::get('expiry', WarehouseExpiryController::class);
});
```

- [ ] **Step 1.4 — Register warehouse routes in api.php**

In `routes/api.php`, add after the last `Route::group` line inside the `middleware(['tenancy'])` block:

```php
Route::group([], base_path('routes/warehouse.php'));
```

The block will now read:

```php
Route::middleware(['tenancy'])->group(function () {
    Route::prefix('auth')->group(base_path('routes/auth.php'));
    Route::group([], base_path('routes/settings.php'));
    Route::group([], base_path('routes/goods-in.php'));
    Route::group([], base_path('routes/goods-out.php'));
    Route::group([], base_path('routes/orders.php'));
    Route::group([], base_path('routes/shifts.php'));
    Route::group([], base_path('routes/evaluation.php'));
    Route::group([], base_path('routes/dashboard.php'));
    Route::group([], base_path('routes/warehouse.php'));
});
```

- [ ] **Step 1.5 — Create the controller**

Create `app/Http/Controllers/Warehouse/WarehouseExpiryController.php`:

```php
<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\GoodsInArticle;
use App\Models\OrderProduct;
use App\Models\WarehouseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class WarehouseExpiryController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $days      = max(0, (int) request('days', 30));
        $today     = Carbon::today();
        $threshold = $today->copy()->addDays($days);

        $items = WarehouseItem::with([
            'slot.column.row.warehouse',
            'item' => fn ($m) => $m->morphWith([
                GoodsInArticle::class => ['article.articleName.subType'],
                OrderProduct::class   => ['shiftItem'],
            ]),
        ])->get();

        $expired  = [];
        $expiring = [];

        foreach ($items as $wi) {
            $mhd = $this->resolveMhd($wi);
            if ($mhd === null) {
                continue;
            }

            $entry = $this->buildEntry($wi, $mhd);

            if ($mhd->lt($today)) {
                $expired[] = $entry;
            } elseif ($mhd->lte($threshold)) {
                $expiring[] = $entry;
            }
        }

        usort($expired,  fn ($a, $b) => $a['mhd'] <=> $b['mhd']);
        usort($expiring, fn ($a, $b) => $a['mhd'] <=> $b['mhd']);

        return response()->json(compact('expired', 'expiring'));
    }

    private function resolveMhd(WarehouseItem $wi): ?Carbon
    {
        if ($wi->item instanceof GoodsInArticle) {
            return $wi->item->mhd instanceof Carbon ? $wi->item->mhd : null;
        }
        if ($wi->item instanceof OrderProduct) {
            $mhd = $wi->item->shiftItem?->mhd;
            return $mhd instanceof Carbon ? $mhd : null;
        }
        return null;
    }

    private function buildEntry(WarehouseItem $wi, Carbon $mhd): array
    {
        $slot      = $wi->slot;
        $warehouse = $slot?->column?->row?->warehouse;

        if ($wi->item instanceof GoodsInArticle) {
            return [
                'id'              => $wi->id,
                'article_name'    => $wi->item->article?->articleName?->name,
                'article_number'  => $wi->item->article?->article_number,
                'lot_number'      => $wi->item->lot_number,
                'mhd'             => $mhd->toDateString(),
                'amount'          => $wi->amount,
                'weight_unit'     => $wi->item->article?->weight_unit,
                'amount_of_units' => $wi->item->amount_of_units,
                'slot_code'       => $slot?->code,
                'slot_name'       => $slot?->name,
                'warehouse_name'  => $warehouse?->name,
                'goods_in_id'     => $wi->item->goods_in_id,
                'order_id'        => null,
                'shift_item_id'   => null,
                'color'           => $wi->item->article?->articleName?->subType?->color,
                'reserved'        => $wi->reserved > 0,
                'blocked'         => $wi->blocked > 0,
            ];
        }

        // OrderProduct
        $shiftItem = $wi->item->shiftItem;
        return [
            'id'              => $wi->id,
            'article_name'    => null,
            'article_number'  => null,
            'lot_number'      => null,
            'mhd'             => $mhd->toDateString(),
            'amount'          => $wi->amount,
            'weight_unit'     => null,
            'amount_of_units' => null,
            'slot_code'       => $slot?->code,
            'slot_name'       => $slot?->name,
            'warehouse_name'  => $warehouse?->name,
            'goods_in_id'     => null,
            'order_id'        => $shiftItem?->order_id,
            'shift_item_id'   => $shiftItem?->id,
            'color'           => null,
            'reserved'        => $wi->reserved > 0,
            'blocked'         => $wi->blocked > 0,
        ];
    }
}
```

- [ ] **Step 1.6 — Run tests to verify they pass**

```bash
php artisan test tests/Feature/Warehouse/WarehouseExpiryTest.php
```

Expected: All 4 tests PASS.

- [ ] **Step 1.7 — Commit**

```bash
git add routes/warehouse.php routes/api.php app/Http/Controllers/Warehouse/WarehouseExpiryController.php tests/Feature/Warehouse/WarehouseExpiryTest.php
git commit -m "feat: add warehouse expiry endpoint GET /api/warehouse/expiry"
```

---

## Task 2: Extract WarehouseSlotItemsModal component

**Files:**
- Create: `frontend/app/components/WarehouseSlotItemsModal.vue`
- Modify: `frontend/app/pages/warehouse/index.vue`

---

- [ ] **Step 2.1 — Create the shared modal component**

Create `frontend/app/components/WarehouseSlotItemsModal.vue`:

```vue
<script setup lang="ts">
export interface SlotItem {
  id: number
  amount: string
  article_name: string | null
  article_number: string | null
  weight_unit: string | null
  lot_number: string | null
  mhd: string | null
  amount_of_units: number | null
  goods_in_id: number | null
  order_id: number | null
  shift_item_id: number | null
  reserved: boolean
  blocked: boolean
}

export interface ModalSlot {
  code: string
  name: string
  items: SlotItem[]
}

defineProps<{ slot: ModalSlot | null }>()
const emit = defineEmits<{ close: [] }>()
</script>

<template>
  <Teleport to="body">
    <div
      v-if="slot"
      class="fixed inset-0 z-50 flex items-center justify-center p-4"
      @click.self="emit('close')"
    >
      <div class="absolute inset-0 bg-black/40" @click="emit('close')" />
      <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden">

        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
          <div>
            <h2 class="font-semibold text-slate-800">Slot {{ slot.code || slot.name }}</h2>
            <p class="text-xs text-slate-400 mt-0.5">
              {{ slot.items.length }} {{ slot.items.length === 1 ? 'article' : 'articles' }} stored
            </p>
          </div>
          <button @click="emit('close')" class="text-slate-400 hover:text-slate-700 transition-colors">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div class="divide-y divide-slate-100 max-h-[70vh] overflow-y-auto">
          <div v-for="item in slot.items" :key="item.id" class="px-6 py-4">
            <div class="flex items-start justify-between gap-4">
              <div class="flex-1 min-w-0">
                <div class="font-semibold text-slate-900 text-sm">{{ item.article_name ?? '—' }}</div>
                <div class="text-xs text-slate-400 font-mono mt-0.5">{{ item.article_number }}</div>
              </div>
              <div class="shrink-0 flex flex-col items-end gap-1">
                <NuxtLink
                  v-if="item.goods_in_id"
                  :to="`/goods-in/${item.goods_in_id}`"
                  class="text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline"
                  @click="emit('close')"
                >
                  Goods In #{{ item.goods_in_id }}
                </NuxtLink>
                <NuxtLink
                  v-if="item.order_id"
                  :to="`/orders/${item.order_id}`"
                  class="text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline"
                  @click="emit('close')"
                >
                  Order #{{ item.order_id }}
                </NuxtLink>
                <NuxtLink
                  v-if="item.shift_item_id"
                  :to="`/shifts/${item.shift_item_id}`"
                  class="text-xs font-medium text-blue-600 hover:text-blue-800 hover:underline"
                  @click="emit('close')"
                >
                  Shift #{{ item.shift_item_id }}
                </NuxtLink>
              </div>
            </div>

            <div class="mt-3 grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
              <div>
                <div class="text-xs text-slate-400 mb-0.5">Quantity</div>
                <div class="text-slate-700 font-medium">{{ item.amount }} {{ item.weight_unit ?? '' }}</div>
              </div>
              <div>
                <div class="text-xs text-slate-400 mb-0.5">Units</div>
                <div class="text-slate-700 font-medium">{{ item.amount_of_units ?? '—' }}</div>
              </div>
              <div>
                <div class="text-xs text-slate-400 mb-0.5">Lot number</div>
                <div class="text-slate-700 font-mono text-xs">{{ item.lot_number ?? '—' }}</div>
              </div>
              <div>
                <div class="text-xs text-slate-400 mb-0.5">Best before (MHD)</div>
                <div class="text-slate-700">{{ item.mhd ?? '—' }}</div>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>
  </Teleport>
</template>
```

- [ ] **Step 2.2 — Replace the inline modal in warehouse/index.vue**

In `frontend/app/pages/warehouse/index.vue`:

**a)** Remove the entire `<!-- Slot detail modal -->` Teleport block (lines 745–827 of the original file):

```html
<!-- Slot detail modal -->
<Teleport to="body">
  <div
    v-if="modalSlot"
    ...
  >
  ...
  </div>
</Teleport>
```

**b)** Replace it with the component (add before the hover preview Teleport block):

```html
<WarehouseSlotItemsModal :slot="modalSlot" @close="closeModal" />
```

**c)** The `ModalSlot` interface, `modalSlot` ref, `openSlotModal`, and `closeModal` function in the `<script setup>` remain unchanged — they now feed the component prop instead of an inline template.

- [ ] **Step 2.3 — Verify the overview page still compiles**

```bash
cd frontend && npx nuxi typecheck 2>&1 | grep -E "error|warning" | head -20
```

Expected: no new type errors.

- [ ] **Step 2.4 — Commit**

```bash
git add frontend/app/components/WarehouseSlotItemsModal.vue frontend/app/pages/warehouse/index.vue
git commit -m "refactor: extract WarehouseSlotItemsModal shared component"
```

---

## Task 3: Expiry frontend page

**Files:**
- Modify: `frontend/i18n/locales/en.json`
- Modify: `frontend/i18n/locales/de.json`
- Modify: `frontend/app/components/WarehouseSidebar.vue`
- Create: `frontend/app/pages/warehouse/expiry.vue`

---

- [ ] **Step 3.1 — Add i18n keys**

In `frontend/i18n/locales/en.json`, inside the `"sidebar"` → `"warehouse"` object, add the `"expiry"` key:

```json
"warehouse": {
  "warehouse": "Warehouse",
  "overview": "Overview",
  "expiry": "Expiry"
}
```

In `frontend/i18n/locales/de.json`, inside the `"sidebar"` → `"warehouse"` object:

```json
"warehouse": {
  "warehouse": "Lager",
  "overview": "Übersicht",
  "expiry": "MHD-Übersicht"
}
```

- [ ] **Step 3.2 — Add Expiry entry to WarehouseSidebar.vue**

In `frontend/app/components/WarehouseSidebar.vue`, inside the `sections` computed, add the `expiry` item to the `items` array:

```ts
items: [
  { label: t('sidebar.warehouse.overview'), to: '/warehouse' },
  { label: t('sidebar.warehouse.expiry'),   to: '/warehouse/expiry' },
],
```

Also update `isActive` to handle the new route correctly — the existing logic (`route.path === to || route.path.startsWith(to + '/')`) already works correctly for `/warehouse/expiry`.

- [ ] **Step 3.3 — Create the expiry page**

Create `frontend/app/pages/warehouse/expiry.vue`:

```vue
<script setup lang="ts">
import type { ModalSlot, SlotItem } from '~/components/WarehouseSlotItemsModal.vue'

definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Warehouse Expiry' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface ExpiryItem {
  id: number
  article_name: string | null
  article_number: string | null
  lot_number: string | null
  mhd: string
  amount: string
  weight_unit: string | null
  amount_of_units: number | null
  slot_code: string | null
  slot_name: string | null
  warehouse_name: string | null
  goods_in_id: number | null
  order_id: number | null
  shift_item_id: number | null
  color: string | null
  reserved: boolean
  blocked: boolean
}

interface ExpiryResponse {
  expired: ExpiryItem[]
  expiring: ExpiryItem[]
}

// ─── Days setting (persisted) ─────────────────────────────────────────────────

const STORAGE_KEY = 'warehouse_expiry_days'

const days = ref<number>(30)

onMounted(() => {
  const stored = localStorage.getItem(STORAGE_KEY)
  if (stored) {
    const n = parseInt(stored, 10)
    if (!isNaN(n) && n >= 0) days.value = n
  }
})

watch(days, (val) => {
  localStorage.setItem(STORAGE_KEY, String(val))
})

// ─── Data ─────────────────────────────────────────────────────────────────────

const api    = useApi()
const result = ref<ExpiryResponse>({ expired: [], expiring: [] })

const { refresh } = await useAsyncData('warehouse-expiry', async () => {
  const res = await api.get<ExpiryResponse>(`/api/warehouse/expiry?days=${days.value}`)
  result.value = res
})

watch(days, () => refresh())

// ─── Modal ────────────────────────────────────────────────────────────────────

const modalSlot = ref<ModalSlot | null>(null)

function openModal(item: ExpiryItem) {
  const slotItem: SlotItem = {
    id:              item.id,
    amount:          item.amount,
    article_name:    item.article_name,
    article_number:  item.article_number,
    weight_unit:     item.weight_unit,
    lot_number:      item.lot_number,
    mhd:             item.mhd,
    amount_of_units: item.amount_of_units,
    goods_in_id:     item.goods_in_id,
    order_id:        item.order_id,
    shift_item_id:   item.shift_item_id,
    reserved:        item.reserved,
    blocked:         item.blocked,
  }
  modalSlot.value = {
    code:  item.slot_code ?? '',
    name:  item.slot_name ?? '',
    items: [slotItem],
  }
}
</script>

<template>
  <div class="flex-1 overflow-auto p-8 bg-slate-50">

    <!-- Header -->
    <div class="mb-6 flex items-center gap-4">
      <h1 class="text-xl font-bold text-slate-900">Expiry Overview</h1>
      <div class="flex items-center gap-2 ml-auto">
        <label class="text-sm text-slate-600">Show items expiring within</label>
        <input
          v-model.number="days"
          type="number"
          min="0"
          class="w-20 text-sm border border-slate-300 rounded-lg px-3 py-1.5 text-center focus:outline-none focus:ring-2 focus:ring-blue-400"
        />
        <span class="text-sm text-slate-600">days</span>
      </div>
    </div>

    <!-- Expiring soon -->
    <section class="mb-8">
      <h2 class="text-sm font-semibold text-slate-500 uppercase tracking-wide mb-3">
        Expiring soon
        <span class="ml-2 text-xs font-normal normal-case text-slate-400">
          (within {{ days }} days)
        </span>
      </h2>

      <div v-if="result.expiring.length === 0" class="text-sm text-slate-400 py-4">
        No items expiring within {{ days }} days.
      </div>

      <div v-else class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-100 bg-slate-50 text-xs text-slate-500 uppercase tracking-wide">
              <th class="px-4 py-3 text-left font-medium">Article</th>
              <th class="px-4 py-3 text-left font-medium">Lot</th>
              <th class="px-4 py-3 text-left font-medium">MHD</th>
              <th class="px-4 py-3 text-left font-medium">Quantity</th>
              <th class="px-4 py-3 text-left font-medium">Slot</th>
              <th class="px-4 py-3 text-left font-medium">Source</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr
              v-for="item in result.expiring"
              :key="item.id"
              class="hover:bg-slate-50 cursor-pointer transition-colors"
              @click="openModal(item)"
            >
              <td class="px-4 py-3">
                <div class="font-medium text-slate-800">{{ item.article_name ?? '—' }}</div>
                <div class="text-xs text-slate-400 font-mono">{{ item.article_number }}</div>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ item.lot_number ?? '—' }}</td>
              <td class="px-4 py-3 font-medium text-amber-600">{{ item.mhd }}</td>
              <td class="px-4 py-3 text-slate-700">{{ item.amount }} {{ item.weight_unit ?? '' }}</td>
              <td class="px-4 py-3">
                <div class="font-mono text-xs text-slate-700">{{ item.slot_code ?? item.slot_name ?? '—' }}</div>
                <div class="text-xs text-slate-400">{{ item.warehouse_name }}</div>
              </td>
              <td class="px-4 py-3">
                <span v-if="item.goods_in_id" class="text-xs text-blue-600">GI #{{ item.goods_in_id }}</span>
                <span v-else-if="item.order_id" class="text-xs text-blue-600">Order #{{ item.order_id }}</span>
                <span v-else-if="item.shift_item_id" class="text-xs text-blue-600">Shift #{{ item.shift_item_id }}</span>
                <span v-else class="text-xs text-slate-400">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Already expired -->
    <section>
      <h2 class="text-sm font-semibold text-red-500 uppercase tracking-wide mb-3">
        Already expired
      </h2>

      <div v-if="result.expired.length === 0" class="text-sm text-slate-400 py-4">
        No expired items in warehouse.
      </div>

      <div v-else class="bg-white rounded-xl border border-red-200 overflow-hidden">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-red-100 bg-red-50 text-xs text-red-400 uppercase tracking-wide">
              <th class="px-4 py-3 text-left font-medium">Article</th>
              <th class="px-4 py-3 text-left font-medium">Lot</th>
              <th class="px-4 py-3 text-left font-medium">MHD</th>
              <th class="px-4 py-3 text-left font-medium">Quantity</th>
              <th class="px-4 py-3 text-left font-medium">Slot</th>
              <th class="px-4 py-3 text-left font-medium">Source</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-red-50">
            <tr
              v-for="item in result.expired"
              :key="item.id"
              class="hover:bg-red-50 cursor-pointer transition-colors"
              @click="openModal(item)"
            >
              <td class="px-4 py-3">
                <div class="font-medium text-slate-800">{{ item.article_name ?? '—' }}</div>
                <div class="text-xs text-slate-400 font-mono">{{ item.article_number }}</div>
              </td>
              <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ item.lot_number ?? '—' }}</td>
              <td class="px-4 py-3 font-medium text-red-600">{{ item.mhd }}</td>
              <td class="px-4 py-3 text-slate-700">{{ item.amount }} {{ item.weight_unit ?? '' }}</td>
              <td class="px-4 py-3">
                <div class="font-mono text-xs text-slate-700">{{ item.slot_code ?? item.slot_name ?? '—' }}</div>
                <div class="text-xs text-slate-400">{{ item.warehouse_name }}</div>
              </td>
              <td class="px-4 py-3">
                <span v-if="item.goods_in_id" class="text-xs text-blue-600">GI #{{ item.goods_in_id }}</span>
                <span v-else-if="item.order_id" class="text-xs text-blue-600">Order #{{ item.order_id }}</span>
                <span v-else-if="item.shift_item_id" class="text-xs text-blue-600">Shift #{{ item.shift_item_id }}</span>
                <span v-else class="text-xs text-slate-400">—</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

  </div>

  <WarehouseSlotItemsModal :slot="modalSlot" @close="modalSlot = null" />
</template>
```

- [ ] **Step 3.4 — Verify types compile**

```bash
cd frontend && npx nuxi typecheck 2>&1 | grep -E "error" | head -20
```

Expected: no errors.

- [ ] **Step 3.5 — Run the full test suite to catch regressions**

```bash
php artisan test
```

Expected: all tests pass.

- [ ] **Step 3.6 — Commit**

```bash
git add frontend/app/pages/warehouse/expiry.vue frontend/app/components/WarehouseSidebar.vue frontend/i18n/locales/en.json frontend/i18n/locales/de.json
git commit -m "feat: add warehouse expiry page with MHD expiry tracking"
```
