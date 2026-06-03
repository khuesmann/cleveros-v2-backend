# Orders CRUD + Pagination Fix Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add Orders (production) CRUD pages, fix missing pagination on the goods-out list, and expose `shift_items_count` + `created_at` in the orders API response.

**Architecture:** Four independent tasks — two backend tweaks (OrderController eager load + OrderResource fields) and three frontend files (goods-out pagination fix, orders index, orders detail). All changes are additive and non-breaking.

**Tech Stack:** Laravel 12 (PHP 8.3), Nuxt 4, Vue 3 Composition API, Tailwind CSS, `useApi` composable, `AppPagination` + `SearchableSelect` components.

---

### Task 1: Backend — OrderController index + OrderResource

**Files:**
- Modify: `app/Http/Controllers/Orders/OrderController.php:21-26`
- Modify: `app/Http/Resources/Orders/OrderResource.php:13-34`

- [ ] **Step 1: Update OrderController::index**

Replace the current `index()` body so it eager-loads `palletType` and counts `shiftItems`:

```php
public function index(): AnonymousResourceCollection
{
    return OrderResource::collection(
        Order::with(['product', 'productionLine', 'palletType'])
            ->withCount('shiftItems')
            ->orderBy('sort_number')
            ->paginate(25)
    );
}
```

- [ ] **Step 2: Update OrderResource — add created_at and shift_items_count**

Add two fields to the `toArray` return array (after `sort_number`, before `product`):

```php
'created_at'         => $this->created_at?->toDateTimeString(),
'shift_items_count'  => $this->shift_items_count ?? 0,
```

Full `toArray` after both edits:

```php
public function toArray(Request $request): array
{
    return [
        'id'                     => $this->id,
        'order_number'           => $this->order_number,
        'product_id'             => $this->product_id,
        'production_line_id'     => $this->production_line_id,
        'pallet_type_id'         => $this->pallet_type_id,
        'planned_quantity_units' => $this->planned_quantity_units,
        'planned_quantity_kg'    => $this->planned_quantity_kg,
        'completion_date'        => $this->completion_date?->toDateString(),
        'confirmed'              => $this->confirmed,
        'customer_order_number'  => $this->customer_order_number,
        'current_order_state'    => $this->current_order_state,
        'sort_number'            => $this->sort_number,
        'created_at'             => $this->created_at?->toDateTimeString(),
        'shift_items_count'      => $this->shift_items_count ?? 0,
        'product'                => ProductResource::make($this->whenLoaded('product')),
        'production_line'        => ProductionLineResource::make($this->whenLoaded('productionLine')),
        'pallet_type'            => PalletTypeResource::make($this->whenLoaded('palletType')),
        'shift_items'            => $this->whenLoaded('shiftItems', fn () => $this->shiftItems->map(fn ($s) => ['id' => $s->id])),
    ];
}
```

- [ ] **Step 3: Smoke-test the endpoint**

```bash
cd /projects/clever-os-v2
php artisan route:list --path=api/orders
```

Expected: routes for `GET /api/orders`, `POST /api/orders`, `GET /api/orders/{order}`, `PATCH /api/orders/{order}`, `DELETE /api/orders/{order}`, `POST /api/orders/{order}/confirm`.

- [ ] **Step 4: Commit (main repo)**

```bash
cd /projects/clever-os-v2
git add app/Http/Controllers/Orders/OrderController.php app/Http/Resources/Orders/OrderResource.php
git commit -m "feat: add palletType eager load, shift_items_count and created_at to order index response"
```

---

### Task 2: Goods-out pagination fix

**Files:**
- Modify: `frontend/app/pages/goods-out/index.vue`

- [ ] **Step 1: Add pagination refs and update the fetch**

In the `<script setup>` block, after the existing `const api = useApi()` line:

