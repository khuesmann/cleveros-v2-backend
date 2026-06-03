# Goods-Out Customers CRUD — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a two-page Customer CRUD (list + detail with addresses) accessible from the goods-out sidebar.

**Architecture:** Frontend-only. All API endpoints already exist under `/api/settings/customers` and `/api/settings/customer-addresses`. Two new Nuxt pages are created following existing goods-out page patterns. Navigation is wired into `GoodsOutSidebar.vue` and `AppTopNav.vue`.

**Tech Stack:** Nuxt 4, Vue 3 Composition API, Tailwind CSS, `useApi()` composable, `SearchableSelect` component.

---

## File Map

| Action | File |
|--------|------|
| Modify | `frontend/app/components/GoodsOutSidebar.vue` |
| Modify | `frontend/app/components/AppTopNav.vue` |
| Create | `frontend/app/pages/goods-out/customers/index.vue` |
| Create | `frontend/app/pages/goods-out/customers/[id].vue` |

---

## Task 1: Wire navigation

**Files:**
- Modify: `frontend/app/components/GoodsOutSidebar.vue`
- Modify: `frontend/app/components/AppTopNav.vue`

- [ ] **Step 1: Add Customers to GoodsOutSidebar**

In `frontend/app/components/GoodsOutSidebar.vue`, add the entry to the `sections` array under `Master Data`:

```js
const sections = [
  {
    label: 'Goods Out',
    items: [
      { label: 'All Records', to: '/goods-out' },
    ],
  },
  {
    label: 'Master Data',
    items: [
      { label: 'Forwarders', to: '/goods-out/forwarders' },
      { label: 'Customers',  to: '/goods-out/customers' },
    ],
  },
]
```

- [ ] **Step 2: Add Customers to AppTopNav**

In `frontend/app/components/AppTopNav.vue`, find the `sidebarNav` record's `'/goods-out'` key and add the entry under `Master Data`:

```js
'/goods-out': [
  { label: 'Goods Out', items: [
    { label: 'All Records',        to: '/goods-out' },
    { label: 'Collective Pickups', to: '/goods-out/collective-pickups' },
  ]},
  { label: 'Master Data', items: [
    { label: 'Forwarders', to: '/goods-out/forwarders' },
    { label: 'Customers',  to: '/goods-out/customers' },
  ]},
],
```

- [ ] **Step 3: Commit**

```bash
git add frontend/app/components/GoodsOutSidebar.vue frontend/app/components/AppTopNav.vue
git commit -m "feat: add Customers link to goods-out navigation"
```

---

## Task 2: Customer list page

**Files:**
- Create: `frontend/app/pages/goods-out/customers/index.vue`

- [ ] **Step 1: Create the file**

Create `frontend/app/pages/goods-out/customers/index.vue` with the full content below:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Customers' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface LegalForm { id: number; name: string }
interface Customer  {
  id: number
  name: string
  contact_name: string | null
  legal_form_id: number | null
  legal_form?: LegalForm | null
}

// ─── Data ─────────────────────────────────────────────────────────────────────

const api        = useApi()
const customers  = ref<Customer[]>([])
const legalForms = ref<LegalForm[]>([])

await useAsyncData('goods-out-customers', async () => {
  const [c, lf] = await Promise.all([
    api.get<{ data: Customer[] }>('/api/settings/customers?per_page=500'),
    api.get<{ data: LegalForm[] }>('/api/settings/legal-forms?per_page=500'),
  ])
  customers.value  = c.data  ?? []
  legalForms.value = lf.data ?? []
})

// ─── Search ───────────────────────────────────────────────────────────────────

const search   = ref('')
const filtered = computed(() => {
  const q = search.value.toLowerCase()
  if (!q) return customers.value
  return customers.value.filter(c =>
    c.name.toLowerCase().includes(q) ||
    c.contact_name?.toLowerCase().includes(q) ||
    c.legal_form?.name.toLowerCase().includes(q)
  )
})

// ─── Add panel ────────────────────────────────────────────────────────────────

const panelOpen = ref(false)
const saving    = ref(false)
const saveError = ref('')

const form = reactive({
  name:          '',
  contact_name:  '',
  legal_form_id: null as number | null,
})

const legalFormOptions = computed(() =>
  legalForms.value.map(lf => ({ id: lf.id, name: lf.name }))
)

function openAdd() {
  Object.assign(form, { name: '', contact_name: '', legal_form_id: null })
  saveError.value = ''
  panelOpen.value = true
}

function closePanel() { panelOpen.value = false }

