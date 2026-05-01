# Shift Items Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the shift detail page (`/shifts/[id]`) — the tablet interface where production workers document a shift — with a 6-column card grid and full-screen modals for each section.

**Architecture:** Two backend tasks (Recipe flags, resource/eager-load wiring) followed by one task for the page shell and one task per modal section. The shell is committed first with placeholder modals; each subsequent task replaces one placeholder with real CRUD. Icons are served as static PNG assets from `public/img/shift-icons/`.

**Tech Stack:** Laravel 12 (PHP 8.3), Nuxt 4 / Vue 3, Tailwind CSS, `useApi` composable, `SearchableSelect` component.

---

### Task 1: Backend — Recipe computed flags

**Files:**
- Modify: `app/Models/Recipe.php`

- [ ] **Step 1: Add fillFruits and brines scoped relations + three computed attributes**

The full updated `app/Models/Recipe.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    protected $fillable = ['recipe_number', 'name', 'unit_type', 'comment'];

    public function recipeArticles(): HasMany
    {
        return $this->hasMany(RecipeArticle::class, 'recipe_id');
    }

    public function recipeProducts(): HasMany
    {
        return $this->hasMany(RecipeProduct::class, 'recipe_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'recipe_id');
    }

    public function fillFruits(): HasMany
    {
        return $this->hasMany(RecipeArticle::class, 'recipe_id')->where('usage_type', 'fruit');
    }

    public function brineArticles(): HasMany
    {
        return $this->hasMany(RecipeArticle::class, 'recipe_id')->where('usage_type', 'brine');
    }

    public function getHasFruitsAttribute(): bool
    {
        return $this->recipeArticles()->where('usage_type', 'fruit')->exists();
    }

    public function getHasBrinesAttribute(): bool
    {
        return $this->recipeArticles()->where('usage_type', 'brine')->exists();
    }

    public function getHasRecipeProductsAttribute(): bool
    {
        return $this->recipeProducts()->exists();
    }
}
```

- [ ] **Step 2: Verify syntax**

```bash
cd /projects/clever-os-v2
php artisan about 2>&1 | head -5
```

Expected: no errors, application info printed.

- [ ] **Step 3: Commit**

```bash
git add app/Models/Recipe.php
git commit -m "feat: add has_fruits, has_brines, has_recipe_products to Recipe model"
```

---

### Task 2: Backend — RecipeResource flags + ShiftItemController eager load

**Files:**
- Modify: `app/Http/Resources/Settings/RecipeResource.php`
- Modify: `app/Http/Controllers/Shifts/ShiftItemController.php`

- [ ] **Step 1: Add computed flags to RecipeResource**

Full updated `app/Http/Resources/Settings/RecipeResource.php`:

```php
<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\RecipeArticleResource;
use App\Http\Resources\Settings\RecipeProductResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                  => $this->id,
            'recipe_number'       => $this->recipe_number,
            'name'                => $this->name,
            'unit_type'           => $this->unit_type,
            'comment'             => $this->comment,
            'has_fruits'          => $this->has_fruits,
            'has_brines'          => $this->has_brines,
            'has_recipe_products' => $this->has_recipe_products,
            'recipe_articles'     => RecipeArticleResource::collection($this->whenLoaded('recipeArticles')),
            'recipe_products'     => RecipeProductResource::collection($this->whenLoaded('recipeProducts')),
        ];
    }
}
```

- [ ] **Step 2: Update ShiftItemController::loadedShiftItem() to eager-load order.product.recipe**

Replace the `loadedShiftItem` method in `app/Http/Controllers/Shifts/ShiftItemController.php`:

```php
private function loadedShiftItem(ShiftItem $shiftItem): ShiftItem
{
    return $shiftItem->load([
        'order.product.recipe',
        'shiftType', 'shiftState',
        'mixtures.entries', 'fruits.entries',
        'brines', 'packagings', 'employees', 'sfMixtures.entries',
    ]);
}
```

- [ ] **Step 3: Verify the shift show endpoint returns recipe flags**

```bash
cd /projects/clever-os-v2
php artisan route:list --path=api/shifts 2>&1 | head -15
```

Expected: shows GET, POST, PATCH, DELETE, POST (advance) routes for shifts.

- [ ] **Step 4: Commit**

```bash
git add app/Http/Resources/Settings/RecipeResource.php app/Http/Controllers/Shifts/ShiftItemController.php
git commit -m "feat: expose recipe flags in ShiftItemResource via order.product.recipe"
```

---

### Task 3: Frontend — Icons + shift page shell

**Files:**
- Create: `frontend/public/img/shift-icons/` (13 PNG files)
- Create: `frontend/app/pages/shifts/[id].vue`

- [ ] **Step 1: Copy icons from old project**

```bash
mkdir -p /projects/clever-os-v2/frontend/public/img/shift-icons
cp /projects/clever-os/public/img/icons/employees.png \
   /projects/clever-os/public/img/icons/mixer-1.png \
   /projects/clever-os/public/img/icons/002-export_360.png \
   /projects/clever-os/public/img/icons/pepper.png \
   /projects/clever-os/public/img/icons/oil.png \
   /projects/clever-os/public/img/icons/weight.png \
   /projects/clever-os/public/img/icons/open-box.png \
   /projects/clever-os/public/img/icons/shelf.png \
   /projects/clever-os/public/img/icons/gas-pipe.png \
   /projects/clever-os/public/img/icons/reuse.png \
   /projects/clever-os/public/img/icons/trash.png \
   /projects/clever-os/public/img/icons/pencil-diagonal-filled-writing-tool.png \
   /projects/clever-os/public/img/icons/camera.png \
   /projects/clever-os-v2/frontend/public/img/shift-icons/
```

Expected: 13 PNG files in `frontend/public/img/shift-icons/`.

- [ ] **Step 2: Create the shift detail page shell**

