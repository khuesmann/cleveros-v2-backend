# Shift Item Creation Modal Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a "+ Add Shift" button to the Shifts card on the order detail page that opens a modal for creating a new shift item with auto-calculated charge number, MHD, and planned kg.

**Architecture:** Two backend changes (expose shift types via GET endpoint; accept `amount`/`mhd` in ShiftItemController::store), then a single frontend change to `orders/[id].vue` that adds the modal, fetches shift types on load, computes derived fields reactively, and appends the created shift to the existing list.

**Tech Stack:** Laravel 12 (PHP), Nuxt 4 (Vue 3 Composition API), Tailwind CSS, no additional libraries.

---

## File Map

| Action | File | Purpose |
|--------|------|---------|
| Create | `app/Http/Controllers/Shifts/ShiftTypeController.php` | Index endpoint returning all shift types |
| Modify | `routes/shifts.php` | Add `GET /api/shifts/types` route |
| Modify | `app/Http/Controllers/Shifts/ShiftItemController.php:37-44` | Add `amount` and `mhd` to store() validation |
| Modify | `tests/Feature/Shifts/ShiftItemTest.php` | Tests for store with amount/mhd; shift types index |
| Modify | `frontend/app/pages/orders/[id].vue` | Types, modal state, charge/MHD/kg compute, button, modal template |

---

### Task 1: Backend — expose shift types endpoint

**Files:**
- Create: `app/Http/Controllers/Shifts/ShiftTypeController.php`
- Modify: `routes/shifts.php`

- [ ] **Step 1: Write the failing test**

Add to `tests/Feature/Shifts/ShiftItemTest.php` inside the class (before the last `}`):

```php
public function test_can_list_shift_types(): void
{
    $this->asManager()->getJson('/api/shifts/types')
        ->assertStatus(200)
        ->assertJsonStructure(['data' => [['id', 'code', 'name', 'start_time', 'end_time', 'break_minutes']]]);
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftItemTest.php::test_can_list_shift_types
```

Expected: FAIL with 404 (route not found).

- [ ] **Step 3: Create ShiftTypeController**

Create `app/Http/Controllers/Shifts/ShiftTypeController.php`:

```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftTypeResource;
use App\Models\ShiftType;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShiftTypeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ShiftTypeResource::collection(ShiftType::orderBy('id')->get());
    }
}
```

- [ ] **Step 4: Register the route**

In `routes/shifts.php`, add before the existing shift item routes (inside the middleware group, at the top):

```php
use App\Http\Controllers\Shifts\ShiftTypeController;
```

And as the first route inside the `Route::middleware(...)` closure:

```php
Route::get('/types', [ShiftTypeController::class, 'index']);
```

So the top of the closure becomes:

```php
Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('shifts')->group(function () {
    Route::get('/types',                 [ShiftTypeController::class, 'index']);
    Route::get('/',                     [ShiftItemController::class, 'index']);
    // ... rest unchanged
```

- [ ] **Step 5: Run test to verify it passes**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftItemTest.php::test_can_list_shift_types
```

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftTypeController.php routes/shifts.php tests/Feature/Shifts/ShiftItemTest.php
git commit -m "feat: add GET /api/shifts/types endpoint"
```

---

### Task 2: Backend — accept amount and mhd in ShiftItemController::store()

**Files:**
- Modify: `app/Http/Controllers/Shifts/ShiftItemController.php:37-44`
- Modify: `tests/Feature/Shifts/ShiftItemTest.php`

- [ ] **Step 1: Write the failing test**

Add to `tests/Feature/Shifts/ShiftItemTest.php`:

```php
public function test_store_accepts_amount_and_mhd(): void
{
    $this->asManager()->postJson('/api/shifts', [
        'order_id'     => $this->orderId,
        'shift_type_id'=> $this->shiftTypeId,
        'shift_date'   => '2026-05-05',
        'amount'       => 75.0,
        'mhd'          => '2026-05-20',
        'charge'       => '19/1-1/2026',
        'planned_quantity_kg' => 450.0,
    ])->assertStatus(201)
      ->assertJsonPath('data.amount', 75.0)
      ->assertJsonPath('data.mhd', '2026-05-20');
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftItemTest.php::test_store_accepts_amount_and_mhd
```