async function save() {
  saving.value    = true
  saveError.value = ''
  try {
    const body = {
      name:          form.name.trim(),
      contact_name:  form.contact_name.trim() || null,
      legal_form_id: form.legal_form_id,
    }
    const res = await api.post<{ data: Customer }>('/api/settings/customers', body)
    const customer = res.data
    // attach legal_form for display
    customer.legal_form = legalForms.value.find(lf => lf.id === customer.legal_form_id) ?? null
    customers.value.push(customer)
    closePanel()
  } catch (e: any) {
    saveError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    saving.value = false
  }
}

// ─── Delete ───────────────────────────────────────────────────────────────────

const confirmDeleteId = ref<number | null>(null)
const deleting        = ref(false)

async function deleteCustomer(id: number) {
  deleting.value = true
  try {
    await api.delete(`/api/settings/customers/${id}`)
    customers.value   = customers.value.filter(c => c.id !== id)
    confirmDeleteId.value = null
  } catch (e: any) {
    saveError.value = e.data?.message ?? 'Failed to delete.'
  } finally {
    deleting.value = false
  }
}
</script>

<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">

    <main class="flex-1 overflow-auto p-8">
      <div class="max-w-3xl mx-auto">

        <!-- Toolbar -->
        <div class="flex items-center gap-3 mb-6">
          <div class="relative flex-1 max-w-sm">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              v-model="search"
              type="text"
              placeholder="Search customers…"
              class="w-full pl-9 pr-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
            />
          </div>
          <button
            @click="openAdd"
            class="ml-auto flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Add customer
          </button>
        </div>

        <!-- Table -->
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div v-if="filtered.length === 0" class="py-16 text-center text-sm text-slate-400">
            {{ customers.length === 0 ? 'No customers yet. Click "Add customer" to get started.' : 'No results match your search.' }}
          </div>

          <table v-else class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-100 text-left">
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Name</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Legal form</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Contact</th>
                <th class="px-5 py-3" />
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="c in filtered" :key="c.id"
                class="hover:bg-slate-50 transition-colors cursor-pointer"
                @click="navigateTo(`/goods-out/customers/${c.id}`)"
              >
                <td class="px-5 py-3 font-medium text-slate-900">{{ c.name }}</td>
                <td class="px-5 py-3 text-slate-500">{{ c.legal_form?.name ?? '—' }}</td>
                <td class="px-5 py-3 text-slate-500">{{ c.contact_name ?? '—' }}</td>
                <td class="px-5 py-3">
                  <div class="flex items-center gap-2 justify-end">
                    <button
                      @click.stop="confirmDeleteId = c.id"
                      class="text-slate-300 hover:text-red-400 transition-colors"
                      title="Delete"
                    >
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                      </svg>
                    </button>
                    <svg class="w-4 h-4 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                    </svg>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Delete confirm -->
        <div v-if="confirmDeleteId" class="mt-4 bg-red-50 border border-red-200 rounded-xl p-5 flex items-center justify-between">
          <p class="text-sm text-red-700">Delete this customer? This cannot be undone.</p>
          <div class="flex gap-3">
            <button @click="confirmDeleteId = null" class="text-sm text-slate-600 hover:text-slate-800">Cancel</button>
            <button @click="deleteCustomer(confirmDeleteId!)" :disabled="deleting" class="text-sm font-medium text-red-600 hover:text-red-800 disabled:opacity-50">
              Yes, delete
            </button>
          </div>
        </div>

      </div>
    </main>

    <!-- Backdrop -->
    <div v-if="panelOpen" class="fixed inset-0 bg-black/20 z-40" @click="closePanel" />

    <!-- Add panel -->
    <aside
      v-if="panelOpen"
      class="fixed inset-y-0 right-0 w-full max-w-96 bg-white border-l border-slate-200 flex flex-col z-50 shadow-xl"
    >
      <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
        <h2 class="font-semibold text-slate-800 text-sm">New customer</h2>
        <button @click="closePanel" class="text-slate-400 hover:text-slate-700">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      <div class="flex-1 p-6 space-y-4 overflow-y-auto">
        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Name <span class="text-red-500">*</span></label>
          <input
            v-model="form.name"
            type="text"
            placeholder="e.g. REWE Berlin"
            maxlength="255"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
          />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Contact name</label>
          <input
            v-model="form.contact_name"
            type="text"
            placeholder="e.g. Max Mustermann"
            maxlength="255"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
          />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Legal form</label>
          <SearchableSelect
            v-model="form.legal_form_id"
            :options="legalFormOptions"
            placeholder="Select…"
            :clearable="true"
          />
        </div>
      </div>

      <div class="border-t border-slate-200 px-6 py-4 flex items-center justify-between">
        <p v-if="saveError" class="text-xs text-red-600">{{ saveError }}</p>
        <div v-else />
        <button
          @click="save"
          :disabled="saving || !form.name.trim()"
          class="flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
        >
          <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
          </svg>
          {{ saving ? 'Saving…' : 'Save' }}
        </button>
      </div>
    </aside>

  </div>