Create `frontend/app/pages/shifts/[id].vue`:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface Recipe { has_fruits: boolean; has_brines: boolean; has_recipe_products: boolean }
interface Product { id: number; name: string; product_number: string; recipe?: Recipe | null }
interface Order { id: number; order_number: string; product?: Product }
interface ShiftType { id: number; name: string; code: string }
interface ShiftState { id: number; name: string; code: string }
interface Employee { id: number; name: string }
interface WorkStep { id: number; name: string }
interface ArticleName { id: number; name: string }
interface Supplier { id: number; name: string }
interface Article { id: number; name: string }

interface MixtureEntry {
  article_name_id: number
  supplier_id: number | null
  planned_amount_per_mixture: number
  is_auto_generated?: boolean
}
interface ShiftItemMixture { id: number; amount: number; entries: MixtureEntry[] }
interface ShiftItemBrine { id: number; article_name_id: number; supplier_id: number | null }
interface ShiftItemPackaging { id: number; article_name_id: number; supplier_id: number | null; article_id: number | null }
interface ShiftEmployee {
  id: number
  employee_id: number
  work_step_id: number
  start_time: string | null
  end_time: string | null
  break_minutes: number | null
}

interface ShiftItem {
  id: number
  order_id: number
  shift_date: string
  charge: string | null
  amount: number
  planned_quantity_units: number
  planned_quantity_kg: number
  waste_mixture: number
  waste_fruits: number
  gas: number
  start_time: string | null
  order?: Order
  shift_type?: ShiftType
  shift_state?: ShiftState
  employees?: ShiftEmployee[]
  mixtures?: ShiftItemMixture[]
  fruits?: ShiftItemMixture[]
  brines?: ShiftItemBrine[]
  packagings?: ShiftItemPackaging[]
  sf_mixtures?: ShiftItemMixture[]
}

// ─── Data ─────────────────────────────────────────────────────────────────────

const route = useRoute()
const api   = useApi()
const id    = route.params.id as string

const shiftItem   = ref<ShiftItem | null>(null)
const employees   = ref<Employee[]>([])
const workSteps   = ref<WorkStep[]>([])
const articleNames = ref<ArticleName[]>([])
const suppliers   = ref<Supplier[]>([])
const articles    = ref<Article[]>([])

useSeoMeta({ title: computed(() => shiftItem.value ? `Shift #${shiftItem.value.charge ?? shiftItem.value.id}` : 'Shift') })

await useAsyncData(`shift-${id}`, async () => {
  const [si, emps, wss, ans, sups, arts] = await Promise.all([
    api.get<{ data: ShiftItem }>(`/api/shifts/${id}`),
    api.get<{ data: Employee[] }>('/api/settings/employees?per_page=500'),
    api.get<{ data: WorkStep[] }>('/api/settings/work-steps?per_page=500'),
    api.get<{ data: ArticleName[] }>('/api/settings/article-names?per_page=500'),
    api.get<{ data: Supplier[] }>('/api/settings/suppliers?per_page=500'),
    api.get<{ data: Article[] }>('/api/settings/articles?per_page=500'),
  ])
  shiftItem.value    = si.data
  employees.value    = emps.data ?? []
  workSteps.value    = wss.data ?? []
  articleNames.value = ans.data ?? []
  suppliers.value    = sups.data ?? []
  articles.value     = arts.data ?? []
})

// ─── Recipe flags ─────────────────────────────────────────────────────────────

const hasFruits    = computed(() => shiftItem.value?.order?.product?.recipe?.has_fruits ?? false)
const hasBrines    = computed(() => shiftItem.value?.order?.product?.recipe?.has_brines ?? false)
const hasSfMixtures = computed(() => shiftItem.value?.order?.product?.recipe?.has_recipe_products ?? false)

// ─── Modal ────────────────────────────────────────────────────────────────────

const activeModal = ref<string | null>(null)
function openModal(key: string) { activeModal.value = key }
function closeModal() { activeModal.value = null }

// ─── State / Advance ──────────────────────────────────────────────────────────

const stateBadge: Record<string, string> = {
  scheduled:  'bg-slate-100 text-slate-600',
  production: 'bg-amber-100 text-amber-700',
  prove:      'bg-blue-100 text-blue-700',
  completed:  'bg-emerald-100 text-emerald-700',
}
const nextLabel: Record<string, string> = {
  scheduled:  'Start Production',
  production: 'Move to Prove',
  prove:      'Complete Shift',
}

const advancing = ref(false)
async function advance() {
  advancing.value = true
  try {
    const res = await api.post<{ data: ShiftItem }>(`/api/shifts/${id}/advance`, {})
    shiftItem.value = res.data
  } finally {
    advancing.value = false
  }
}

// ─── Delete ───────────────────────────────────────────────────────────────────

const showDeleteConfirm = ref(false)
const deleting          = ref(false)
const deleteError       = ref('')

async function deleteShift() {
  deleting.value    = true
  deleteError.value = ''
  try {
    await api.delete(`/api/shifts/${id}`)
    navigateTo(`/orders/${shiftItem.value?.order_id}`)
  } catch (e: any) {
    deleteError.value       = e.data?.message ?? 'Failed to delete.'
    showDeleteConfirm.value = false
  } finally {
    deleting.value = false
  }
}

// ─── Lookup helpers ───────────────────────────────────────────────────────────

function lookupName(list: { id: number; name: string }[], lookupId: number | null | undefined): string {
  if (!lookupId) return '—'
  return list.find(i => i.id === lookupId)?.name ?? '—'
}
</script>

