# Goods Out CRUD Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the Goods Out frontend module — a list page with create panel and a detail page with editable header, product line items, and activity log.

**Architecture:** Mirror the existing Goods In pages exactly. Index replaces the placeholder with a table + slide-over create panel; detail page is a standalone route with edit-in-place, inline product form, and status advancement. One small backend change (eager-load more relations in the index query) is the only server-side touch.

**Tech Stack:** Nuxt 4, Vue 3, TypeScript, Tailwind CSS, `useApi` composable, `SearchableSelect` component, Laravel 12 API (already complete).

---

## File Map

| Action | Path |
|---|---|
| Modify | `app/Http/Controllers/GoodsOut/GoodsOutController.php` — update `index()` eager loads |
| Modify | `frontend/app/pages/goods-out/index.vue` — replace placeholder |
| Create | `frontend/app/pages/goods-out/[id].vue` — new detail page |

---

### Task 1: Update GoodsOutController index to eager-load products, forwarder and htSenderName

The index currently only loads `customerAddress` and `status`. The list page needs `forwarder`, `htSenderName`, and `products` (with `palletType`) to display all required columns.

**Files:**
- Modify: `app/Http/Controllers/GoodsOut/GoodsOutController.php:24`

- [ ] **Step 1: Update the index query**

Open `app/Http/Controllers/GoodsOut/GoodsOutController.php`. Replace the `index` method body:

```php
public function index(): AnonymousResourceCollection
{
    return GoodsOutResource::collection(
        GoodsOut::with(['customerAddress', 'forwarder', 'htSenderName', 'status', 'products.palletType'])
            ->latest()
            ->paginate(25)
    );
}
```

- [ ] **Step 2: Verify the response shape**

Start the Laravel server if not running, then run:

```bash
curl -s -H "Authorization: Bearer <token>" -H "X-Tenant: <tenant>" \
  http://localhost:8000/api/goods-out | jq '.data[0] | {id, forwarder, ht_sender_name, products}'
```

Expected: the first record (if any) now includes `forwarder`, `ht_sender_name`, and `products` arrays. If no records exist, the empty array `[]` is fine.

- [ ] **Step 3: Commit**

```bash
git add app/Http/Controllers/GoodsOut/GoodsOutController.php
git commit -m "feat: eager-load forwarder, htSenderName and products in goods-out index"
```

---

### Task 2: Implement goods-out/index.vue

Replace the placeholder with the full list + create slide-over panel. Mirrors `frontend/app/pages/goods-in/index.vue` closely.

**Files:**
- Modify: `frontend/app/pages/goods-out/index.vue`

- [ ] **Step 1: Replace the file with the full implementation**

Overwrite `frontend/app/pages/goods-out/index.vue` entirely:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Goods Out' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface CustomerAddress { id: number; name: string }
interface Forwarder       { id: number; name: string }
interface HtSenderName    { id: number; name: string }
interface Status          { id: number; code: string; name: string }
interface GoodsOutProduct { id: number; ordered_amount: number; units_per_pallet: number }

interface GoodsOut {
  id: number
  customer_address_id: number
  forwarder_id: number | null
  ht_sender_name_id: number | null
  delivery_slip: string | null
  collection_at: string | null
  delivery_at: string | null
  customer_order_number: string | null
  customer_address?: CustomerAddress
  forwarder?: Forwarder | null
  status?: Status
  ht_sender_name?: HtSenderName | null
  products?: GoodsOutProduct[]
}

// ─── Data ─────────────────────────────────────────────────────────────────────

const api = useApi()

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

// ─── Search ───────────────────────────────────────────────────────────────────

const search = ref('')
const filtered = computed(() => {
  const q = search.value.toLowerCase()
  if (!q) return goodsOuts.value
  return goodsOuts.value.filter(g =>
    g.customer_address?.name.toLowerCase().includes(q) ||
    g.forwarder?.name.toLowerCase().includes(q) ||
    g.ht_sender_name?.name.toLowerCase().includes(q) ||
    g.delivery_slip?.toLowerCase().includes(q) ||
    g.status?.name.toLowerCase().includes(q)
  )
})

// ─── Status helpers ───────────────────────────────────────────────────────────