</template>
```

- [ ] **Step 2: Verify the page loads**

Navigate to `http://ht.test/goods-out/customers`. Confirm:
- Customer list renders with Name, Legal form, Contact columns
- Search filters by name/contact/legal form
- "Add customer" opens side panel with name, contact, legal form fields
- Save creates the customer and it appears in the list
- Delete icon shows confirm prompt; confirming removes the row
- Clicking a row navigates to `/goods-out/customers/{id}`

- [ ] **Step 3: Commit**

```bash
git add frontend/app/pages/goods-out/customers/index.vue
git commit -m "feat: goods-out customers list page"
```

---

## Task 3: Customer detail page

**Files:**
- Create: `frontend/app/pages/goods-out/customers/[id].vue`

- [ ] **Step 1: Create the file**

Create `frontend/app/pages/goods-out/customers/[id].vue` with the full content below:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface LegalForm { id: number; name: string }

interface CustomerAddress {
  id: number
  customer_id: number
  name: string | null
  street: string | null
  city: string | null
  postal_code: string | null
  country: string | null
}

interface Customer {
  id: number
  name: string
  contact_name: string | null
  legal_form_id: number | null
  legal_form?: LegalForm | null
  addresses?: CustomerAddress[]
}

// ─── Load ─────────────────────────────────────────────────────────────────────

const route = useRoute()
const api   = useApi()
const id    = route.params.id as string

const customer   = ref<Customer | null>(null)
const legalForms = ref<LegalForm[]>([])

const { error } = await useAsyncData(`customer-${id}`, async () => {
  const [c, lf] = await Promise.all([
    api.get<{ data: Customer }>(`/api/settings/customers/${id}`),
    api.get<{ data: LegalForm[] }>('/api/settings/legal-forms?per_page=500'),
  ])
  customer.value   = c.data
  legalForms.value = lf.data ?? []
})

if (error.value || !customer.value) {
  throw createError({ statusCode: 404, message: 'Customer not found' })
}

useSeoMeta({ title: computed(() => customer.value?.name ?? 'Customer') })

const legalFormOptions = computed(() =>
  legalForms.value.map(lf => ({ id: lf.id, name: lf.name }))
)

// ─── Edit details ─────────────────────────────────────────────────────────────

const editing   = ref(false)
const saving    = ref(false)
const saveError = ref('')

const form = reactive({
  name:          '',
  contact_name:  '',
  legal_form_id: null as number | null,
})

function startEdit() {
  Object.assign(form, {
    name:          customer.value!.name,
    contact_name:  customer.value!.contact_name ?? '',
    legal_form_id: customer.value!.legal_form_id,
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
      name:          form.name.trim(),
      contact_name:  form.contact_name.trim() || null,
      legal_form_id: form.legal_form_id,
    }
    const res = await api.patch<{ data: Customer }>(`/api/settings/customers/${id}`, body)
    Object.assign(customer.value!, res.data)
    editing.value = false
  } catch (e: any) {
    saveError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    saving.value = false
  }
}

// ─── Delete customer ──────────────────────────────────────────────────────────

const confirmDelete = ref(false)
const deleting      = ref(false)

async function deleteCustomer() {
  deleting.value = true
  try {
    await api.delete(`/api/settings/customers/${id}`)
    navigateTo('/goods-out/customers')
  } finally {
    deleting.value = false
  }
}

// ─── Addresses ────────────────────────────────────────────────────────────────

const addressFormOpen   = ref(false)
const editingAddressId  = ref<number | null>(null)
const addressSaving     = ref(false)
const addressError      = ref('')

const addressForm = reactive({
  name:        '',
  street:      '',
  city:        '',
  postal_code: '',
  country:     '',
})

function openAddAddress() {
  editingAddressId.value = null
  Object.assign(addressForm, { name: '', street: '', city: '', postal_code: '', country: '' })
  addressError.value  = ''
  addressFormOpen.value = true
}