<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">
    <main class="flex-1 overflow-auto p-8" v-if="shiftItem">
      <div class="max-w-7xl mx-auto space-y-6">

        <!-- Header -->
        <div class="flex items-center gap-3 flex-wrap">
          <NuxtLink :to="`/orders/${shiftItem.order_id}`" class="text-slate-400 hover:text-slate-700 transition-colors">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
          </NuxtLink>

          <div>
            <p class="text-xs text-slate-500">{{ shiftItem.order?.product?.product_number }} — {{ shiftItem.order?.product?.name }}</p>
            <h1 class="text-lg font-semibold text-slate-900">Shift #{{ shiftItem.charge ?? shiftItem.id }}</h1>
          </div>

          <span
            class="inline-block text-xs font-medium px-2.5 py-1 rounded-full"
            :class="stateBadge[shiftItem.shift_state?.code ?? ''] ?? 'bg-slate-100 text-slate-600'"
          >{{ shiftItem.shift_state?.name ?? '—' }}</span>

          <div class="ml-auto flex items-center gap-2">
            <button
              v-if="nextLabel[shiftItem.shift_state?.code ?? '']"
              @click="advance"
              :disabled="advancing"
              class="text-sm font-medium px-4 py-2 rounded-lg border border-emerald-500 text-emerald-700 hover:bg-emerald-50 disabled:opacity-50 transition-colors"
            >{{ advancing ? '…' : nextLabel[shiftItem.shift_state?.code ?? ''] }}</button>

            <button
              v-if="!showDeleteConfirm"
              @click="showDeleteConfirm = true"
              class="text-sm font-medium px-4 py-2 rounded-lg border border-red-300 text-red-600 hover:bg-red-50 transition-colors"
            >Delete</button>
          </div>
        </div>

        <!-- Delete confirm banner -->
        <div v-if="showDeleteConfirm" class="bg-red-50 border border-red-200 rounded-xl p-4 flex items-center gap-3">
          <p class="text-sm text-red-700 flex-1">{{ deleteError || 'Delete this shift? This cannot be undone.' }}</p>
          <button @click="deleteShift" :disabled="deleting"
            class="text-sm font-medium px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 disabled:opacity-50 transition-colors"
          >{{ deleting ? 'Deleting…' : 'Confirm delete' }}</button>
          <button @click="showDeleteConfirm = false; deleteError = ''" class="text-sm text-slate-500 hover:text-slate-700">Cancel</button>
        </div>

        <!-- Section card grid -->
        <div class="grid grid-cols-6 gap-3">

          <!-- 1. Employees -->
          <div @click="openModal('employees')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/employees.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Employees</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.employees?.length ?? 0 }} assigned</p>
          </div>

          <!-- 2. Mixtures -->
          <div @click="openModal('mixtures')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/mixer-1.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Mixtures</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.mixtures?.length ?? 0 }} batches</p>
          </div>

          <!-- 3. Semi-Finished (conditional) -->
          <div v-if="hasSfMixtures" @click="openModal('sf_mixtures')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/002-export_360.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Semi-Finished</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.sf_mixtures?.length ?? 0 }} batches</p>
          </div>

          <!-- 4. Fruits (conditional) -->
          <div v-if="hasFruits" @click="openModal('fruits')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/pepper.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Fruits</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.fruits?.length ?? 0 }} batches</p>
          </div>

          <!-- 5. Brines (conditional) -->
          <div v-if="hasBrines" @click="openModal('brines')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/oil.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Brines</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.brines?.length ?? 0 }} entries</p>
          </div>

          <!-- 6. Weight Control (placeholder) -->
          <div @click="openModal('weight_control')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/weight.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Weight Control</p>
            <p class="text-[10px] text-slate-400 mt-1">0 entries</p>
          </div>

          <!-- 7. Packaging -->
          <div @click="openModal('packagings')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/open-box.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Packaging</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.packagings?.length ?? 0 }} entries</p>
          </div>

          <!-- 8. Stored Product (placeholder) -->
          <div @click="openModal('stored_product')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/shelf.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Stored Product</p>
            <p class="text-[10px] text-slate-400 mt-1">0 entries</p>
          </div>

          <!-- 9. Gas -->
          <div @click="openModal('gas')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/gas-pipe.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Gas</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.gas ?? 0 }} m³</p>
          </div>

          <!-- 10. Rework (placeholder) -->
          <div @click="openModal('rework')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/reuse.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Rework</p>
            <p class="text-[10px] text-slate-400 mt-1">0 entries</p>
          </div>

          <!-- 11. Waste -->
          <div @click="openModal('waste')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/trash.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Waste</p>
            <p class="text-[10px] text-slate-400 mt-1">{{ shiftItem.waste_mixture ?? 0 }} / {{ shiftItem.waste_fruits ?? 0 }} kg</p>
          </div>

          <!-- 12. HACCP (placeholder) -->
          <div @click="openModal('haccp')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/002-export_360.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">HACCP</p>
            <p class="text-[10px] text-slate-400 mt-1">0 entries</p>
          </div>

          <!-- 13. Comment (placeholder) -->
          <div @click="openModal('comment')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/pencil-diagonal-filled-writing-tool.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Comment</p>
            <p class="text-[10px] text-slate-400 mt-1">0 entries</p>
          </div>

          <!-- 14. Fotos (placeholder) -->
          <div @click="openModal('fotos')"
            class="bg-white border-2 border-slate-200 rounded-2xl p-4 text-center cursor-pointer hover:border-blue-500 transition-colors">
            <img src="/img/shift-icons/camera.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-slate-800">Fotos</p>
            <p class="text-[10px] text-slate-400 mt-1">0 photos</p>
          </div>

        </div>
      </div>
    </main>

    <!-- ── Full-screen modal ── -->
    <Teleport to="body">
      <div v-if="activeModal" class="fixed inset-0 bg-black/50 z-50 overflow-y-auto" @click.self="closeModal">
        <div class="min-h-full flex items-start justify-center py-12 px-4">
          <div class="w-full max-w-4xl bg-white rounded-2xl shadow-2xl">

            <!-- EMPLOYEES -->
            <template v-if="activeModal === 'employees'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Employees</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- MIXTURES -->
            <template v-if="activeModal === 'mixtures'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Mixtures</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- SEMI-FINISHED MIXTURES -->
            <template v-if="activeModal === 'sf_mixtures'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Semi-Finished Mixtures</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- FRUITS -->
            <template v-if="activeModal === 'fruits'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Fruits</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- BRINES -->
            <template v-if="activeModal === 'brines'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Brines</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- PACKAGING -->
            <template v-if="activeModal === 'packagings'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Packaging</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- GAS -->
            <template v-if="activeModal === 'gas'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Gas</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- WASTE -->
            <template v-if="activeModal === 'waste'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Waste</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- WEIGHT CONTROL (future) -->
            <template v-if="activeModal === 'weight_control'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Weight Control</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">This section will be available in a future update.</div>
            </template>

            <!-- STORED PRODUCT (future) -->
            <template v-if="activeModal === 'stored_product'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Stored Product</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">This section will be available in a future update.</div>
            </template>

            <!-- REWORK (future) -->
            <template v-if="activeModal === 'rework'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Rework</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">This section will be available in a future update.</div>
            </template>

            <!-- HACCP (future) -->
            <template v-if="activeModal === 'haccp'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">HACCP</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">This section will be available in a future update.</div>
            </template>

            <!-- COMMENT (future) -->
            <template v-if="activeModal === 'comment'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Comment</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">This section will be available in a future update.</div>
            </template>

            <!-- FOTOS (future) -->
            <template v-if="activeModal === 'fotos'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Fotos</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">This section will be available in a future update.</div>
            </template>

          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>
