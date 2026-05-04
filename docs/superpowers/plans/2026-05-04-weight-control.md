# Weight Control Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a Weight Control sub-resource to shift items, allowing operators to record multiple kg measurements per shift separated by type (fruits / mixtures).

**Architecture:** New `shift_item_weight_controls` table with a `type` enum discriminator. Standard Laravel sub-resource pattern (model → resource → controller → routes). Frontend follows the established composable + section component pattern used by Brines, Packagings, etc.

**Tech Stack:** Laravel 12 (PHP), PHPUnit, Nuxt 4 (Vue 3, TypeScript, Tailwind CSS)

---

## File Map

| Action | Path |
|---|---|
| Create | `database/migrations/tenant/2026_05_04_000002_create_shift_item_weight_controls_table.php` |
| Create | `app/Models/ShiftItemWeightControl.php` |
| Modify | `app/Models/ShiftItem.php` |
| Create | `app/Http/Resources/Shifts/ShiftItemWeightControlResource.php` |
| Modify | `app/Http/Resources/Shifts/ShiftItemResource.php` |
| Modify | `app/Http/Controllers/Shifts/ShiftItemController.php` |
| Create | `app/Http/Controllers/Shifts/ShiftItemWeightControlController.php` |
| Modify | `routes/shifts.php` |
| Modify | `tests/Feature/Shifts/ShiftSubResourceTest.php` |
| Modify | `frontend/app/types/shifts.ts` |
| Create | `frontend/app/composables/shifts/useShiftWeightControl.ts` |
| Create | `frontend/app/components/shifts/WeightControlSection.vue` |
| Modify | `frontend/app/pages/shifts/[id].vue` |

---

## Task 1: Migration

**Files:**
- Create: `database/migrations/tenant/2026_05_04_000002_create_shift_item_weight_controls_table.php`

- [ ] **Step 1: Create the migration file**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_weight_controls', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->enum('type', ['fruits', 'mixtures']);
            $table->decimal('kg', 8, 3);
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_weight_controls');
    }
};
```

- [ ] **Step 2: Run the migration**

```bash
cd /projects/clever-os-v2 && php artisan tenants:artisan "migrate --path=database/migrations/tenant/2026_05_04_000002_create_shift_item_weight_controls_table.php" --tenant=test
```

Expected: `Migrating: 2026_05_04_000002_...` then `Migrated`.

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_05_04_000002_create_shift_item_weight_controls_table.php
git commit -m "feat: add shift_item_weight_controls migration"
```

---

## Task 2: Model + ShiftItem Relationship

**Files:**
- Create: `app/Models/ShiftItemWeightControl.php`
- Modify: `app/Models/ShiftItem.php`

- [ ] **Step 1: Create `ShiftItemWeightControl` model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemWeightControl extends Model
{
    protected $fillable = ['shift_item_id', 'type', 'kg'];

    protected $casts = ['kg' => 'decimal:3'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }
}
```

- [ ] **Step 2: Add `weightControls()` to `ShiftItem`**

In `app/Models/ShiftItem.php`, add this line after the `storedProducts()` relationship (line 38):

```php
    public function weightControls(): HasMany { return $this->hasMany(ShiftItemWeightControl::class, 'shift_item_id'); }
```

- [ ] **Step 3: Commit**

```bash
git add app/Models/ShiftItemWeightControl.php app/Models/ShiftItem.php
git commit -m "feat: add ShiftItemWeightControl model and ShiftItem relationship"
```

---

## Task 3: Resource + ShiftItemResource Update + Eager Loading

**Files:**
- Create: `app/Http/Resources/Shifts/ShiftItemWeightControlResource.php`
- Modify: `app/Http/Resources/Shifts/ShiftItemResource.php`
- Modify: `app/Http/Controllers/Shifts/ShiftItemController.php`

- [ ] **Step 1: Create `ShiftItemWeightControlResource`**

```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemWeightControlResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'shift_item_id' => $this->shift_item_id,
            'type'          => $this->type,
            'kg'            => (float) $this->kg,
        ];
    }
}
```

- [ ] **Step 2: Add `weight_controls` to `ShiftItemResource`**

In `app/Http/Resources/Shifts/ShiftItemResource.php`, add this line after the `'stored_products'` entry (line 37):

```php
            'weight_controls'        => ShiftItemWeightControlResource::collection($this->whenLoaded('weightControls')),