function openEditAddress(a: CustomerAddress) {
  editingAddressId.value = a.id
  Object.assign(addressForm, {
    name:        a.name        ?? '',
    street:      a.street      ?? '',
    city:        a.city        ?? '',
    postal_code: a.postal_code ?? '',
    country:     a.country     ?? '',
  })
  addressError.value    = ''
  addressFormOpen.value = true
}

function cancelAddressForm() {
  addressFormOpen.value  = false
  editingAddressId.value = null
}

async function saveAddress() {
  addressSaving.value = true
  addressError.value  = ''
  try {
    const body = {
      name:        addressForm.name.trim()        || null,
      street:      addressForm.street.trim()      || null,
      city:        addressForm.city.trim()        || null,
      postal_code: addressForm.postal_code.trim() || null,
      country:     addressForm.country.trim()     || null,
    }
    if (editingAddressId.value) {
      const res = await api.patch<{ data: CustomerAddress }>(
        `/api/settings/customer-addresses/${editingAddressId.value}`, body
      )
      const idx = customer.value!.addresses!.findIndex(a => a.id === editingAddressId.value)
      if (idx !== -1) customer.value!.addresses!.splice(idx, 1, res.data)
    } else {
      const res = await api.post<{ data: CustomerAddress }>(
        '/api/settings/customer-addresses', { ...body, customer_id: customer.value!.id }
      )
      if (!customer.value!.addresses) customer.value!.addresses = []
      customer.value!.addresses.push(res.data)
    }
    cancelAddressForm()
  } catch (e: any) {
    addressError.value = e.data?.message ?? 'Failed to save address.'
  } finally {
    addressSaving.value = false
  }
}

const removingAddressId = ref<number | null>(null)