const statusStyles: Record<string, string> = {
  open:      'bg-blue-100 text-blue-700',
  packed:    'bg-amber-100 text-amber-700',
  completed: 'bg-emerald-100 text-emerald-700',
}

// ─── Derived counts ───────────────────────────────────────────────────────────

function palletCount(products: GoodsOutProduct[] = []): number {
  return products.reduce(
    (sum, p) => sum + (p.units_per_pallet > 0 ? Math.ceil(p.ordered_amount / p.units_per_pallet) : 0),
    0
  )
}

// ─── Create panel ─────────────────────────────────────────────────────────────

const panelOpen = ref(false)
const saving    = ref(false)
const saveError = ref('')

const form = reactive({
  customer_address_id:   null as number | null,
  forwarder_id:          null as number | null,
  ht_sender_name_id:     null as number | null,
  delivery_slip:         '',
  collection_at:         '',
  delivery_at:           '',
  customer_order_number: '',
})

function openNew() {
  Object.assign(form, {
    customer_address_id: null, forwarder_id: null, ht_sender_name_id: null,
    delivery_slip: '', collection_at: '', delivery_at: '', customer_order_number: '',
  })
  saveError.value = ''
  panelOpen.value = true
}

function closePanel() { panelOpen.value = false }

const canSave = computed(() => !!form.customer_address_id)