Expected: FAIL — `amount` and `mhd` are not saved (they're missing from store validation so they get silently dropped).

- [ ] **Step 3: Add amount and mhd to store() validation**

In `app/Http/Controllers/Shifts/ShiftItemController.php`, replace the `store()` validation block:

```php
$validated = $request->validate([
    'order_id'              => 'required|integer|exists:orders,id',
    'shift_type_id'         => 'required|integer|exists:shift_types,id',
    'shift_date'            => 'required|date',
    'charge'                => 'nullable|string|max:100',
    'amount'                => 'nullable|numeric|min:0',
    'mhd'                   => 'nullable|date',
    'planned_quantity_units'=> 'nullable|integer|min:0',
    'planned_quantity_kg'   => 'nullable|numeric|min:0',
]);
```

- [ ] **Step 4: Run test to verify it passes**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftItemTest.php::test_store_accepts_amount_and_mhd
```

Expected: PASS.

- [ ] **Step 5: Run the full shift item test suite**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftItemTest.php
```

Expected: All tests PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftItemController.php tests/Feature/Shifts/ShiftItemTest.php
git commit -m "feat: accept amount and mhd in ShiftItemController::store"
```

---

### Task 3: Frontend — extend types and load shift types

**Files:**
- Modify: `frontend/app/pages/orders/[id].vue:1-52`

- [ ] **Step 1: Extend the Product interface and add ShiftType interface**

In `frontend/app/pages/orders/[id].vue`, replace the existing `Product` interface:

```typescript
interface Product {
  id: number
  name: string
  product_number: string
  work_shift_capacity: number
  mhd_days: number
}

interface ShiftType {
  id: number
  code: string
  name: string
}
```

- [ ] **Step 2: Add shiftTypes ref and load them in useAsyncData**

After `const palletTypes = ref<PalletType[]>([])`, add:

```typescript
const shiftTypes = ref<ShiftType[]>([])
```

Inside the `useAsyncData` callback, extend the `Promise.all` to also fetch shift types:

```typescript
await useAsyncData(`order-${id}`, async () => {
  const [ord, lines, pallets, types] = await Promise.all([
    api.get<{ data: Order }>(`/api/orders/${id}`),
    api.get<{ data: ProductionLine[] }>('/api/settings/production-lines?per_page=500'),
    api.get<{ data: PalletType[] }>('/api/settings/pallet-types?per_page=500'),
    api.get<{ data: ShiftType[] }>('/api/shifts/types'),
  ])
  order.value           = ord.data
  productionLines.value = lines.data ?? []
  palletTypes.value     = pallets.data ?? []
  shiftTypes.value      = types.data ?? []
})
```

- [ ] **Step 3: Verify the page still loads**

Start the dev server (`cd /projects/clever-os-v2/frontend && npm run dev`), navigate to an order detail page, and confirm no console errors and the page renders. Then stop the server.

- [ ] **Step 4: Commit**

```bash
cd /projects/clever-os-v2 && git add frontend/app/pages/orders/[id].vue
git commit -m "feat: load shift types on order detail page"
```

---

### Task 4: Frontend — modal state and computed charge/MHD/kg

**Files:**
- Modify: `frontend/app/pages/orders/[id].vue` (script section, after the `saveEdit` function)

- [ ] **Step 1: Add the ISO week helper and modal state**

After the closing brace of `saveEdit()` (around line 161), before `</script>`, add:

```typescript
// ─── New Shift Modal ──────────────────────────────────────────────────────────

function isoWeekNumber(date: Date): number {
  const d = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()))
  const dow = d.getUTCDay() || 7
  d.setUTCDate(d.getUTCDate() + 4 - dow)
  const jan1 = new Date(Date.UTC(d.getUTCFullYear(), 0, 1))
  return Math.ceil((((d.getTime() - jan1.getTime()) / 86400000) + 1) / 7)
}

const showNewShiftModal = ref(false)
const newShiftSaving    = ref(false)
const newShiftError     = ref('')

const newShiftForm = reactive({
  shift_date:    '',
  shift_type_id: null as number | null,
  amount:        null as number | null,
  mhd:           '',
})