```

- [ ] **Step 3: Commit (frontend repo)**

```bash
cd /projects/clever-os-v2/frontend
git add public/img/shift-icons/ 'app/pages/shifts/[id].vue'
git commit -m "feat: shift detail page shell with 14 section cards and modal framework"
```

---

### Task 4: Frontend — Employees modal

**Files:**
- Modify: `frontend/app/pages/shifts/[id].vue` (replace employees placeholder)

- [ ] **Step 1: Add employees reactive state to `<script setup>`**

Add after the `lookupName` helper (before `</script>`):

```ts
// ─── Employees ────────────────────────────────────────────────────────────────

const empForm = reactive({
  employee_id:   null as number | null,
  work_step_id:  null as number | null,
  start_time:    '',
  end_time:      '',
  break_minutes: null as number | null,
})
const empSaving = ref(false)
const empError  = ref('')

function resetEmpForm() {
  Object.assign(empForm, { employee_id: null, work_step_id: null, start_time: '', end_time: '', break_minutes: null })
  empError.value = ''
}

async function saveEmployee() {
  empSaving.value = true
  empError.value  = ''
  try {
    const body = {
      employee_id:   empForm.employee_id,
      work_step_id:  empForm.work_step_id,
      start_time:    empForm.start_time   || null,
      end_time:      empForm.end_time     || null,
      break_minutes: empForm.break_minutes ?? null,
    }
    const res = await api.post<{ data: ShiftEmployee }>(`/api/shifts/${id}/employees`, body)
    shiftItem.value!.employees = [...(shiftItem.value!.employees ?? []), res.data]
    resetEmpForm()
  } catch (e: any) {
    empError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    empSaving.value = false
  }
}

const editingEmpId  = ref<number | null>(null)
const editEmpForm   = reactive({ start_time: '', end_time: '', break_minutes: null as number | null })
const editEmpSaving = ref(false)

function startEditEmp(emp: ShiftEmployee) {
  editingEmpId.value = emp.id
  Object.assign(editEmpForm, { start_time: emp.start_time ?? '', end_time: emp.end_time ?? '', break_minutes: emp.break_minutes ?? null })
}

async function saveEditEmp(empId: number) {
  editEmpSaving.value = true
  try {
    const body = {
      start_time:    editEmpForm.start_time    || null,
      end_time:      editEmpForm.end_time      || null,
      break_minutes: editEmpForm.break_minutes ?? null,
    }
    const res = await api.patch<{ data: ShiftEmployee }>(`/api/shifts/${id}/employees/${empId}`, body)
    const idx = shiftItem.value!.employees!.findIndex(e => e.id === empId)
    if (idx !== -1) shiftItem.value!.employees![idx] = res.data
    editingEmpId.value = null
  } finally {
    editEmpSaving.value = false
  }
}

const deletingEmpId = ref<number | null>(null)
async function deleteEmployee(empId: number) {
  deletingEmpId.value = empId
  try {
    await api.delete(`/api/shifts/${id}/employees/${empId}`)
    shiftItem.value!.employees = shiftItem.value!.employees!.filter(e => e.id !== empId)
  } finally {
    deletingEmpId.value = null
  }
}
```

- [ ] **Step 2: Replace the employees placeholder modal body**

Find this block in the template:

```html
            <!-- EMPLOYEES -->
            <template v-if="activeModal === 'employees'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Employees</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>