Replace:
```ts
const goodsOuts     = ref<GoodsOut[]>([])
const addresses     = ref<CustomerAddress[]>([])
const forwarders    = ref<Forwarder[]>([])
const htSenderNames = ref<HtSenderName[]>([])

await useAsyncData('goods-out-page', async () => {
  const [go, addr, fwd, ht] = await Promise.all([
    api.get<{ data: GoodsOut[] }>('/api/goods-out?per_page=500'),
    api.get<{ data: CustomerAddress[] }>('/api/settings/customer-addresses?per_page=500'),
    api.get<{ data: Forwarder[] }>('/api/settings/forwarders?per_page=500'),
    api.get<{ data: HtSenderName[] }>('/api/settings/ht-sender-names?per_page=500'),
  ])
  goodsOuts.value     = go.data ?? []
  addresses.value     = addr.data ?? []
  forwarders.value    = fwd.data ?? []
  htSenderNames.value = ht.data ?? []
})
```

With:
```ts
const goodsOuts     = ref<GoodsOut[]>([])
const addresses     = ref<CustomerAddress[]>([])
const forwarders    = ref<Forwarder[]>([])
const htSenderNames = ref<HtSenderName[]>([])

const currentPage = ref(1)
const pageSize    = ref(25)
const total       = ref(0)

interface PaginatedResponse<T> { data: T[]; meta: { total: number } }

async function fetchList() {
  const res = await api.get<PaginatedResponse<GoodsOut>>(
    `/api/goods-out?page=${currentPage.value}&per_page=${pageSize.value}`
  )
  goodsOuts.value = res.data ?? []
  total.value     = res.meta?.total ?? 0
}

await useAsyncData('goods-out-page', async () => {
  const [, addr, fwd, ht] = await Promise.all([
    fetchList(),
    api.get<{ data: CustomerAddress[] }>('/api/settings/customer-addresses?per_page=500'),
    api.get<{ data: Forwarder[] }>('/api/settings/forwarders?per_page=500'),
    api.get<{ data: HtSenderName[] }>('/api/settings/ht-sender-names?per_page=500'),
  ])
  addresses.value     = addr.data ?? []
  forwarders.value    = fwd.data ?? []
  htSenderNames.value = ht.data ?? []
})

watch([currentPage, pageSize], fetchList)
```

- [ ] **Step 2: Add AppPagination below the table**

In the template, after the closing `</div>` of the table wrapper (the one with class `bg-white border border-slate-200 rounded-xl overflow-hidden`) and before the closing `</div>` of `max-w-7xl mx-auto`:

```html
<AppPagination
  :total="total"
  :current-page="currentPage"
  :page-size="pageSize"
  @update:current-page="currentPage = $event"
  @update:page-size="pageSize = $event"
  class="mt-4"
/>
```

- [ ] **Step 3: Commit (frontend repo)**

```bash
cd /projects/clever-os-v2/frontend
git add app/pages/goods-out/index.vue
git commit -m "feat: add pagination to goods-out list"
```

---

### Task 3: Orders index page

**Files:**
- Modify (rewrite): `frontend/app/pages/orders/index.vue`

- [ ] **Step 1: Write the full orders index page**

Replace the entire file with:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Orders' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface Product        { id: number; name: string; product_number: string }
interface ProductionLine { id: number; name: string }
interface PalletType     { id: number; name: string }

interface Order {
  id: number
  order_number: string
  product_id: number
  production_line_id: number | null
  pallet_type_id: number | null
  planned_quantity_units: number
  planned_quantity_kg: number | string
  completion_date: string | null
  confirmed: boolean
  customer_order_number: string | null
  current_order_state: number
  sort_number: number
  created_at: string | null
  shift_items_count: number
  product?: Product
  production_line?: ProductionLine | null
  pallet_type?: PalletType | null
}

interface PaginatedResponse<T> { data: T[]; meta: { total: number } }

// ─── Data ─────────────────────────────────────────────────────────────────────

const api = useApi()