const computedCharge = computed<string>(() => {
  if (!newShiftForm.shift_date || !newShiftForm.shift_type_id) return ''
  const d    = new Date(newShiftForm.shift_date)
  const week = isoWeekNumber(d)
  const dow  = d.getDay()
  const year = d.getFullYear()
  return `${week}/${dow}-${newShiftForm.shift_type_id}/${year}`
})

const computedPlannedKg = computed<number | null>(() => {
  const cap = order.value?.product?.work_shift_capacity
  if (!cap || newShiftForm.amount === null) return null
  return Math.round((newShiftForm.amount / 100) * cap * 1000) / 1000
})

watch(
  () => [newShiftForm.shift_date, order.value?.product?.mhd_days] as const,
  ([date, mhdDays]) => {
    if (!date || mhdDays === undefined) return
    const d = new Date(date)
    d.setDate(d.getDate() + (mhdDays ?? 0))
    newShiftForm.mhd = d.toISOString().slice(0, 10)
  },
)

function openNewShiftModal() {
  newShiftForm.shift_date    = ''
  newShiftForm.shift_type_id = null
  newShiftForm.amount        = null
  newShiftForm.mhd           = ''
  newShiftError.value        = ''
  showNewShiftModal.value    = true
}

async function saveNewShift() {
  if (!newShiftForm.shift_date || !newShiftForm.shift_type_id) return
  newShiftSaving.value = true
  newShiftError.value  = ''
  try {
    const body = {
      order_id:            Number(id),
      shift_type_id:       newShiftForm.shift_type_id,
      shift_date:          newShiftForm.shift_date,
      charge:              computedCharge.value || null,
      amount:              newShiftForm.amount ?? null,
      mhd:                 newShiftForm.mhd || null,
      planned_quantity_kg: computedPlannedKg.value ?? null,
    }
    const res = await api.post<{ data: {
      id: number
      charge: string | null
      shift_date: string | null
      shift_state: { name: string; code: string } | null
    } }>('/api/shifts', body)
    const s = res.data
    order.value!.shift_items = [
      ...(order.value!.shift_items ?? []),
      {
        id:         s.id,
        charge:     s.charge,
        shift_date: s.shift_date,
        state_name: s.shift_state?.name ?? null,
        state_code: s.shift_state?.code ?? null,
      },
    ]
    showNewShiftModal.value = false
  } catch (e: any) {
    newShiftError.value = e.data?.message ?? 'Failed to create shift.'
  } finally {
    newShiftSaving.value = false
  }
}
```

- [ ] **Step 2: Verify TypeScript compiles**

```bash
cd /projects/clever-os-v2/frontend && npx nuxi typecheck 2>&1 | tail -20
```

Expected: No errors related to `orders/[id].vue`. (Other pre-existing errors are acceptable.)

- [ ] **Step 3: Commit**

```bash
cd /projects/clever-os-v2 && git add frontend/app/pages/orders/[id].vue
git commit -m "feat: add new shift modal state with auto-computed charge/MHD/kg"
```

---

### Task 5: Frontend — "+ Add Shift" button and modal template

**Files:**
- Modify: `frontend/app/pages/orders/[id].vue` (template section)

- [ ] **Step 1: Add "+ Add Shift" button to the Shifts card header**

In `frontend/app/pages/orders/[id].vue`, find the Shifts card header (around line 354):

```html
          <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-sm font-semibold text-slate-700">Shifts</h2>
          </div>
```

Replace with:

```html
          <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <h2 class="text-sm font-semibold text-slate-700">Shifts</h2>
            <button
              @click="openNewShiftModal"
              class="text-xs font-medium px-3 py-1.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors"
            >+ Add Shift</button>
          </div>
```

- [ ] **Step 2: Update the empty-state text**

Find:

```html
          <div v-if="!order.shift_items || order.shift_items.length === 0" class="py-12 text-center text-sm text-slate-400">
            No shifts yet — shifts can be added from the production module.
          </div>
```

Replace with:

```html
          <div v-if="!order.shift_items || order.shift_items.length === 0" class="py-12 text-center text-sm text-slate-400">
            No shifts yet.
          </div>