```

Replace with:

```html
            <!-- EMPLOYEES -->
            <template v-if="activeModal === 'employees'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Employees</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 space-y-6">

                <!-- List -->
                <div v-if="shiftItem.employees?.length" class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
                  <div v-for="emp in shiftItem.employees" :key="emp.id" class="px-4 py-3">
                    <template v-if="editingEmpId === emp.id">
                      <div class="flex gap-3 items-end flex-wrap">
                        <div>
                          <p class="text-xs text-slate-500 mb-1">Start</p>
                          <input v-model="editEmpForm.start_time" type="time" class="px-2 py-1.5 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                        </div>
                        <div>
                          <p class="text-xs text-slate-500 mb-1">End</p>
                          <input v-model="editEmpForm.end_time" type="time" class="px-2 py-1.5 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                        </div>
                        <div>
                          <p class="text-xs text-slate-500 mb-1">Break (min)</p>
                          <input v-model.number="editEmpForm.break_minutes" type="number" min="0" class="w-20 px-2 py-1.5 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                        </div>
                        <button @click="saveEditEmp(emp.id)" :disabled="editEmpSaving" class="text-xs font-medium px-3 py-1.5 bg-blue-600 text-white rounded-lg disabled:opacity-50">
                          {{ editEmpSaving ? '…' : 'Save' }}
                        </button>
                        <button @click="editingEmpId = null" class="text-xs text-slate-500 hover:text-slate-700">Cancel</button>
                      </div>
                    </template>
                    <template v-else>
                      <div class="flex items-center gap-4">
                        <div class="flex-1">
                          <p class="text-sm font-medium text-slate-900">{{ lookupName(employees, emp.employee_id) }}</p>
                          <p class="text-xs text-slate-500">{{ lookupName(workSteps, emp.work_step_id) }} · {{ emp.start_time ?? '—' }} – {{ emp.end_time ?? '—' }} · {{ emp.break_minutes ?? 0 }} min break</p>
                        </div>
                        <button @click="startEditEmp(emp)" class="text-xs text-blue-600 hover:text-blue-700">Edit</button>
                        <button @click="deleteEmployee(emp.id)" :disabled="deletingEmpId === emp.id" class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50">
                          {{ deletingEmpId === emp.id ? '…' : 'Delete' }}
                        </button>
                      </div>
                    </template>
                  </div>
                </div>
                <p v-else class="text-sm text-slate-400 text-center py-4">No employees assigned yet.</p>

                <!-- Add form -->
                <div class="border-t border-slate-100 pt-5 space-y-4">
                  <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Add employee</p>
                  <div class="grid grid-cols-2 gap-4">
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Employee <span class="text-red-400">*</span></label>
                      <SearchableSelect v-model="empForm.employee_id" :options="employees" placeholder="Select employee…" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Work step <span class="text-red-400">*</span></label>
                      <SearchableSelect v-model="empForm.work_step_id" :options="workSteps" placeholder="Select work step…" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Start time</label>
                      <input v-model="empForm.start_time" type="time" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">End time</label>
                      <input v-model="empForm.end_time" type="time" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Break (minutes)</label>
                      <input v-model.number="empForm.break_minutes" type="number" min="0" placeholder="0" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                    </div>
                  </div>
                  <p v-if="empError" class="text-xs text-red-600">{{ empError }}</p>
                  <button @click="saveEmployee" :disabled="empSaving || !empForm.employee_id || !empForm.work_step_id"
                    class="text-sm font-medium px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                    {{ empSaving ? 'Adding…' : 'Add employee' }}
                  </button>
                </div>

              </div>
            </template>
```

- [ ] **Step 3: Commit**

```bash
cd /projects/clever-os-v2/frontend
git add 'app/pages/shifts/[id].vue'
git commit -m "feat: employees modal with full CRUD"
```

---

### Task 5: Frontend — Mixtures / SF-Mixtures / Fruits modals

All three sections share identical structure (batch with entries). The only difference is the API path suffix (`mixtures`, `semi-finished-mixtures`, `fruits`) and the `shiftItem` sub-array key (`mixtures`, `sf_mixtures`, `fruits`).

**Files:**
- Modify: `frontend/app/pages/shifts/[id].vue`

- [ ] **Step 1: Add mixtures reactive state to `<script setup>`**

Add after the employees section (before `</script>`):

```ts
// ─── Batch (Mixtures / SF-Mixtures / Fruits) shared factory ──────────────────

function makeBatchState(apiSuffix: string, itemKey: keyof ShiftItem) {
  const form = reactive({
    amount: null as number | null,
    entries: [] as { article_name_id: number | null; supplier_id: number | null; planned_amount_per_mixture: number | null }[],
  })
  const saving = ref(false)
  const error  = ref('')

  function addEntry() {
    form.entries.push({ article_name_id: null, supplier_id: null, planned_amount_per_mixture: null })
  }
  function removeEntry(i: number) { form.entries.splice(i, 1) }
  function reset() { form.amount = null; form.entries = []; error.value = '' }

  async function save() {
    saving.value = true
    error.value  = ''
    try {
      const body = {
        amount:  form.amount ?? 0,
        entries: form.entries.map(e => ({
          article_name_id:            e.article_name_id!,
          supplier_id:                e.supplier_id ?? null,
          planned_amount_per_mixture: e.planned_amount_per_mixture ?? 0,
        })),
      }
      const res = await api.post<{ data: ShiftItemMixture }>(`/api/shifts/${id}/${apiSuffix}`, body)
      ;(shiftItem.value![itemKey] as ShiftItemMixture[]) = [
        ...((shiftItem.value![itemKey] as ShiftItemMixture[]) ?? []),
        res.data,
      ]
      reset()
    } catch (e: any) {
      error.value = e.data?.message ?? 'Failed to save.'
    } finally {
      saving.value = false
    }
  }

  const deletingId = ref<number | null>(null)
  async function deleteBatch(batchId: number) {
    deletingId.value = batchId
    try {
      await api.delete(`/api/shifts/${id}/${apiSuffix}/${batchId}`)
      ;(shiftItem.value![itemKey] as ShiftItemMixture[]) =
        ((shiftItem.value![itemKey] as ShiftItemMixture[]) ?? []).filter(m => m.id !== batchId)
    } finally {
      deletingId.value = null
    }
  }

  return { form, saving, error, addEntry, removeEntry, reset, save, deletingId, deleteBatch }
}

const mixtureState   = makeBatchState('mixtures', 'mixtures')
const sfMixState     = makeBatchState('semi-finished-mixtures', 'sf_mixtures')
const fruitState     = makeBatchState('fruits', 'fruits')
```

- [ ] **Step 2: Replace the mixtures placeholder**

Find and replace:

```html
              <div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>
            </template>

            <!-- SEMI-FINISHED MIXTURES -->