const orders          = ref<Order[]>([])
const products        = ref<Product[]>([])
const productionLines = ref<ProductionLine[]>([])
const palletTypes     = ref<PalletType[]>([])

const currentPage = ref(1)
const pageSize    = ref(25)
const total       = ref(0)

async function fetchList() {
  const res = await api.get<PaginatedResponse<Order>>(
    `/api/orders?page=${currentPage.value}&per_page=${pageSize.value}`
  )
  orders.value = res.data ?? []
  total.value  = res.meta?.total ?? 0
}

await useAsyncData('orders-page', async () => {
  const [, prods, lines, pallets] = await Promise.all([
    fetchList(),
    api.get<{ data: Product[] }>('/api/settings/products?per_page=500'),
    api.get<{ data: ProductionLine[] }>('/api/settings/production-lines?per_page=500'),
    api.get<{ data: PalletType[] }>('/api/settings/pallet-types?per_page=500'),
  ])
  products.value        = prods.data ?? []
  productionLines.value = lines.data ?? []
  palletTypes.value     = pallets.data ?? []
})

watch([currentPage, pageSize], fetchList)

// ─── Search ───────────────────────────────────────────────────────────────────

const search = ref('')

// ─── Sorting ──────────────────────────────────────────────────────────────────

type SortKey = 'order_number' | 'product_number' | 'name' | 'planned_quantity_units' | 'created_at' | 'completion_date' | 'shift_items_count' | 'confirmed'
const sortKey = ref<SortKey>('order_number')
const sortDir = ref<'asc' | 'desc'>('asc')

function toggleSort(key: SortKey) {
  if (sortKey.value === key) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortKey.value = key
    sortDir.value = 'asc'
  }
}

function sortIndicator(key: SortKey) {
  if (sortKey.value !== key) return '▲▼'
  return sortDir.value === 'asc' ? '▲' : '▼'
}

const filtered = computed(() => {
  const q = search.value.toLowerCase()
  let list = orders.value
  if (q) {
    list = list.filter(o =>
      o.order_number.toLowerCase().includes(q) ||
      o.product?.product_number.toLowerCase().includes(q) ||
      o.product?.name.toLowerCase().includes(q) ||
      o.customer_order_number?.toLowerCase().includes(q)
    )
  }
  return [...list].sort((a, b) => {
    let av: any, bv: any
    switch (sortKey.value) {
      case 'order_number':           av = a.order_number;               bv = b.order_number; break
      case 'product_number':         av = a.product?.product_number;    bv = b.product?.product_number; break
      case 'name':                   av = a.product?.name;              bv = b.product?.name; break
      case 'planned_quantity_units': av = a.planned_quantity_units;     bv = b.planned_quantity_units; break
      case 'created_at':             av = a.created_at;                 bv = b.created_at; break
      case 'completion_date':        av = a.completion_date;            bv = b.completion_date; break
      case 'shift_items_count':      av = a.shift_items_count;          bv = b.shift_items_count; break
      case 'confirmed':              av = a.confirmed ? 1 : 0;          bv = b.confirmed ? 1 : 0; break
    }
    if (av == null) av = ''
    if (bv == null) bv = ''
    if (av < bv) return sortDir.value === 'asc' ? -1 : 1
    if (av > bv) return sortDir.value === 'asc' ? 1 : -1
    return 0
  })
})

// ─── State helpers ────────────────────────────────────────────────────────────

const stateStyles: Record<number, string> = {
  1: 'bg-blue-100 text-blue-700',
  2: 'bg-amber-100 text-amber-700',
  3: 'bg-emerald-100 text-emerald-700',
  4: 'bg-orange-100 text-orange-700',
}

// ─── Create panel ─────────────────────────────────────────────────────────────

const panelOpen = ref(false)
const saving    = ref(false)
const saveError = ref('')