```

- [ ] **Step 3: Add the modal template**

At the very end of the `<template>` block, just before `</template>` (after the closing `</div>` of the main content), add:

```html
  <!-- New Shift Modal -->
  <Teleport to="body">
    <div v-if="showNewShiftModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-md">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
          <h2 class="text-sm font-semibold text-slate-700">New Shift</h2>
          <button @click="showNewShiftModal = false" class="text-slate-400 hover:text-slate-600">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
          </button>
        </div>

        <div class="px-6 py-5 space-y-4">

          <!-- Shift Date -->
          <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Shift Date</label>
            <input
              v-model="newShiftForm.shift_date"
              type="date"
              class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>

          <!-- Shift Type -->
          <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Shift Type</label>
            <select
              v-model="newShiftForm.shift_type_id"
              class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            >
              <option :value="null" disabled>Select shift type</option>
              <option v-for="t in shiftTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
          </div>

          <!-- Proportion -->
          <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Proportion (%)</label>
            <input
              v-model.number="newShiftForm.amount"
              type="number"
              min="0"
              max="100"
              step="0.1"
              placeholder="e.g. 50"
              class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>

          <!-- Planned kg (auto) -->
          <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Planned kg (auto)</label>
            <input
              :value="computedPlannedKg ?? ''"
              type="text"
              readonly
              class="w-full border border-slate-100 rounded-lg px-3 py-2 text-sm bg-slate-50 text-slate-600"
            />
          </div>

          <!-- MHD -->
          <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">MHD</label>
            <input
              v-model="newShiftForm.mhd"
              type="date"
              class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500"
            />
          </div>

          <!-- Charge (auto) -->
          <div>
            <label class="block text-xs font-medium text-slate-500 mb-1">Charge (auto)</label>
            <input
              :value="computedCharge || '—'"
              type="text"
              readonly
              class="w-full border border-slate-100 rounded-lg px-3 py-2 text-sm bg-slate-50 text-slate-600 font-mono"
            />
          </div>

          <p v-if="newShiftError" class="text-xs text-red-600">{{ newShiftError }}</p>
        </div>

        <div class="px-6 py-4 border-t border-slate-100 flex justify-end gap-2">
          <button
            @click="showNewShiftModal = false"
            class="text-sm px-4 py-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-50"
          >Cancel</button>
          <button
            @click="saveNewShift"
            :disabled="newShiftSaving || !newShiftForm.shift_date || !newShiftForm.shift_type_id"
            class="text-sm px-4 py-2 rounded-lg bg-blue-600 text-white hover:bg-blue-700 disabled:opacity-50 transition-colors"
          >{{ newShiftSaving ? 'Saving…' : 'Create Shift' }}</button>
        </div>
      </div>
    </div>
  </Teleport>
```

- [ ] **Step 4: Test the modal in the browser**

Start the dev server:

```bash
cd /projects/clever-os-v2/frontend && npm run dev
```

Navigate to an order detail page. Verify:
1. "+ Add Shift" button appears in the Shifts card header.
2. Clicking it opens the modal.
3. Selecting a shift date auto-fills MHD (shift_date + product.mhd_days).
4. Entering a proportion % auto-updates Planned kg.
5. Both shift date and shift type being set makes Charge appear in the format `{week}/{dow}-{typeId}/{year}`.
6. Submitting creates the shift and the new row appears in the table without page reload.
7. Cancel closes the modal without creating anything.

Stop the dev server.

- [ ] **Step 5: Commit**

```bash
cd /projects/clever-os-v2 && git add frontend/app/pages/orders/[id].vue
git commit -m "feat: add shift item creation modal to order detail page"
```

---

## Self-Review

**Spec coverage:**
- Shift date picker ✓ (date input, Task 5)
- Shift type selector ✓ (select from API, Tasks 1+3+5)
- Proportion % input ✓ (Task 5)
- Auto-calculated planned kg ✓ (Task 4 computed)
- Editable MHD pre-filled from product ✓ (Task 4 watcher, editable input in Task 5)
- Auto-generated charge number ✓ (Task 4 computed, same v1 formula)
- Link/button in shifts card ✓ (Task 5)
- New shift appears in list without reload ✓ (Task 4 saveNewShift appends)
- Backend persists amount and mhd ✓ (Task 2)

**No placeholders** — all code blocks are complete.

**Type consistency:** `ShiftType` interface matches what the API returns (id/code/name). `computedCharge` and `computedPlannedKg` match what `saveNewShift` sends. The response type in `saveNewShift` matches what `ShiftItemResource` returns.