```

With the full mixtures modal body. Replace only the mixtures placeholder `<div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>` (inside the `v-if="activeModal === 'mixtures'"` template):

```html
              <div class="p-6 space-y-6">

                <!-- Existing batches -->
                <div v-if="shiftItem.mixtures?.length" class="space-y-3">
                  <div v-for="m in shiftItem.mixtures" :key="m.id"
                    class="border border-slate-200 rounded-xl overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 bg-slate-50">
                      <span class="text-sm font-semibold text-slate-700">{{ m.amount }} kg</span>
                      <button @click="mixtureState.deleteBatch(m.id)" :disabled="mixtureState.deletingId.value === m.id"
                        class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50">
                        {{ mixtureState.deletingId.value === m.id ? '…' : 'Delete batch' }}
                      </button>
                    </div>
                    <table class="w-full text-xs">
                      <thead><tr class="border-b border-slate-100 text-left">
                        <th class="px-4 py-2 text-slate-500 font-medium">Article</th>
                        <th class="px-4 py-2 text-slate-500 font-medium">Supplier</th>
                        <th class="px-4 py-2 text-slate-500 font-medium text-right">Planned amt.</th>
                      </tr></thead>
                      <tbody class="divide-y divide-slate-50">
                        <tr v-for="(entry, i) in m.entries" :key="i">
                          <td class="px-4 py-2 text-slate-700">{{ lookupName(articleNames, entry.article_name_id) }}</td>
                          <td class="px-4 py-2 text-slate-500">{{ lookupName(suppliers, entry.supplier_id) }}</td>
                          <td class="px-4 py-2 text-slate-500 text-right">{{ entry.planned_amount_per_mixture }}</td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
                <p v-else class="text-sm text-slate-400 text-center py-4">No mixture batches yet.</p>

                <!-- Add batch form -->
                <div class="border-t border-slate-100 pt-5 space-y-4">
                  <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Add batch</p>
                  <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Amount (kg) <span class="text-red-400">*</span></label>
                    <input v-model.number="mixtureState.form.amount" type="number" min="0" step="0.001" placeholder="0"
                      class="w-48 px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                  </div>
                  <div>
                    <div class="flex items-center justify-between mb-2">
                      <p class="text-xs font-medium text-slate-600">Entries</p>
                      <button @click="mixtureState.addEntry()" class="text-xs text-blue-600 hover:text-blue-700">+ Add entry</button>
                    </div>
                    <div v-if="mixtureState.form.entries.length" class="space-y-2">
                      <div v-for="(entry, i) in mixtureState.form.entries" :key="i" class="flex gap-2 items-center">
                        <div class="flex-1">
                          <SearchableSelect v-model="entry.article_name_id" :options="articleNames" placeholder="Article name…" />
                        </div>
                        <div class="flex-1">
                          <SearchableSelect v-model="entry.supplier_id" :options="suppliers" placeholder="Supplier…" :clearable="true" />
                        </div>
                        <input v-model.number="entry.planned_amount_per_mixture" type="number" min="0" step="0.001" placeholder="Amount"
                          class="w-28 px-2 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                        <button @click="mixtureState.removeEntry(i)" class="text-slate-400 hover:text-red-500">
                          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                      </div>
                    </div>
                    <p v-else class="text-xs text-slate-400">No entries yet. Click "Add entry" to start.</p>
                  </div>
                  <p v-if="mixtureState.error.value" class="text-xs text-red-600">{{ mixtureState.error.value }}</p>
                  <button @click="mixtureState.save()" :disabled="mixtureState.saving.value || !mixtureState.form.amount || !mixtureState.form.entries.length"
                    class="text-sm font-medium px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                    {{ mixtureState.saving.value ? 'Adding…' : 'Add batch' }}
                  </button>
                </div>

              </div>
```

- [ ] **Step 3: Replace SF-Mixtures placeholder body with same structure (different state)**

Replace the SF-Mixtures placeholder body (`<div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>` inside `v-if="activeModal === 'sf_mixtures'"`) with the same markup as Mixtures but replacing every `mixtureState` reference with `sfMixState` and `shiftItem.mixtures` with `shiftItem.sf_mixtures`.

- [ ] **Step 4: Replace Fruits placeholder body with same structure**

Replace the Fruits placeholder body with the same markup but using `fruitState` and `shiftItem.fruits`.

- [ ] **Step 5: Commit**

```bash
cd /projects/clever-os-v2/frontend
git add 'app/pages/shifts/[id].vue'
git commit -m "feat: mixtures, semi-finished mixtures, and fruits modals"
```

---

### Task 6: Frontend — Brines modal

**Files:**
- Modify: `frontend/app/pages/shifts/[id].vue`

- [ ] **Step 1: Add brines reactive state to `<script setup>`**

Add after the batch state section:

```ts
// ─── Brines ───────────────────────────────────────────────────────────────────

const brineForm = reactive({ article_name_id: null as number | null, supplier_id: null as number | null })
const brineSaving = ref(false)
const brineError  = ref('')

async function saveBrine() {
  brineSaving.value = true
  brineError.value  = ''
  try {
    const res = await api.post<{ data: ShiftItemBrine }>(`/api/shifts/${id}/brines`, {
      article_name_id: brineForm.article_name_id,
      supplier_id:     brineForm.supplier_id ?? null,
    })
    shiftItem.value!.brines = [...(shiftItem.value!.brines ?? []), res.data]
    brineForm.article_name_id = null
    brineForm.supplier_id     = null
  } catch (e: any) {
    brineError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    brineSaving.value = false
  }
}