async function removeAddress(addressId: number) {
  removingAddressId.value = addressId
  try {
    await api.delete(`/api/settings/customer-addresses/${addressId}`)
    customer.value!.addresses = customer.value!.addresses!.filter(a => a.id !== addressId)
  } catch {
    // silently ignore — list stays as-is
  } finally {
    removingAddressId.value = null
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-50">

    <!-- Header -->
    <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center gap-4">
      <NuxtLink to="/goods-out/customers" class="text-slate-400 hover:text-slate-700 transition-colors">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
      </NuxtLink>
      <h1 class="font-semibold text-slate-800 flex-1">{{ customer!.name }}</h1>
      <button
        @click="confirmDelete = true"
        class="text-slate-400 hover:text-red-500 transition-colors p-2 rounded-lg hover:bg-red-50"
      >
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
        </svg>
      </button>
    </header>

    <main class="max-w-3xl mx-auto p-8 space-y-6">

      <!-- Delete confirm -->
      <div v-if="confirmDelete" class="bg-red-50 border border-red-200 rounded-xl p-5 flex items-center justify-between">
        <p class="text-sm text-red-700">Delete this customer and all their addresses? This cannot be undone.</p>
        <div class="flex gap-3">
          <button @click="confirmDelete = false" class="text-sm text-slate-600 hover:text-slate-800">Cancel</button>
          <button @click="deleteCustomer" :disabled="deleting" class="text-sm font-medium text-red-600 hover:text-red-800 disabled:opacity-50">
            Yes, delete
          </button>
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
              <button
                @click="saveEdit"
                :disabled="saving || !form.name.trim()"
                class="text-xs font-medium text-blue-600 hover:text-blue-800 disabled:opacity-50"
              >
                {{ saving ? 'Saving…' : 'Save' }}
              </button>
            </template>
          </div>
        </div>

        <div class="p-5 grid grid-cols-2 gap-x-8 gap-y-4 text-sm">
          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Name</div>
            <div v-if="!editing" class="text-slate-900">{{ customer!.name }}</div>
            <input
              v-else
              v-model="form.name"
              type="text"
              maxlength="255"
              class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500"
            />
          </div>

          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Contact name</div>
            <div v-if="!editing" class="text-slate-900">{{ customer!.contact_name ?? '—' }}</div>
            <input
              v-else
              v-model="form.contact_name"
              type="text"
              maxlength="255"
              placeholder="—"
              class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500"
            />
          </div>

          <div>
            <div class="text-xs font-medium text-slate-500 mb-0.5">Legal form</div>
            <div v-if="!editing" class="text-slate-900">{{ customer!.legal_form?.name ?? '—' }}</div>
            <SearchableSelect
              v-else
              v-model="form.legal_form_id"
              :options="legalFormOptions"
              placeholder="Select…"
              :clearable="true"
            />
          </div>
        </div>
      </div>

      <!-- Addresses card -->
      <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="flex items-center justify-between px-5 py-3 border-b border-slate-100">
          <h2 class="text-sm font-semibold text-slate-700">Addresses</h2>
          <button
            v-if="!addressFormOpen"
            @click="openAddAddress"
            class="flex items-center gap-1 text-xs font-medium text-blue-600 hover:text-blue-800"
          >
            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Add address
          </button>
        </div>

        <!-- Add / edit address form -->
        <div v-if="addressFormOpen" class="p-5 border-b border-slate-100 space-y-3 bg-slate-50">
          <div class="grid grid-cols-2 gap-3">
            <div class="col-span-2">
              <label class="block text-xs text-slate-500 mb-1">Name <span class="text-slate-400">(optional)</span></label>
              <input
                v-model="addressForm.name"
                type="text"
                placeholder="e.g. Main warehouse"
                maxlength="255"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500"
              />
            </div>
            <div class="col-span-2">
              <label class="block text-xs text-slate-500 mb-1">Street</label>
              <input
                v-model="addressForm.street"
                type="text"
                placeholder="e.g. Musterstraße 1"
                maxlength="255"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500"
              />
            </div>
            <div>
              <label class="block text-xs text-slate-500 mb-1">Postal code</label>
              <input
                v-model="addressForm.postal_code"
                type="text"
                placeholder="12345"
                maxlength="20"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500"
              />
            </div>
            <div>
              <label class="block text-xs text-slate-500 mb-1">City</label>
              <input
                v-model="addressForm.city"
                type="text"
                placeholder="Berlin"
                maxlength="255"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500"
              />
            </div>
            <div>
              <label class="block text-xs text-slate-500 mb-1">Country</label>
              <input
                v-model="addressForm.country"
                type="text"
                placeholder="Germany"
                maxlength="100"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500"
              />
            </div>
          </div>

          <div class="flex items-center justify-between pt-1">
            <p v-if="addressError" class="text-xs text-red-600">{{ addressError }}</p>
            <div v-else />
            <div class="flex items-center gap-3">
              <button @click="cancelAddressForm" class="text-xs text-slate-500 hover:text-slate-700">Cancel</button>
              <button
                @click="saveAddress"
                :disabled="addressSaving"
                class="flex items-center gap-1.5 text-xs font-medium bg-blue-600 text-white px-3 py-1.5 rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors"
              >
                <svg v-if="addressSaving" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
                </svg>
                {{ addressSaving ? 'Saving…' : editingAddressId ? 'Save changes' : 'Add address' }}
              </button>
            </div>
          </div>
        </div>

        <div v-if="!customer!.addresses?.length" class="py-10 text-center text-sm text-slate-400">
          No addresses yet.
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-100 text-left">
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Name</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Street</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Postal code</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">City</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Country</th>
                <th class="px-5 py-3" />
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="a in customer!.addresses" :key="a.id">
                <td class="px-5 py-3 text-slate-700">{{ a.name ?? '—' }}</td>
                <td class="px-5 py-3 text-slate-500">{{ a.street ?? '—' }}</td>
                <td class="px-5 py-3 text-slate-500">{{ a.postal_code ?? '—' }}</td>
                <td class="px-5 py-3 text-slate-500">{{ a.city ?? '—' }}</td>
                <td class="px-5 py-3 text-slate-500">{{ a.country ?? '—' }}</td>
                <td class="px-5 py-3">
                  <div class="flex items-center gap-2 justify-end">
                    <button
                      @click="openEditAddress(a)"
                      class="text-slate-300 hover:text-blue-500 transition-colors"
                      title="Edit"
                    >
                      <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                      </svg>
                    </button>
                    <button
                      @click="removeAddress(a.id)"
                      :disabled="removingAddressId === a.id"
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

    </main>
  </div>
</template>
```

- [ ] **Step 2: Verify the page**

Navigate to `http://ht.test/goods-out/customers` and click a customer row. Confirm:
- Back arrow returns to the list
- Customer name appears in the header
- Details card shows name, contact, legal form in read mode
- "Edit" toggles inline edit form; Save updates the header name; Cancel reverts
- Delete button shows confirm prompt; confirming redirects to list
- Addresses table shows all addresses
- "Add address" opens the inline form; Save appends the row
- Edit pencil on an address populates the form; Save updates the row in-place
- Delete icon on an address removes the row

- [ ] **Step 3: Commit**

```bash
git add frontend/app/pages/goods-out/customers/[id].vue
git commit -m "feat: goods-out customer detail page with address management"
```