async function save() {
  saving.value    = true
  saveError.value = ''
  try {
    const body = {
      customer_address_id:   form.customer_address_id,
      forwarder_id:          form.forwarder_id                  || null,
      ht_sender_name_id:     form.ht_sender_name_id             || null,
      delivery_slip:         form.delivery_slip.trim()          || null,
      collection_at:         form.collection_at                 || null,
      delivery_at:           form.delivery_at                   || null,
      customer_order_number: form.customer_order_number.trim()  || null,
    }
    const res = await api.post<{ data: GoodsOut }>('/api/goods-out', body)
    navigateTo(`/goods-out/${res.data.id}`)
  } catch (e: any) {
    saveError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">

    <!-- List -->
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
              placeholder="Search address, forwarder, slip…"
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
            New goods out
          </button>
        </div>

        <!-- Table -->
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div v-if="filtered.length === 0" class="py-16 text-center text-sm text-slate-400">
            {{ goodsOuts.length === 0 ? 'No goods-out records yet.' : 'No results match your search.' }}
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-slate-100 text-left">
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">#</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Status</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Collection date</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Delivery date</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Delivery address</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Shipping address</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Forwarder</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Delivery slip</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide text-right">Products</th>
                  <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide text-right">Pallets</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100">
                <tr
                  v-for="g in filtered" :key="g.id"
                  class="hover:bg-slate-50 transition-colors cursor-pointer"
                  @click="navigateTo(`/goods-out/${g.id}`)"
                >
                  <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ g.id }}</td>
                  <td class="px-4 py-3">
                    <span
                      v-if="g.status"
                      class="inline-block text-xs font-medium px-2 py-0.5 rounded-full"
                      :class="statusStyles[g.status.code] ?? 'bg-slate-100 text-slate-600'"
                    >{{ g.status.name }}</span>
                  </td>
                  <td class="px-4 py-3 text-slate-500">{{ g.collection_at?.slice(0, 10) ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500">{{ g.delivery_at?.slice(0, 10) ?? '—' }}</td>
                  <td class="px-4 py-3 font-medium text-slate-900">{{ g.customer_address?.name ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500">{{ g.ht_sender_name?.name ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500">{{ g.forwarder?.name ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500">{{ g.delivery_slip ?? '—' }}</td>
                  <td class="px-4 py-3 text-slate-500 text-right">{{ g.products?.length ?? 0 }}</td>
                  <td class="px-4 py-3 text-slate-500 text-right">{{ palletCount(g.products) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div>
    </main>

    <!-- Backdrop -->
    <div
      v-if="panelOpen"
      class="fixed inset-0 bg-black/20 z-40"
      @click="closePanel"
    />

    <!-- Create panel -->
    <aside
      v-if="panelOpen"
      class="fixed inset-y-0 right-0 w-full max-w-[30rem] bg-white border-l border-slate-200 flex flex-col overflow-y-auto z-50 shadow-xl"
    >
      <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
        <h2 class="font-semibold text-slate-800 text-sm">New goods out</h2>
        <button @click="closePanel" class="text-slate-400 hover:text-slate-700">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      <div class="flex-1 p-6 space-y-5">

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Delivery address <span class="text-red-400">*</span></label>
          <SearchableSelect
            v-model="form.customer_address_id"
            :options="addresses"
            placeholder="Select delivery address…"
          />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Shipping address <span class="text-slate-400">(optional)</span></label>
          <SearchableSelect
            v-model="form.ht_sender_name_id"
            :options="htSenderNames"
            placeholder="Select shipping address…"
            :clearable="true"
          />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Forwarder <span class="text-slate-400">(optional)</span></label>
          <SearchableSelect
            v-model="form.forwarder_id"
            :options="forwarders"
            placeholder="Select forwarder…"
            :clearable="true"
          />
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Collection date <span class="text-slate-400">(optional)</span></label>
            <input v-model="form.collection_at" type="date"
              class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Delivery date <span class="text-slate-400">(optional)</span></label>
            <input v-model="form.delivery_at" type="date"
              class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
          </div>
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Delivery slip <span class="text-slate-400">(optional)</span></label>
          <input v-model="form.delivery_slip" type="text" placeholder="e.g. LS-20240512"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        </div>

        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Customer order number <span class="text-slate-400">(optional)</span></label>
          <input v-model="form.customer_order_number" type="text" placeholder="e.g. ORD-1234"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        </div>

        <p class="text-xs text-slate-400">Products can be added after creation on the detail page.</p>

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

- [ ] **Step 2: Commit**

```bash
git add frontend/app/pages/goods-out/index.vue
git commit -m "feat: goods-out list page with create panel"
```

---

### Task 3: Create goods-out/[id].vue — detail page

Full detail page: header with status/advance/delete, editable details card, product line items with inline form, activity log.

**Files:**
- Create: `frontend/app/pages/goods-out/[id].vue`

- [ ] **Step 1: Create the file**

Create `frontend/app/pages/goods-out/[id].vue` with the following content:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface CustomerAddress { id: number; name: string; street: string; city: string; postal_code: string; country: string }
interface Forwarder       { id: number; name: string }
interface HtSenderName    { id: number; name: string }
interface PalletType      { id: number; name: string }
interface Status          { id: number; code: string; name: string }
interface Product         { id: number; product_number: string; name: string }
interface Article         { id: number; article_number: string; article_name?: { name: string } }

interface GoodsOutProduct {
  id: number
  goods_out_id: number
  saleable_type: 'product' | 'article'
  saleable_id: number
  pallet_type_id: number | null
  ordered_amount: number
  units_per_pallet: number
  is_external: boolean
  sequence_number: number
  pallet_type?: PalletType | null
}

interface GoodsOutLog {
  id: number
  action: string
  description: string
  created_at: string
}

interface GoodsOut {
  id: number
  customer_address_id: number
  forwarder_id: number | null
  goods_out_status_id: number
  ht_sender_name_id: number | null
  delivery_slip: string | null
  collection_at: string | null
  delivery_at: string | null
  customer_order_number: string | null
  customer_address?: CustomerAddress
  forwarder?: Forwarder | null
  status?: Status
  ht_sender_name?: HtSenderName | null
  products?: GoodsOutProduct[]
  logs?: GoodsOutLog[]
}

// ─── Load ─────────────────────────────────────────────────────────────────────

const route = useRoute()
const api   = useApi()
const id    = route.params.id as string

const goodsOut    = ref<GoodsOut | null>(null)
const products    = ref<Product[]>([])
const articles    = ref<Article[]>([])
const forwarders  = ref<Forwarder[]>([])
const htSenders   = ref<HtSenderName[]>([])
const palletTypes = ref<PalletType[]>([])

const { error } = await useAsyncData(`goods-out-${id}`, async () => {
  const [go, prods, arts, fwds, ht, pt] = await Promise.all([
    api.get<{ data: GoodsOut }>(`/api/goods-out/${id}`),
    api.get<{ data: Product[] }>('/api/settings/products?per_page=500'),
    api.get<{ data: Article[] }>('/api/settings/articles?per_page=500'),
    api.get<{ data: Forwarder[] }>('/api/settings/forwarders?per_page=500'),
    api.get<{ data: HtSenderName[] }>('/api/settings/ht-sender-names?per_page=500'),
    api.get<{ data: PalletType[] }>('/api/settings/pallet-types?per_page=500'),
  ])
  goodsOut.value    = go.data
  products.value    = prods.data ?? []
  articles.value    = arts.data ?? []
  forwarders.value  = fwds.data ?? []
  htSenders.value   = ht.data ?? []
  palletTypes.value = pt.data ?? []
})

if (error.value || !goodsOut.value) {
  throw createError({ statusCode: 404, message: 'Goods-out not found' })
}

useSeoMeta({ title: `Goods Out #${id}` })

// ─── Status helpers ───────────────────────────────────────────────────────────

const statusStyles: Record<string, string> = {
  open:      'bg-blue-100 text-blue-700',
  packed:    'bg-amber-100 text-amber-700',
  completed: 'bg-emerald-100 text-emerald-700',
}

const nextStatusLabel: Record<string, string> = {
  open:   'Mark as packed',
  packed: 'Mark as completed',
}

const canAdvance = computed(() =>
  !!goodsOut.value?.status?.code && goodsOut.value.status.code in nextStatusLabel
)

// ─── Edit details ─────────────────────────────────────────────────────────────

const editing   = ref(false)
const saving    = ref(false)
const saveError = ref('')

const form = reactive({
  forwarder_id:          null as number | null,
  ht_sender_name_id:     null as number | null,
  delivery_slip:         '',
  collection_at:         '',
  delivery_at:           '',
  customer_order_number: '',
})

function startEdit() {
  const g = goodsOut.value!
  Object.assign(form, {
    forwarder_id:          g.forwarder_id,
    ht_sender_name_id:     g.ht_sender_name_id,
    delivery_slip:         g.delivery_slip              ?? '',
    collection_at:         g.collection_at?.slice(0, 10) ?? '',
    delivery_at:           g.delivery_at?.slice(0, 10)   ?? '',
    customer_order_number: g.customer_order_number      ?? '',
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
      forwarder_id:          form.forwarder_id,
      ht_sender_name_id:     form.ht_sender_name_id,
      delivery_slip:         form.delivery_slip.trim()          || null,
      collection_at:         form.collection_at                 || null,
      delivery_at:           form.delivery_at                   || null,
      customer_order_number: form.customer_order_number.trim()  || null,
    }
    const res = await api.patch<{ data: GoodsOut }>(`/api/goods-out/${id}`, body)
    Object.assign(goodsOut.value!, res.data)
    editing.value = false
  } catch (e: any) {
    saveError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    saving.value = false
  }
}

// ─── Advance ──────────────────────────────────────────────────────────────────

const advancing    = ref(false)
const advanceError = ref('')

async function advance() {
  advancing.value    = true
  advanceError.value = ''
  try {
    const res = await api.post<{ data: GoodsOut }>(`/api/goods-out/${id}/advance`, {})
    Object.assign(goodsOut.value!, res.data)
  } catch (e: any) {
    advanceError.value = e.data?.message ?? 'Failed to advance status.'
  } finally {
    advancing.value = false
  }
}

// ─── Delete ───────────────────────────────────────────────────────────────────

const confirmDelete = ref(false)
const deleting      = ref(false)

async function deleteGoodsOut() {
  deleting.value = true
  try {
    await api.delete(`/api/goods-out/${id}`)
    navigateTo('/goods-out')
  } finally {
    deleting.value = false
  }
}

// ─── Product line items ───────────────────────────────────────────────────────

const productFormOpen  = ref(false)
const editingProductId = ref<number | null>(null)
const productSaving    = ref(false)
const productError     = ref('')

const productForm = reactive({
  saleable_type:    'product' as 'product' | 'article',
  saleable_id:      null as number | null,
  pallet_type_id:   null as number | null,
  ordered_amount:   '',
  units_per_pallet: '',
  is_external:      false,
})

const productOptions = computed(() =>
  products.value.map(p => ({ id: p.id, name: `${p.product_number} — ${p.name}` }))
)
const articleOptions = computed(() =>
  articles.value.map(a => ({ id: a.id, name: `${a.article_number} — ${a.article_name?.name ?? '?'}` }))
)
const saleableOptions = computed(() =>
  productForm.saleable_type === 'product' ? productOptions.value : articleOptions.value
)
const palletTypeOptions = computed(() =>
  palletTypes.value.map(pt => ({ id: pt.id, name: pt.name }))
)

function nextSequenceNumber(): number {
  const prods = goodsOut.value?.products ?? []
  if (prods.length === 0) return 1
  return Math.max(...prods.map(p => p.sequence_number)) + 1
}

function openAddProduct() {
  editingProductId.value = null
  Object.assign(productForm, {
    saleable_type: 'product', saleable_id: null, pallet_type_id: null,
    ordered_amount: '', units_per_pallet: '', is_external: false,
  })
  productError.value    = ''
  productFormOpen.value = true
}

function openEditProduct(p: GoodsOutProduct) {
  editingProductId.value = p.id
  Object.assign(productForm, {
    saleable_type:    p.saleable_type,
    saleable_id:      p.saleable_id,
    pallet_type_id:   p.pallet_type_id,
    ordered_amount:   String(p.ordered_amount),
    units_per_pallet: String(p.units_per_pallet),
    is_external:      p.is_external,
  })
  productError.value    = ''
  productFormOpen.value = true
}

function cancelProductForm() {
  productFormOpen.value  = false
  editingProductId.value = null
}

const canSaveProduct = computed(() =>
  !!productForm.saleable_id &&
  productForm.ordered_amount !== '' &&
  productForm.units_per_pallet !== ''
)

async function saveProduct() {
  productSaving.value = true
  productError.value  = ''
  try {
    if (editingProductId.value) {
      const body = {
        pallet_type_id:   productForm.pallet_type_id,
        ordered_amount:   Number(productForm.ordered_amount),
        units_per_pallet: Number(productForm.units_per_pallet),
        is_external:      productForm.is_external,
      }
      const res = await api.patch<{ data: GoodsOutProduct }>(`/api/goods-out/${id}/products/${editingProductId.value}`, body)
      const idx = goodsOut.value!.products!.findIndex(p => p.id === editingProductId.value)
      if (idx !== -1) goodsOut.value!.products!.splice(idx, 1, res.data)
    } else {
      const body = {
        saleable_type:    productForm.saleable_type,
        saleable_id:      productForm.saleable_id,
        pallet_type_id:   productForm.pallet_type_id,
        ordered_amount:   Number(productForm.ordered_amount),
        units_per_pallet: Number(productForm.units_per_pallet),
        is_external:      productForm.is_external,
        sequence_number:  nextSequenceNumber(),
      }
      const res = await api.post<{ data: GoodsOutProduct }>(`/api/goods-out/${id}/products`, body)
      if (!goodsOut.value!.products) goodsOut.value!.products = []
      goodsOut.value!.products.push(res.data)
    }
    productFormOpen.value  = false
    editingProductId.value = null
  } catch (e: any) {
    productError.value = e.data?.message ?? 'Failed to save product.'
  } finally {
    productSaving.value = false
  }
}

const removingProductId = ref<number | null>(null)

async function removeProduct(productId: number) {
  removingProductId.value = productId
  try {
    await api.delete(`/api/goods-out/${id}/products/${productId}`)
    goodsOut.value!.products = goodsOut.value!.products!.filter(p => p.id !== productId)
  } catch {
    // silently ignore — list stays as-is
  } finally {
    removingProductId.value = null
  }
}

function productPallets(p: GoodsOutProduct): number {
  return p.units_per_pallet > 0 ? Math.ceil(p.ordered_amount / p.units_per_pallet) : 0
}

function getSaleableName(p: GoodsOutProduct): string {
  if (p.saleable_type === 'product') {
    const prod = products.value.find(x => x.id === p.saleable_id)
    return prod ? `${prod.product_number} — ${prod.name}` : '—'
  }
  const art = articles.value.find(x => x.id === p.saleable_id)
  return art ? `${art.article_number} — ${art.article_name?.name ?? '?'}` : '—'
}
</script>

<template>
  <div class="min-h-screen bg-slate-50">

    <!-- Header -->
    <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center gap-4">
      <NuxtLink to="/goods-out" class="text-slate-400 hover:text-slate-700 transition-colors">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
      </NuxtLink>
      <div class="flex items-center gap-3 flex-1">
        <h1 class="font-semibold text-slate-800">Goods Out #{{ goodsOut!.id }}</h1>
        <span
          v-if="goodsOut!.status"
          class="inline-block text-xs font-medium px-2 py-0.5 rounded-full"
          :class="statusStyles[goodsOut!.status.code] ?? 'bg-slate-100 text-slate-600'"
        >{{ goodsOut!.status.name }}</span>
      </div>
      <div class="flex items-center gap-2">
        <p v-if="advanceError" class="text-xs text-red-600">{{ advanceError }}</p>
        <button
          v-if="canAdvance"
          @click="advance"
          :disabled="advancing"
          class="flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors"
        >
          <svg v-if="advancing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
          </svg>
          {{ nextStatusLabel[goodsOut!.status!.code] }}
        </button>
        <button
          @click="confirmDelete = true"
          class="text-slate-400 hover:text-red-500 transition-colors p-2 rounded-lg hover:bg-red-50"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
          </svg>
        </button>
      </div>
    </header>

    <main class="max-w-5xl mx-auto p-8 space-y-6">

      <!-- Delete confirm -->
      <div v-if="confirmDelete" class="bg-red-50 border border-red-200 rounded-xl p-5 flex items-center justify-between">
        <p class="text-sm text-red-700">Delete this goods-out record? This cannot be undone.</p>
        <div class="flex gap-3">
          <button @click="confirmDelete = false" class="text-sm text-slate-600 hover:text-slate-800">Cancel</button>
          <button @click="deleteGoodsOut" :disabled="deleting" class="text-sm font-medium text-red-600 hover:text-red-800">Yes, delete</button>
        </div>
      </div>

      <!-- Details card -->
      <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-slate-100">
          <h2 class="text-sm font-semibold text-slate-700">Details</h2>
          <div class="flex items-center gap-3">
            <p v-if="saveError" class="text-xs text-red-600">{{ saveError }}</p>
            <button v-if="!editing" @click="startEdit" class="text-xs text-blue-600 hover:text-blue-800 font-medium">Edit</button>
            <template v-else>
              <button @click="cancelEdit" class="text-xs text-slate-500 hover:text-slate-700">Cancel</button>
              <button @click="saveEdit" :disabled="saving" class="text-xs font-medium text-blue-600 hover:text-blue-800 disabled:opacity-50">
                {{ saving ? 'Saving…' : 'Save' }}
              </button>
            </template>
          </div>
        </div>

        <div class="p-5 grid grid-cols-2 gap-x-8 gap-y-4 text-sm">

          <!-- Delivery address — read-only -->
          <div class="col-span-2">
            <div class="text-xs font-medium text-slate-500 mb-0.5">Delivery address</div>
            <div class="text-slate-900">
              {{ goodsOut!.customer_address?.name ?? '—' }}
              <span v-if="goodsOut!.customer_address?.city" class="text-slate-400 ml-1">
                — {{ goodsOut!.customer_address.street }}, {{ goodsOut!.customer_address.postal_code }} {{ goodsOut!.customer_address.city }}
              </span>
            </div>
          </div>

          <!-- Shipping address -->
          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Shipping address</div>
            <div v-if="!editing" class="text-slate-900">{{ goodsOut!.ht_sender_name?.name ?? '—' }}</div>
            <SearchableSelect v-else v-model="form.ht_sender_name_id" :options="htSenders" placeholder="Select…" :clearable="true" />
          </div>

          <!-- Forwarder -->
          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Forwarder</div>
            <div v-if="!editing" class="text-slate-900">{{ goodsOut!.forwarder?.name ?? '—' }}</div>
            <SearchableSelect v-else v-model="form.forwarder_id" :options="forwarders" placeholder="Select…" :clearable="true" />
          </div>

          <!-- Collection date -->
          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Collection date</div>
            <div v-if="!editing" class="text-slate-900">{{ goodsOut!.collection_at?.slice(0, 10) ?? '—' }}</div>
            <input v-else v-model="form.collection_at" type="date"
              class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
          </div>

          <!-- Delivery date -->
          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Delivery date</div>
            <div v-if="!editing" class="text-slate-900">{{ goodsOut!.delivery_at?.slice(0, 10) ?? '—' }}</div>
            <input v-else v-model="form.delivery_at" type="date"
              class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
          </div>

          <!-- Delivery slip -->
          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Delivery slip</div>
            <div v-if="!editing" class="text-slate-900">{{ goodsOut!.delivery_slip ?? '—' }}</div>
            <input v-else v-model="form.delivery_slip" type="text" placeholder="e.g. LS-20240512"
              class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
          </div>

          <!-- Customer order number -->
          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Customer order number</div>
            <div v-if="!editing" class="text-slate-900">{{ goodsOut!.customer_order_number ?? '—' }}</div>
            <input v-else v-model="form.customer_order_number" type="text" placeholder="e.g. ORD-1234"
              class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
          </div>

        </div>
      </div>

      <!-- Products card -->
      <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-slate-100">
          <h2 class="text-sm font-semibold text-slate-700">Products</h2>
          <button
            v-if="!productFormOpen"
            @click="openAddProduct"
            class="flex items-center gap-1 text-xs font-medium text-blue-600 hover:text-blue-800"
          >
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Add product
          </button>
        </div>

        <!-- Add / edit product form -->
        <div v-if="productFormOpen" class="p-5 border-b border-slate-100 space-y-3 bg-slate-50">

          <!-- Type toggle (add mode only) -->
          <div v-if="!editingProductId">
            <label class="block text-xs font-medium text-slate-600 mb-1">Type</label>
            <div class="flex rounded-lg border border-slate-300 overflow-hidden w-fit">
              <button
                type="button"
                @click="productForm.saleable_type = 'product'; productForm.saleable_id = null"
                class="px-4 py-1.5 text-xs font-medium transition-colors"
                :class="productForm.saleable_type === 'product' ? 'bg-blue-600 text-white' : 'bg-white text-slate-600 hover:bg-slate-50'"
              >Product</button>
              <button
                type="button"
                @click="productForm.saleable_type = 'article'; productForm.saleable_id = null"
                class="px-4 py-1.5 text-xs font-medium border-l border-slate-300 transition-colors"
                :class="productForm.saleable_type === 'article' ? 'bg-blue-600 text-white' : 'bg-white text-slate-600 hover:bg-slate-50'"
              >Article</button>
            </div>
          </div>
          <div v-else>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Type</div>
            <p class="text-sm font-medium text-slate-800 capitalize">{{ productForm.saleable_type }}</p>
          </div>

          <!-- Item select (add mode) / read-only name (edit mode) -->
          <div v-if="!editingProductId">
            <label class="block text-xs font-medium text-slate-600 mb-1">
              {{ productForm.saleable_type === 'product' ? 'Product' : 'Article' }}
            </label>
            <SearchableSelect
              v-model="productForm.saleable_id"
              :options="saleableOptions"
              :placeholder="`Select ${productForm.saleable_type}…`"
            />
          </div>
          <div v-else>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Item</div>
            <p class="text-sm font-medium text-slate-800">
              {{ saleableOptions.find(o => o.id === productForm.saleable_id)?.name ?? '—' }}
            </p>
          </div>

          <!-- Amounts + pallet type -->
          <div class="grid grid-cols-3 gap-3">
            <div>
              <label class="block text-xs text-slate-500 mb-1">Ordered amount</label>
              <input v-model="productForm.ordered_amount" type="number" min="0" step="0.001" placeholder="0"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
            </div>
            <div>
              <label class="block text-xs text-slate-500 mb-1">Units per pallet</label>
              <input v-model="productForm.units_per_pallet" type="number" min="0" step="1" placeholder="0"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
            </div>
            <div>
              <label class="block text-xs text-slate-500 mb-1">Pallet type <span class="text-slate-400">(optional)</span></label>
              <SearchableSelect
                v-model="productForm.pallet_type_id"
                :options="palletTypeOptions"
                placeholder="Select…"
                :clearable="true"
              />
            </div>
          </div>

          <!-- External warehouse -->
          <label class="flex items-center gap-2 cursor-pointer select-none">
            <input v-model="productForm.is_external" type="checkbox"
              class="w-4 h-4 rounded border-slate-300 text-blue-600" />
            <span class="text-xs font-medium text-slate-600">External warehouse</span>
          </label>

          <div class="flex items-center justify-between pt-1">
            <p v-if="productError" class="text-xs text-red-600">{{ productError }}</p>
            <div v-else />
            <div class="flex items-center gap-3">
              <button @click="cancelProductForm" class="text-xs text-slate-500 hover:text-slate-700">Cancel</button>
              <button
                @click="saveProduct"
                :disabled="productSaving || !canSaveProduct"
                class="flex items-center gap-1.5 text-xs font-medium bg-blue-600 text-white px-3 py-1.5 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
              >
                <svg v-if="productSaving" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
                </svg>
                {{ productSaving ? 'Saving…' : editingProductId ? 'Save changes' : 'Add product' }}
              </button>
            </div>
          </div>
        </div>

        <div v-if="!goodsOut!.products?.length" class="py-10 text-center text-sm text-slate-400">
          No products on this shipment.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-100 text-left">
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Seq</th>
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Type</th>
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Name</th>
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide text-right">Ordered</th>
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide text-right">Units/pallet</th>
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide text-right">Pallets</th>
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Pallet type</th>
                <th class="px-4 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">External</th>
                <th class="px-4 py-3"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="p in goodsOut!.products" :key="p.id">
                <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ p.sequence_number }}</td>
                <td class="px-4 py-3">
                  <span
                    class="inline-block text-xs font-medium px-2 py-0.5 rounded-full capitalize"
                    :class="p.saleable_type === 'product' ? 'bg-violet-100 text-violet-700' : 'bg-orange-100 text-orange-700'"
                  >{{ p.saleable_type }}</span>
                </td>
                <td class="px-4 py-3 font-medium text-slate-900">{{ getSaleableName(p) }}</td>
                <td class="px-4 py-3 text-slate-700 text-right">{{ p.ordered_amount }}</td>
                <td class="px-4 py-3 text-slate-500 text-right">{{ p.units_per_pallet }}</td>
                <td class="px-4 py-3 text-slate-700 font-medium text-right">{{ productPallets(p) }}</td>
                <td class="px-4 py-3 text-slate-500">{{ p.pallet_type?.name ?? '—' }}</td>
                <td class="px-4 py-3">
                  <span v-if="p.is_external" class="inline-block text-xs font-medium bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full">External</span>
                  <span v-else class="text-slate-300">—</span>
                </td>
                <td class="px-4 py-3">
                  <div class="flex items-center gap-2 justify-end">
                    <button @click="openEditProduct(p)" class="text-slate-300 hover:text-blue-500 transition-colors" title="Edit">
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                      </svg>
                    </button>
                    <button
                      @click="removeProduct(p.id)"
                      :disabled="removingProductId === p.id"
                      class="text-slate-300 hover:text-red-400 transition-colors disabled:opacity-50"
                      title="Remove"
                    >
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                      </svg>
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Activity log -->
      <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-100">
          <h2 class="text-sm font-semibold text-slate-700">Activity</h2>
        </div>
        <div v-if="!goodsOut!.logs?.length" class="py-10 text-center text-sm text-slate-400">
          No activity yet.
        </div>
        <ul v-else class="divide-y divide-slate-100">
          <li v-for="log in goodsOut!.logs" :key="log.id" class="px-5 py-3 flex items-start gap-3">
            <div class="w-1.5 h-1.5 rounded-full bg-slate-300 mt-1.5 shrink-0" />
            <div class="flex-1">
              <p class="text-sm text-slate-700">{{ log.description }}</p>
              <p class="text-xs text-slate-400 mt-0.5">{{ log.created_at }}</p>
            </div>
          </li>
        </ul>
      </div>

    </main>
  </div>
</template>
```

- [ ] **Step 2: Verify in browser**

Navigate to `/goods-out` — list table renders, "New goods out" button opens slide-over, create redirects to the detail page. On the detail page: details card shows, "Edit" toggles in-place inputs, advance button advances status, products form adds/edits/removes rows.

- [ ] **Step 3: Commit**

```bash
git add frontend/app/pages/goods-out/[id].vue
git commit -m "feat: goods-out detail page with products and activity log"
```