const form = reactive({
  order_number:            '',
  product_id:              null as number | null,
  production_line_id:      null as number | null,
  pallet_type_id:          null as number | null,
  planned_quantity_units:  null as number | null,
  planned_quantity_kg:     null as number | null,
  completion_date:         '',
  customer_order_number:   '',
  sort_number:             null as number | null,
})

function openNew() {
  Object.assign(form, {
    order_number: '', product_id: null, production_line_id: null, pallet_type_id: null,
    planned_quantity_units: null, planned_quantity_kg: null,
    completion_date: '', customer_order_number: '', sort_number: null,
  })
  saveError.value = ''
  panelOpen.value = true
}

function closePanel() { panelOpen.value = false }

const canSave = computed(() => !!form.order_number.trim() && !!form.product_id)

async function save() {
  saving.value    = true
  saveError.value = ''
  try {
    const body = {
      order_number:            form.order_number.trim(),
      product_id:              form.product_id,
      production_line_id:      form.production_line_id   || null,
      pallet_type_id:          form.pallet_type_id        || null,
      planned_quantity_units:  form.planned_quantity_units ?? 0,
      planned_quantity_kg:     form.planned_quantity_kg    ?? 0,
      completion_date:         form.completion_date        || null,
      customer_order_number:   form.customer_order_number.trim() || null,
      sort_number:             form.sort_number            ?? 0,
    }
    const res = await api.post<{ data: Order }>('/api/orders', body)
    navigateTo(`/orders/${res.data.id}`)
  } catch (e: any) {
    saveError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">

    <main class="flex-1 overflow-auto p-8">
      <div class="max-w-7xl mx-auto">

        <!-- Toolbar -->
        <div class="flex items-center gap-3 mb-6">
          <div class="relative flex-1 max-w-sm">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              v-model="search"
              type="text"
              placeholder="Search order number, product…"
              class="w-full pl-9 pr-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
            />
          </div>
          <button
            @click="openNew"
            class="ml-auto flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            New order
          </button>
        </div>

        <!-- Table -->
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div v-if="filtered.length === 0" class="py-16 text-center text-sm text-slate-400">
            {{ orders.length === 0 ? 'No orders yet.' : 'No results match your search.' }}
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-slate-100 text-left">
                  <th
                    v-for="col in [
                      { key: 'order_number',           label: 'Order number' },
                      { key: 'product_number',         label: 'Product no.' },
                      { key: 'name',                   label: 'Name' },
                      { key: 'planned_quantity_units', label: 'Planned qty' },
                      { key: 'created_at',             label: 'Created' },
                      { key: 'completion_date',        label: 'Collection date' },
                      { key: 'shift_items_count',      label: 'Shifts' },
                      { key: 'confirmed',              label: 'Planning' },
                    ]"
                    :key="col.key"
                    class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide cursor-pointer select-none whitespace-nowrap hover:text-slate-700"
                    @click="toggleSort(col.key as any)"
                  >
                    {{ col.label }} <span class="text-[10px] text-slate-400">{{ sortIndicator(col.key as any) }}</span>
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr
                  v-for="o in filtered" :key="o.id"
                  class="hover:bg-slate-50 transition-colors cursor-pointer"
                  @click="navigateTo(`/orders/${o.id}`)"
                >
                  <td class="px-4 py-3 font-medium text-slate-900">{{ o.order_number }}</td>
                  <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ o.product?.product_number ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-700">{{ o.product?.name ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500">
                    {{ o.planned_quantity_units ?? 0 }} units / {{ o.planned_quantity_kg ?? 0 }} kg
                  </td>
                  <td class="px-4 py-3 text-slate-500">{{ o.created_at?.slice(0, 10) ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500">{{ o.completion_date ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500 text-center">{{ o.shift_items_count }}</td>
                  <td class="px-4 py-3">
                    <span
                      class="inline-block text-xs font-medium px-2 py-0.5 rounded-full"
                      :class="o.confirmed ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'"
                    >{{ o.confirmed ? 'Confirmed' : 'Open' }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <AppPagination
          :total="total"
          :current-page="currentPage"
          :page-size="pageSize"
          @update:current-page="currentPage = $event"
          @update:page-size="pageSize = $event"
          class="mt-4"
        />

      </div>
    </main>

    <!-- Backdrop -->
    <div v-if="panelOpen" class="fixed inset-0 bg-black/20 z-40" @click="closePanel" />

    <!-- Create panel -->
    <aside
      v-if="panelOpen"
      class="fixed inset-y-0 right-0 w-full max-w-[30rem] bg-white border-l border-slate-200 flex flex-col overflow-y-auto z-50 shadow-xl"
    >
      <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
        <h2 class="font-semibold text-slate-800 text-sm">New order</h2>
        <button @click="closePanel" class="text-slate-400 hover:text-slate-700">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      <div class="flex-1 p-6 space-y-5">

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Order number <span class="text-red-400">*</span></label>
          <input v-model="form.order_number" type="text" placeholder="e.g. A-2024-001"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Product <span class="text-red-400">*</span></label>
          <SearchableSelect
            v-model="form.product_id"
            :options="products.map(p => ({ id: p.id, name: `${p.product_number} — ${p.name}` }))"
            placeholder="Select product…"
          />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Production line <span class="text-slate-400">(optional)</span></label>
          <SearchableSelect
            v-model="form.production_line_id"
            :options="productionLines"
            placeholder="Select production line…"
            :clearable="true"
          />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Pallet type <span class="text-slate-400">(optional)</span></label>
          <SearchableSelect
            v-model="form.pallet_type_id"
            :options="palletTypes"
            placeholder="Select pallet type…"
            :clearable="true"
          />
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Planned qty (units)</label>
            <input v-model.number="form.planned_quantity_units" type="number" min="0" placeholder="0"
              class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Planned qty (kg)</label>
            <input v-model.number="form.planned_quantity_kg" type="number" min="0" step="0.01" placeholder="0"
              class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
          </div>
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Collection date <span class="text-slate-400">(optional)</span></label>
          <input v-model="form.completion_date" type="date"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Customer order number <span class="text-slate-400">(optional)</span></label>
          <input v-model="form.customer_order_number" type="text" placeholder="e.g. ORD-1234"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Sort number <span class="text-slate-400">(optional)</span></label>
          <input v-model.number="form.sort_number" type="number" min="0" placeholder="0"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        </div>

      </div>

      <div class="border-t border-slate-200 px-6 py-4 flex items-center justify-between">
        <p v-if="saveError" class="text-xs text-red-600 max-w-[16rem]">{{ saveError }}</p>
        <div v-else />
        <button
          @click="save"
          :disabled="saving || !canSave"
          class="flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
        >
          <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
          </svg>
          {{ saving ? 'Creating…' : 'Create' }}
        </button>
      </div>
    </aside>

  </div>
</template>
```

- [ ] **Step 2: Commit (frontend repo)**

```bash
cd /projects/clever-os-v2/frontend
git add app/pages/orders/index.vue
git commit -m "feat: orders index page with pagination, sorting and create panel"
```

---

### Task 4: Orders detail page

**Files:**
- Create: `frontend/app/pages/orders/[id].vue`

- [ ] **Step 1: Write the full orders detail page**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface Product        { id: number; name: string; product_number: string }
interface ProductionLine { id: number; name: string }
interface PalletType     { id: number; name: string }

interface Order {
  id: number
  order_number: string
  product_id: number
  production_line_id: number | null
  pallet_type_id: number | null
  planned_quantity_units: number
  planned_quantity_kg: number | string
  completion_date: string | null
  confirmed: boolean
  customer_order_number: string | null
  current_order_state: number
  sort_number: number
  created_at: string | null
  shift_items_count: number
  product?: Product
  production_line?: ProductionLine | null
  pallet_type?: PalletType | null
  shift_items?: { id: number }[]
}

// ─── Route + data ─────────────────────────────────────────────────────────────

const route = useRoute()
const api   = useApi()
const id    = route.params.id as string

useSeoMeta({ title: computed(() => order.value ? `Order #${order.value.order_number}` : 'Order') })

const order           = ref<Order | null>(null)
const productionLines = ref<ProductionLine[]>([])
const palletTypes     = ref<PalletType[]>([])

await useAsyncData(`order-${id}`, async () => {
  const [ord, lines, pallets] = await Promise.all([
    api.get<{ data: Order }>(`/api/orders/${id}`),
    api.get<{ data: ProductionLine[] }>('/api/settings/production-lines?per_page=500'),
    api.get<{ data: PalletType[] }>('/api/settings/pallet-types?per_page=500'),
  ])
  order.value           = ord.data
  productionLines.value = lines.data ?? []
  palletTypes.value     = pallets.data ?? []
})

// ─── State badge ─────────────────────────────────────────────────────────────

const stateLabels: Record<number, string> = {
  1: 'Planned',
  2: 'In Production',
  3: 'Completed',
  4: 'Edited',
}

const stateStyles: Record<number, string> = {
  1: 'bg-blue-100 text-blue-700',
  2: 'bg-amber-100 text-amber-700',
  3: 'bg-emerald-100 text-emerald-700',
  4: 'bg-orange-100 text-orange-700',
}

// ─── Confirm toggle ───────────────────────────────────────────────────────────

const confirming = ref(false)

async function toggleConfirm() {
  confirming.value = true
  try {
    const res = await api.post<{ data: Order }>(`/api/orders/${id}/confirm`, {})
    order.value = res.data
  } finally {
    confirming.value = false
  }
}

// ─── Delete ───────────────────────────────────────────────────────────────────

const showDeleteConfirm = ref(false)
const deleting          = ref(false)
const deleteError       = ref('')

async function deleteOrder() {
  deleting.value    = true
  deleteError.value = ''
  try {
    await api.delete(`/api/orders/${id}`)
    navigateTo('/orders')
  } catch (e: any) {
    deleteError.value       = e.data?.message ?? 'Failed to delete.'
    showDeleteConfirm.value = false
  } finally {
    deleting.value = false
  }
}

// ─── Edit details card ────────────────────────────────────────────────────────

const editing   = ref(false)
const saving    = ref(false)
const saveError = ref('')

const editForm = reactive({
  order_number:           '',
  production_line_id:     null as number | null,
  pallet_type_id:         null as number | null,
  planned_quantity_units: null as number | null,
  planned_quantity_kg:    null as number | null,
  completion_date:        '',
  customer_order_number:  '',
  sort_number:            null as number | null,
})

function startEdit() {
  if (!order.value) return
  Object.assign(editForm, {
    order_number:           order.value.order_number,
    production_line_id:     order.value.production_line_id,
    pallet_type_id:         order.value.pallet_type_id,
    planned_quantity_units: order.value.planned_quantity_units,
    planned_quantity_kg:    Number(order.value.planned_quantity_kg),
    completion_date:        order.value.completion_date ?? '',
    customer_order_number:  order.value.customer_order_number ?? '',
    sort_number:            order.value.sort_number,
  })
  saveError.value = ''
  editing.value   = true
}

function cancelEdit() { editing.value = false }

async function saveEdit() {
  saving.value    = true
  saveError.value = ''
  try {
    const body = {
      order_number:           editForm.order_number.trim(),
      production_line_id:     editForm.production_line_id  || null,
      pallet_type_id:         editForm.pallet_type_id       || null,
      planned_quantity_units: editForm.planned_quantity_units ?? 0,
      planned_quantity_kg:    editForm.planned_quantity_kg    ?? 0,
      completion_date:        editForm.completion_date        || null,
      customer_order_number:  editForm.customer_order_number.trim() || null,
      sort_number:            editForm.sort_number            ?? 0,
    }
    const res = await api.patch<{ data: Order }>(`/api/orders/${id}`, body)
    order.value   = res.data
    editing.value = false
  } catch (e: any) {
    saveError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">
    <main class="flex-1 overflow-auto p-8">
      <div class="max-w-4xl mx-auto space-y-6" v-if="order">

        <!-- Header bar -->
        <div class="flex items-center gap-3 flex-wrap">
          <NuxtLink to="/orders" class="text-slate-400 hover:text-slate-700 transition-colors">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
          </NuxtLink>

          <h1 class="text-lg font-semibold text-slate-900">Order #{{ order.order_number }}</h1>

          <span
            class="inline-block text-xs font-medium px-2.5 py-1 rounded-full"
            :class="stateStyles[order.current_order_state] ?? 'bg-slate-100 text-slate-600'"
          >{{ stateLabels[order.current_order_state] ?? 'Unknown' }}</span>

          <div class="ml-auto flex items-center gap-2">
            <!-- Confirm toggle -->
            <button
              @click="toggleConfirm"
              :disabled="confirming"
              class="text-sm font-medium px-4 py-2 rounded-lg border transition-colors disabled:opacity-50"
              :class="order.confirmed
                ? 'border-slate-300 text-slate-700 hover:bg-slate-50'
                : 'border-emerald-500 text-emerald-700 hover:bg-emerald-50'"
            >
              {{ confirming ? '…' : (order.confirmed ? 'Unconfirm planning' : 'Confirm planning') }}
            </button>

            <!-- Delete -->
            <button
              v-if="!showDeleteConfirm"
              @click="showDeleteConfirm = true"
              class="text-sm font-medium px-4 py-2 rounded-lg border border-red-300 text-red-600 hover:bg-red-50 transition-colors"
            >Delete</button>
          </div>
        </div>

        <!-- Delete confirm banner -->
        <div v-if="showDeleteConfirm" class="bg-red-50 border border-red-200 rounded-xl p-4 flex items-center gap-3">
          <p class="text-sm text-red-700 flex-1">
            {{ deleteError || 'Delete this order? This cannot be undone.' }}
          </p>
          <button
            @click="deleteOrder"
            :disabled="deleting"
            class="text-sm font-medium px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 disabled:opacity-50 transition-colors"
          >{{ deleting ? 'Deleting…' : 'Confirm delete' }}</button>
          <button
            @click="showDeleteConfirm = false; deleteError = ''"
            class="text-sm text-slate-500 hover:text-slate-700"
          >Cancel</button>
        </div>

        <!-- Details card -->
        <div class="bg-white border border-slate-200 rounded-xl">
          <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100">
            <h2 class="text-sm font-semibold text-slate-700">Details</h2>
            <div class="flex items-center gap-2">
              <p v-if="saveError" class="text-xs text-red-600">{{ saveError }}</p>
              <template v-if="!editing">
                <button @click="startEdit" class="text-xs font-medium text-blue-600 hover:text-blue-700">Edit</button>
              </template>
              <template v-else>
                <button @click="cancelEdit" class="text-xs font-medium text-slate-500 hover:text-slate-700">Cancel</button>
                <button
                  @click="saveEdit"
                  :disabled="saving"
                  class="text-xs font-medium text-white bg-blue-600 hover:bg-blue-700 px-3 py-1 rounded-lg disabled:opacity-50 transition-colors"
                >{{ saving ? 'Saving…' : 'Save' }}</button>
              </template>
            </div>
          </div>

          <div class="p-6 grid grid-cols-2 gap-x-8 gap-y-5">

            <!-- Product — read-only -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Product</p>
              <p class="text-sm text-slate-900">
                {{ order.product ? `${order.product.product_number} — ${order.product.name}` : '—' }}
              </p>
            </div>

            <!-- Order number -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Order number</p>
              <template v-if="editing">
                <input v-model="editForm.order_number" type="text"
                  class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.order_number }}</p>
            </div>

            <!-- Production line -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Production line</p>
              <template v-if="editing">
                <SearchableSelect
                  v-model="editForm.production_line_id"
                  :options="productionLines"
                  placeholder="Select production line…"
                  :clearable="true"
                />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.production_line?.name ?? '—' }}</p>
            </div>

            <!-- Pallet type -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Pallet type</p>
              <template v-if="editing">
                <SearchableSelect
                  v-model="editForm.pallet_type_id"
                  :options="palletTypes"
                  placeholder="Select pallet type…"
                  :clearable="true"
                />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.pallet_type?.name ?? '—' }}</p>
            </div>

            <!-- Planned qty -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Planned qty (units)</p>
              <template v-if="editing">
                <input v-model.number="editForm.planned_quantity_units" type="number" min="0"
                  class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.planned_quantity_units }}</p>
            </div>

            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Planned qty (kg)</p>
              <template v-if="editing">
                <input v-model.number="editForm.planned_quantity_kg" type="number" min="0" step="0.01"
                  class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.planned_quantity_kg }}</p>
            </div>

            <!-- Collection date -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Collection date</p>
              <template v-if="editing">
                <input v-model="editForm.completion_date" type="date"
                  class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.completion_date ?? '—' }}</p>
            </div>

            <!-- Customer order number -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Customer order number</p>
              <template v-if="editing">
                <input v-model="editForm.customer_order_number" type="text"
                  class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.customer_order_number ?? '—' }}</p>
            </div>

            <!-- Sort number -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Sort number</p>
              <template v-if="editing">
                <input v-model.number="editForm.sort_number" type="number" min="0"
                  class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
              </template>
              <p v-else class="text-sm text-slate-900">{{ order.sort_number }}</p>
            </div>

            <!-- Planning badge -->
            <div>
              <p class="text-xs font-medium text-slate-500 mb-1">Planning</p>
              <span
                class="inline-block text-xs font-medium px-2 py-0.5 rounded-full"
                :class="order.confirmed ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600'"
              >{{ order.confirmed ? 'Confirmed' : 'Open' }}</span>
            </div>

          </div>
        </div>

        <!-- Shifts card -->
        <div class="bg-white border border-slate-200 rounded-xl">
          <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-sm font-semibold text-slate-700">Shifts</h2>
          </div>

          <div v-if="!order.shift_items || order.shift_items.length === 0" class="py-12 text-center text-sm text-slate-400">
            No shifts yet — shifts can be added from the production module.
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-slate-100 text-left">
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Shift ID</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr v-for="s in order.shift_items" :key="s.id" class="hover:bg-slate-50">
                  <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ s.id }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    </main>
  </div>
</template>
```

- [ ] **Step 2: Commit (frontend repo)**

```bash
cd /projects/clever-os-v2/frontend
git add app/pages/orders/[id].vue
git commit -m "feat: orders detail page with edit-in-place, confirm toggle and shifts list"
```

---

## Self-Review

**Spec coverage:**
- Backend `withCount('shiftItems')` + `palletType` → Task 1 Step 1 ✓
- `created_at` + `shift_items_count` in OrderResource → Task 1 Step 2 ✓
- Goods-out pagination → Task 2 ✓
- Orders index: 8 sortable columns, pagination, create panel, `POST /api/orders` → navigate to `/orders/{id}` → Task 3 ✓
- Orders detail: edit-in-place, confirm toggle, delete with error, shifts list → Task 4 ✓
- State badges (Planned/In Production/Completed/Edited) → Task 4 ✓
- Product read-only on detail → Task 4 ✓

**Placeholder scan:** None found — all code blocks are complete.

**Type consistency:** `Order` interface consistent across Task 3 and Task 4. `PaginatedResponse<T>` used consistently in Tasks 2 and 3. `fetchList()` pattern used in Tasks 2 and 3.