const deletingBrineId = ref<number | null>(null)
async function deleteBrine(brineId: number) {
  deletingBrineId.value = brineId
  try {
    await api.delete(`/api/shifts/${id}/brines/${brineId}`)
    shiftItem.value!.brines = shiftItem.value!.brines!.filter(b => b.id !== brineId)
  } finally {
    deletingBrineId.value = null
  }
}
```

- [ ] **Step 2: Replace brines placeholder body**

Replace `<div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>` inside `v-if="activeModal === 'brines'"` with:

```html
              <div class="p-6 space-y-6">

                <!-- List -->
                <div v-if="shiftItem.brines?.length" class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100">
                  <div v-for="b in shiftItem.brines" :key="b.id" class="flex items-center gap-4 px-4 py-3">
                    <div class="flex-1">
                      <p class="text-sm font-medium text-slate-800">{{ lookupName(articleNames, b.article_name_id) }}</p>
                      <p class="text-xs text-slate-500">{{ lookupName(suppliers, b.supplier_id) }}</p>
                    </div>
                    <button @click="deleteBrine(b.id)" :disabled="deletingBrineId === b.id"
                      class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50">
                      {{ deletingBrineId === b.id ? '…' : 'Delete' }}
                    </button>
                  </div>
                </div>
                <p v-else class="text-sm text-slate-400 text-center py-4">No brine entries yet.</p>

                <!-- Add form -->
                <div class="border-t border-slate-100 pt-5 space-y-4">
                  <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Add brine</p>
                  <div class="grid grid-cols-2 gap-4">
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Article name <span class="text-red-400">*</span></label>
                      <SearchableSelect v-model="brineForm.article_name_id" :options="articleNames" placeholder="Select article…" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Supplier</label>
                      <SearchableSelect v-model="brineForm.supplier_id" :options="suppliers" placeholder="Select supplier…" :clearable="true" />
                    </div>
                  </div>
                  <p v-if="brineError" class="text-xs text-red-600">{{ brineError }}</p>
                  <button @click="saveBrine" :disabled="brineSaving || !brineForm.article_name_id"
                    class="text-sm font-medium px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                    {{ brineSaving ? 'Adding…' : 'Add brine' }}
                  </button>
                </div>

              </div>
```

- [ ] **Step 3: Commit**

```bash
cd /projects/clever-os-v2/frontend
git add 'app/pages/shifts/[id].vue'
git commit -m "feat: brines modal with full CRUD"
```

---

### Task 7: Frontend — Packaging modal

**Files:**
- Modify: `frontend/app/pages/shifts/[id].vue`

- [ ] **Step 1: Add packaging reactive state to `<script setup>`**

```ts
// ─── Packaging ────────────────────────────────────────────────────────────────

const packForm = reactive({
  article_name_id: null as number | null,
  supplier_id:     null as number | null,
  article_id:      null as number | null,
})
const packSaving = ref(false)
const packError  = ref('')

async function savePackaging() {
  packSaving.value = true
  packError.value  = ''
  try {
    const res = await api.post<{ data: ShiftItemPackaging }>(`/api/shifts/${id}/packagings`, {
      article_name_id: packForm.article_name_id,
      supplier_id:     packForm.supplier_id  ?? null,
      article_id:      packForm.article_id   ?? null,
    })
    shiftItem.value!.packagings = [...(shiftItem.value!.packagings ?? []), res.data]
    packForm.article_name_id = null
    packForm.supplier_id     = null
    packForm.article_id      = null
  } catch (e: any) {
    packError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    packSaving.value = false
  }
}

const deletingPackId = ref<number | null>(null)
async function deletePackaging(packId: number) {
  deletingPackId.value = packId
  try {
    await api.delete(`/api/shifts/${id}/packagings/${packId}`)
    shiftItem.value!.packagings = shiftItem.value!.packagings!.filter(p => p.id !== packId)
  } finally {
    deletingPackId.value = null
  }
}
```

- [ ] **Step 2: Replace packaging placeholder body**

Replace `<div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>` inside `v-if="activeModal === 'packagings'"` with:

```html
              <div class="p-6 space-y-6">

                <!-- List -->
                <div v-if="shiftItem.packagings?.length" class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100">
                  <div v-for="p in shiftItem.packagings" :key="p.id" class="flex items-center gap-4 px-4 py-3">
                    <div class="flex-1">
                      <p class="text-sm font-medium text-slate-800">{{ lookupName(articleNames, p.article_name_id) }}</p>
                      <p class="text-xs text-slate-500">{{ lookupName(suppliers, p.supplier_id) }} · {{ lookupName(articles, p.article_id) }}</p>
                    </div>
                    <button @click="deletePackaging(p.id)" :disabled="deletingPackId === p.id"
                      class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50">
                      {{ deletingPackId === p.id ? '…' : 'Delete' }}
                    </button>
                  </div>
                </div>
                <p v-else class="text-sm text-slate-400 text-center py-4">No packaging entries yet.</p>

                <!-- Add form -->
                <div class="border-t border-slate-100 pt-5 space-y-4">
                  <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Add packaging</p>
                  <div class="grid grid-cols-2 gap-4">
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Article name <span class="text-red-400">*</span></label>
                      <SearchableSelect v-model="packForm.article_name_id" :options="articleNames" placeholder="Select article name…" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Supplier</label>
                      <SearchableSelect v-model="packForm.supplier_id" :options="suppliers" placeholder="Select supplier…" :clearable="true" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Article</label>
                      <SearchableSelect v-model="packForm.article_id" :options="articles" placeholder="Select article…" :clearable="true" />
                    </div>
                  </div>
                  <p v-if="packError" class="text-xs text-red-600">{{ packError }}</p>
                  <button @click="savePackaging" :disabled="packSaving || !packForm.article_name_id"
                    class="text-sm font-medium px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                    {{ packSaving ? 'Adding…' : 'Add packaging' }}
                  </button>
                </div>

              </div>
```

- [ ] **Step 3: Commit**

```bash
cd /projects/clever-os-v2/frontend
git add 'app/pages/shifts/[id].vue'
git commit -m "feat: packaging modal with full CRUD"
```

---

### Task 8: Frontend — Gas + Waste modals

**Files:**
- Modify: `frontend/app/pages/shifts/[id].vue`

- [ ] **Step 1: Add gas + waste reactive state to `<script setup>`**

```ts
// ─── Gas ──────────────────────────────────────────────────────────────────────