```

- [ ] **Step 3: Extend eager loading in `ShiftItemController`**

In `app/Http/Controllers/Shifts/ShiftItemController.php`, update `loadedShiftItem()` to add `weightControls`:

```php
    private function loadedShiftItem(ShiftItem $shiftItem): ShiftItem
    {
        return $shiftItem->load([
            'order.product.recipe.recipeArticles',
            'order.product.recipe.recipeProducts',
            'shiftType', 'shiftState',
            'mixtures.entries', 'fruits.entries',
            'brines', 'packagings', 'employees', 'sfMixtures.entries',
            'storedProducts.warehouseItems.slot', 'storedProducts.palletType',
            'weightControls',
        ]);
    }
```

- [ ] **Step 4: Commit**

```bash
git add app/Http/Resources/Shifts/ShiftItemWeightControlResource.php \
        app/Http/Resources/Shifts/ShiftItemResource.php \
        app/Http/Controllers/Shifts/ShiftItemController.php
git commit -m "feat: add ShiftItemWeightControlResource and wire into ShiftItemResource"
```

---

## Task 4: Controller

**Files:**
- Create: `app/Http/Controllers/Shifts/ShiftItemWeightControlController.php`

- [ ] **Step 1: Create the controller**

```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemWeightControlResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemWeightControl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemWeightControlController extends Controller
{
    private array $rules = [
        'type' => 'required|in:fruits,mixtures',
        'kg'   => 'required|numeric|min:0.001',
    ];

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate($this->rules);
        $validated['shift_item_id'] = $shiftItem->id;

        $wc = ShiftItemWeightControl::create($validated);

        return response()->json(['data' => new ShiftItemWeightControlResource($wc)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemWeightControl $weightControl): JsonResponse
    {
        abort_if($weightControl->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate($this->rules);
        $weightControl->update($validated);

        return response()->json(['data' => new ShiftItemWeightControlResource($weightControl)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemWeightControl $weightControl): JsonResponse
    {
        abort_if($weightControl->shift_item_id !== $shiftItem->id, 404);

        $weightControl->delete();

        return response()->json(null, 204);
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftItemWeightControlController.php
git commit -m "feat: add ShiftItemWeightControlController"
```

---

## Task 5: Routes

**Files:**
- Modify: `routes/shifts.php`

- [ ] **Step 1: Add the import and three routes**

Add the import at the top with the other controller imports:

```php
use App\Http\Controllers\Shifts\ShiftItemWeightControlController;
```

Add the routes at the bottom of the group, after the Stored Products block:

```php
    // Weight Controls
    Route::post('/{shiftItem}/weight-controls',                          [ShiftItemWeightControlController::class, 'store']);
    Route::patch('/{shiftItem}/weight-controls/{weightControl}',         [ShiftItemWeightControlController::class, 'update']);
    Route::delete('/{shiftItem}/weight-controls/{weightControl}',        [ShiftItemWeightControlController::class, 'destroy']);
```

- [ ] **Step 2: Verify routes are registered**

```bash
cd /projects/clever-os-v2 && php artisan route:list --path=api/shifts | grep weight
```

Expected output includes 3 routes: POST `weight-controls`, PATCH `weight-controls/{weightControl}`, DELETE `weight-controls/{weightControl}`.

- [ ] **Step 3: Commit**

```bash
git add routes/shifts.php
git commit -m "feat: add weight-control routes"
```

---

## Task 6: Backend Tests

**Files:**
- Modify: `tests/Feature/Shifts/ShiftSubResourceTest.php`

- [ ] **Step 1: Add import for `ShiftItemWeightControl`**

In the imports section at the top of the test file, add:

```php
use App\Models\ShiftItemWeightControl;
```

- [ ] **Step 2: Add 5 test methods at the bottom of the class (before the closing `}`)**

```php
    // --- Weight Controls ---

    public function test_can_create_weight_control(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/weight-controls", [
            'type' => 'fruits',
            'kg'   => 12.5,
        ])->assertStatus(201)
          ->assertJsonPath('data.type', 'fruits')
          ->assertJsonPath('data.kg', 12.5);

        $this->tenant->run(fn () =>
            $this->assertDatabaseHas('shift_item_weight_controls', [
                'shift_item_id' => $this->shiftItemId,
                'type'          => 'fruits',
            ])
        );
    }

    public function test_weight_control_requires_valid_type(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/weight-controls", [
            'type' => 'invalid',
            'kg'   => 10.0,
        ])->assertStatus(422);
    }

    public function test_can_update_weight_control(): void
    {
        $wcId = $this->tenant->run(fn () => ShiftItemWeightControl::create([
            'shift_item_id' => $this->shiftItemId,
            'type'          => 'mixtures',
            'kg'            => 5.0,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/weight-controls/{$wcId}", [
            'type' => 'mixtures',
            'kg'   => 8.75,
        ])->assertStatus(200)
          ->assertJsonPath('data.kg', 8.75);

        $this->tenant->run(fn () =>
            $this->assertDatabaseHas('shift_item_weight_controls', ['id' => $wcId, 'kg' => 8.75])
        );
    }

    public function test_can_delete_weight_control(): void
    {
        $wcId = $this->tenant->run(fn () => ShiftItemWeightControl::create([
            'shift_item_id' => $this->shiftItemId,
            'type'          => 'fruits',
            'kg'            => 3.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/weight-controls/{$wcId}")
            ->assertStatus(204);

        $this->tenant->run(fn () =>
            $this->assertDatabaseMissing('shift_item_weight_controls', ['id' => $wcId])
        );
    }

    public function test_shift_detail_includes_weight_controls(): void
    {
        $this->tenant->run(function () {
            ShiftItemWeightControl::create(['shift_item_id' => $this->shiftItemId, 'type' => 'fruits',   'kg' => 10.0]);
            ShiftItemWeightControl::create(['shift_item_id' => $this->shiftItemId, 'type' => 'mixtures', 'kg' => 20.5]);
        });

        $this->asWorker()->getJson("/api/shifts/{$this->shiftItemId}")
            ->assertStatus(200)
            ->assertJsonCount(2, 'data.weight_controls')
            ->assertJsonPath('data.weight_controls.0.type', 'fruits')
            ->assertJsonPath('data.weight_controls.0.kg', 10.0)
            ->assertJsonPath('data.weight_controls.1.type', 'mixtures')
            ->assertJsonPath('data.weight_controls.1.kg', 20.5);
    }
```

- [ ] **Step 3: Run the new tests**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter weight 2>&1 | tail -15
```

Expected: 5 tests, 5 passed.

- [ ] **Step 4: Run the full suite for regressions**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ 2>&1 | tail -8
```

Expected: all tests pass.

- [ ] **Step 5: Commit**

```bash
git add tests/Feature/Shifts/ShiftSubResourceTest.php
git commit -m "test: add weight control sub-resource tests"
```

---

## Task 7: Frontend

**Files:**
- Modify: `frontend/app/types/shifts.ts`
- Create: `frontend/app/composables/shifts/useShiftWeightControl.ts`
- Create: `frontend/app/components/shifts/WeightControlSection.vue`
- Modify: `frontend/app/pages/shifts/[id].vue`

### Step 1: Add types to `frontend/app/types/shifts.ts`

After the `ShiftItemStoredProduct` interface (before the `ShiftItem` interface), add:

```ts
export interface ShiftItemWeightControl {
  id: number
  shift_item_id: number
  type: 'fruits' | 'mixtures'
  kg: number
}
```

Inside the `ShiftItem` interface, after `stored_products?: ShiftItemStoredProduct[]` (line 84), add:

```ts
  weight_controls?: ShiftItemWeightControl[]
```

- [ ] **Step 2: Create `useShiftWeightControl.ts` composable**

Create `frontend/app/composables/shifts/useShiftWeightControl.ts`:

```ts
import type { Ref } from 'vue'
import type { ShiftItem, ShiftItemWeightControl } from '~/types/shifts'

export function useShiftWeightControl() {
  const shiftId   = inject<string>('shiftId')!
  const shiftItem = inject<Ref<ShiftItem | null>>('shiftItem')!
  const api       = useApi()

  const fruitsKg    = ref<number | null>(null)
  const mixturesKg  = ref<number | null>(null)
  const fruitsSaving   = ref(false)
  const mixturesSaving = ref(false)
  const fruitsError    = ref('')
  const mixturesError  = ref('')

  const deletingWcId = ref<number | null>(null)

  async function saveWeightControl(type: 'fruits' | 'mixtures') {
    const kg = type === 'fruits' ? fruitsKg.value : mixturesKg.value
    if (kg === null) return

    if (type === 'fruits') { fruitsSaving.value = true; fruitsError.value = '' }
    else                   { mixturesSaving.value = true; mixturesError.value = '' }

    try {
      const res = await api.post<{ data: ShiftItemWeightControl }>(`/api/shifts/${shiftId}/weight-controls`, { type, kg })
      shiftItem.value!.weight_controls = [...(shiftItem.value!.weight_controls ?? []), res.data]
      if (type === 'fruits') fruitsKg.value = null
      else                   mixturesKg.value = null
    } catch (e: any) {
      const msg = e.data?.message ?? 'Failed to save.'
      if (type === 'fruits') fruitsError.value = msg
      else                   mixturesError.value = msg
    } finally {
      if (type === 'fruits') fruitsSaving.value = false
      else                   mixturesSaving.value = false
    }
  }

  async function deleteWeightControl(wcId: number) {
    deletingWcId.value = wcId
    try {
      await api.delete(`/api/shifts/${shiftId}/weight-controls/${wcId}`)
      shiftItem.value!.weight_controls = (shiftItem.value!.weight_controls ?? []).filter(w => w.id !== wcId)
    } finally {
      deletingWcId.value = null
    }
  }

  const fruitsEntries   = computed(() => shiftItem.value?.weight_controls?.filter(w => w.type === 'fruits')   ?? [])
  const mixturesEntries = computed(() => shiftItem.value?.weight_controls?.filter(w => w.type === 'mixtures') ?? [])

  const fruitsTotal   = computed(() => fruitsEntries.value.reduce((s, w) => s + w.kg, 0))
  const mixturesTotal = computed(() => mixturesEntries.value.reduce((s, w) => s + w.kg, 0))

  return {
    fruitsKg, mixturesKg,
    fruitsSaving, mixturesSaving,
    fruitsError, mixturesError,
    deletingWcId,
    saveWeightControl, deleteWeightControl,
    fruitsEntries, mixturesEntries,
    fruitsTotal, mixturesTotal,
  }
}
```

- [ ] **Step 3: Create `WeightControlSection.vue` component**

Create `frontend/app/components/shifts/WeightControlSection.vue`:

```vue
<script setup lang="ts">
const {
  fruitsKg, mixturesKg,
  fruitsSaving, mixturesSaving,
  fruitsError, mixturesError,
  deletingWcId,
  saveWeightControl, deleteWeightControl,
  fruitsEntries, mixturesEntries,
  fruitsTotal, mixturesTotal,
} = useShiftWeightControl()
</script>

<template>
  <div class="grid grid-cols-2 gap-6">

    <!-- Fruits panel -->
    <div class="space-y-3">
      <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Weight Fruits</p>

      <div v-if="fruitsEntries.length" class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100">
        <div v-for="w in fruitsEntries" :key="w.id" class="flex items-center justify-between px-4 py-2.5">
          <span class="text-sm text-slate-800 font-mono">{{ w.kg.toFixed(3) }} kg</span>
          <button @click="deleteWeightControl(w.id)" :disabled="deletingWcId === w.id"
            class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50">
            {{ deletingWcId === w.id ? '…' : 'Delete' }}
          </button>
        </div>
      </div>
      <p v-else class="text-sm text-slate-400 text-center py-3">No entries yet.</p>

      <p v-if="fruitsEntries.length" class="text-xs text-slate-500 text-right">
        Total: <span class="font-medium text-slate-700">{{ fruitsTotal.toFixed(3) }} kg</span>
      </p>

      <div class="flex gap-2">
        <input v-model.number="fruitsKg" type="number" min="0.001" step="0.001" placeholder="kg"
          class="flex-1 px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        <button @click="saveWeightControl('fruits')" :disabled="fruitsSaving || fruitsKg === null"
          class="text-sm font-medium px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
          {{ fruitsSaving ? '…' : 'Add' }}
        </button>
      </div>
      <p v-if="fruitsError" class="text-xs text-red-600">{{ fruitsError }}</p>
    </div>

    <!-- Mixtures panel -->
    <div class="space-y-3">
      <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Weight Mixtures</p>

      <div v-if="mixturesEntries.length" class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100">
        <div v-for="w in mixturesEntries" :key="w.id" class="flex items-center justify-between px-4 py-2.5">
          <span class="text-sm text-slate-800 font-mono">{{ w.kg.toFixed(3) }} kg</span>
          <button @click="deleteWeightControl(w.id)" :disabled="deletingWcId === w.id"
            class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50">
            {{ deletingWcId === w.id ? '…' : 'Delete' }}
          </button>
        </div>
      </div>
      <p v-else class="text-sm text-slate-400 text-center py-3">No entries yet.</p>

      <p v-if="mixturesEntries.length" class="text-xs text-slate-500 text-right">
        Total: <span class="font-medium text-slate-700">{{ mixturesTotal.toFixed(3) }} kg</span>
      </p>

      <div class="flex gap-2">
        <input v-model.number="mixturesKg" type="number" min="0.001" step="0.001" placeholder="kg"
          class="flex-1 px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
        <button @click="saveWeightControl('mixtures')" :disabled="mixturesSaving || mixturesKg === null"
          class="text-sm font-medium px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
          {{ mixturesSaving ? '…' : 'Add' }}
        </button>
      </div>
      <p v-if="mixturesError" class="text-xs text-red-600">{{ mixturesError }}</p>
    </div>

  </div>
</template>
```

- [ ] **Step 4: Update `frontend/app/pages/shifts/[id].vue`**

**4a.** Replace the card counter (static `0 entries`) for weight control. Find:

```vue
            <p class="text-[10px] text-slate-300 mt-1">0 entries</p>
          </div>

          <!-- 7. Packaging -->
```

Replace the `0 entries` line with:

```vue
            <p class="text-[10px] text-slate-300 mt-1">{{ shiftItem.weight_controls?.length ?? 0 }} entries</p>
          </div>

          <!-- 7. Packaging -->
```

**4b.** Replace the weight control modal placeholder. Find:

```vue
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
```

Replace it with:

```vue
            <!-- WEIGHT CONTROL -->
            <template v-if="activeModal === 'weight_control'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Weight Control</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6">
                <ShiftsWeightControlSection />
              </div>
            </template>
```

- [ ] **Step 5: Commit**

```bash
cd /projects/clever-os-v2/frontend
git add app/types/shifts.ts \
        app/composables/shifts/useShiftWeightControl.ts \
        app/components/shifts/WeightControlSection.vue \
        app/pages/shifts/\[id\].vue
git commit -m "feat: add Weight Control modal to shift detail page"
```

---

## Self-Review

**1. Spec coverage:**
- ✅ Migration with `type` enum and `kg` decimal — Task 1
- ✅ Model with `$casts` and `shiftItem()` — Task 2
- ✅ `weightControls()` hasMany on `ShiftItem` — Task 2
- ✅ Resource casting `kg` to float — Task 3
- ✅ `weight_controls` in `ShiftItemResource` via `whenLoaded` — Task 3
- ✅ Eager loading in `loadedShiftItem` — Task 3
- ✅ Controller with store/update/destroy — Task 4
- ✅ Routes (3 endpoints) — Task 5
- ✅ Backend tests (5 tests) — Task 6
- ✅ TypeScript interfaces in `~/types/shifts` — Task 7 Step 1
- ✅ Composable with two independent panels — Task 7 Step 2
- ✅ Two-panel component (fruits / mixtures) with list, total, add form — Task 7 Step 3
- ✅ Page wiring + card counter — Task 7 Step 4

**2. Placeholder scan:** No TBDs or incomplete steps.

**3. Type consistency:** `ShiftItemWeightControl.type` is `'fruits' | 'mixtures'` in TypeScript and `in:fruits,mixtures` in Laravel validation. `kg` is `decimal:3` in model cast, `(float) $this->kg` in resource, `number` in TypeScript. Consistent throughout.