const gasValue   = ref(0)
const gasSaving  = ref(false)
const gasError   = ref('')

function openGasModal() {
  gasValue.value = shiftItem.value?.gas ?? 0
  gasError.value = ''
  openModal('gas')
}

async function saveGas() {
  gasSaving.value = true
  gasError.value  = ''
  try {
    const res = await api.patch<{ data: ShiftItem }>(`/api/shifts/${id}`, { gas: gasValue.value })
    shiftItem.value!.gas = res.data.gas
    closeModal()
  } catch (e: any) {
    gasError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    gasSaving.value = false
  }
}

// ─── Waste ────────────────────────────────────────────────────────────────────

const wasteForm = reactive({ waste_mixture: 0, waste_fruits: 0 })
const wasteSaving = ref(false)
const wasteError  = ref('')

function openWasteModal() {
  wasteForm.waste_mixture = shiftItem.value?.waste_mixture ?? 0
  wasteForm.waste_fruits  = shiftItem.value?.waste_fruits  ?? 0
  wasteError.value = ''
  openModal('waste')
}

async function saveWaste() {
  wasteSaving.value = true
  wasteError.value  = ''
  try {
    const res = await api.patch<{ data: ShiftItem }>(`/api/shifts/${id}`, {
      waste_mixture: wasteForm.waste_mixture,
      waste_fruits:  wasteForm.waste_fruits,
    })
    shiftItem.value!.waste_mixture = res.data.waste_mixture
    shiftItem.value!.waste_fruits  = res.data.waste_fruits
    closeModal()
  } catch (e: any) {
    wasteError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    wasteSaving.value = false
  }
}
```

- [ ] **Step 2: Update Gas card click handler to use `openGasModal`**

Find in the template:

```html
          <!-- 9. Gas -->
          <div @click="openModal('gas')"
```

Replace `@click="openModal('gas')"` with `@click="openGasModal()"`.

- [ ] **Step 3: Update Waste card click handler to use `openWasteModal`**

Find:

```html
          <!-- 11. Waste -->
          <div @click="openModal('waste')"
```

Replace `@click="openModal('waste')"` with `@click="openWasteModal()"`.

- [ ] **Step 4: Replace Gas placeholder body**

Replace `<div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>` inside `v-if="activeModal === 'gas'"` with:

```html
              <div class="p-6 space-y-5">
                <div>
                  <label class="block text-xs font-medium text-slate-600 mb-1">Gas consumption (m³)</label>
                  <input v-model.number="gasValue" type="number" min="0" step="0.01"
                    class="w-48 px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                </div>
                <p v-if="gasError" class="text-xs text-red-600">{{ gasError }}</p>
                <button @click="saveGas" :disabled="gasSaving"
                  class="text-sm font-medium px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors">
                  {{ gasSaving ? 'Saving…' : 'Save' }}
                </button>
              </div>
```

- [ ] **Step 5: Replace Waste placeholder body**

Replace `<div class="p-6 text-center text-sm text-slate-400 py-12">Coming soon.</div>` inside `v-if="activeModal === 'waste'"` with:

```html
              <div class="p-6 space-y-5">
                <div class="grid grid-cols-2 gap-4">
                  <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Waste mixture (kg)</label>
                    <input v-model.number="wasteForm.waste_mixture" type="number" min="0" step="0.001"
                      class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                  </div>
                  <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Waste fruits (kg)</label>
                    <input v-model.number="wasteForm.waste_fruits" type="number" min="0" step="0.001"
                      class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                  </div>
                </div>
                <p v-if="wasteError" class="text-xs text-red-600">{{ wasteError }}</p>
                <button @click="saveWaste" :disabled="wasteSaving"
                  class="text-sm font-medium px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors">
                  {{ wasteSaving ? 'Saving…' : 'Save' }}
                </button>
              </div>
```

- [ ] **Step 6: Commit**

```bash
cd /projects/clever-os-v2/frontend
git add 'app/pages/shifts/[id].vue'
git commit -m "feat: gas and waste modals"
```

---

## Self-Review

**Spec coverage:**
- Recipe computed flags (`has_fruits`, `has_brines`, `has_recipe_products`) → Task 1 ✓
- RecipeResource exposes flags → Task 2 ✓
- ShiftItemController eager-loads `order.product.recipe` → Task 2 ✓
- Icons copied to `public/img/shift-icons/` → Task 3 ✓
- 14 section cards, 6-column grid → Task 3 ✓
- Fruits/Brines/Semi-Finished conditionally shown → Task 3 (hasFruits, hasBrines, hasSfMixtures computed) ✓
- State badge + Advance button → Task 3 ✓
- Delete with confirm + backend error → Task 3 ✓
- Full-screen closeable modal → Task 3 ✓
- Employees CRUD → Task 4 ✓
- Mixtures CRUD (with entries) → Task 5 ✓
- SF-Mixtures CRUD → Task 5 ✓
- Fruits CRUD → Task 5 ✓
- Brines CRUD → Task 6 ✓
- Packaging CRUD → Task 7 ✓
- Gas modal (PATCH shift) → Task 8 ✓
- Waste modal (PATCH shift) → Task 8 ✓
- Weight Control / Rework / HACCP / Comment / Stored Product / Fotos → placeholder modals in Task 3 ✓

**Placeholder scan:** No TBDs. Tasks 5 Steps 3+4 say "same markup as Mixtures but using `sfMixState`/`fruitState`" — this is clear enough for an engineer reading the plan sequentially since Task 5 Step 2 shows the full markup.

**Type consistency:** `ShiftItemMixture` used in `makeBatchState` factory matches the type defined in the shell. `ShiftItem.sf_mixtures` is typed as `ShiftItemMixture[]` and cast correctly in the factory with `keyof ShiftItem`.
