# Batch Auto-Populate Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace manual article/product entry selection on mixture, fruit, and SF-mixture batch creation with automatic population from the shift item's recipe.

**Architecture:** Three backend controllers each drop their `entries` validation and `syncEntries` helper; on `store()` they load the shift item's recipe and create entries automatically. The shared `makeBatchState` factory in the frontend drops the entries form fields; modals show only an amount input.

**Tech Stack:** Laravel 12 (PHP), PHPUnit feature tests, Vue 3 / TypeScript (Nuxt 4)

---

### Task 1: Mixture controller — auto-populate from recipe

**Files:**
- Modify: `app/Http/Controllers/Shifts/ShiftItemMixtureController.php`
- Modify: `tests/Feature/Shifts/ShiftSubResourceTest.php`

- [ ] **Step 1: Add `$recipeId` property and import to test class**

In `tests/Feature/Shifts/ShiftSubResourceTest.php`, add the property after `private int $productId;`:

```php
private int $recipeId;
```

Add to the import block at the top:
```php
use App\Models\RecipeArticle;
use App\Models\RecipeProduct;
```

After `$this->productId = $product->id;` in `setUp()`, add:
```php
$this->recipeId = $recipe->id;
```

- [ ] **Step 2: Replace the three existing mixture tests with new ones**

Remove `test_can_create_mixture_with_entries`, `test_can_update_mixture_replaces_entries`, and `test_can_delete_mixture`. Replace them with:

```php
// --- Mixtures ---

public function test_can_create_mixture_auto_populates_entries_from_recipe(): void
{
    $this->tenant->run(function () {
        RecipeArticle::create([
            'recipe_id'            => $this->recipeId,
            'article_name_id'      => $this->articleNameId,
            'supplier_id'          => $this->supplierId,
            'usage_type'           => 'mixture',
            'sort_number'          => 0,
            'planned_amount_units' => 10.5,
        ]);
    });

    $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/mixtures", [
        'amount' => 50.0,
    ])->assertStatus(201)
      ->assertJsonPath('data.amount', 50.0)
      ->assertJsonCount(1, 'data.entries')
      ->assertJsonPath('data.entries.0.article_name_id', $this->articleNameId)
      ->assertJsonPath('data.entries.0.planned_amount_per_mixture', 10.5)
      ->assertJsonPath('data.entries.0.is_auto_generated', true);
}

public function test_can_create_mixture_with_no_recipe_articles(): void
{
    $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/mixtures", [
        'amount' => 50.0,
    ])->assertStatus(201)
      ->assertJsonPath('data.amount', 50.0)
      ->assertJsonCount(0, 'data.entries');
}

public function test_can_update_mixture_amount_only(): void
{
    $mixtureId = $this->tenant->run(fn () => ShiftItemMixture::create([
        'shift_item_id' => $this->shiftItemId,
        'amount'        => 10.0,
    ])->id);

    $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/mixtures/{$mixtureId}", [
        'amount' => 75.0,
    ])->assertStatus(200)
      ->assertJsonPath('data.amount', 75.0);
}

public function test_can_delete_mixture(): void
{
    $mixtureId = $this->tenant->run(fn () => ShiftItemMixture::create([
        'shift_item_id' => $this->shiftItemId,
        'amount'        => 10.0,
    ])->id);

    $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/mixtures/{$mixtureId}")
        ->assertStatus(204);
}
```

- [ ] **Step 3: Run the new tests to confirm they fail**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter=mixture --compact
```

Expected: failures on the create/update tests (controller still expects entries).

- [ ] **Step 4: Rewrite `ShiftItemMixtureController`**

Replace the entire file content of `app/Http/Controllers/Shifts/ShiftItemMixtureController.php`:

```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemMixture;
use App\Models\ShiftItemMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemMixtureController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $mixture = ShiftItemMixture::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);

        $shiftItem->load('order.product.recipe.recipeArticles');
        $recipeArticles = $shiftItem->order?->product?->recipe?->recipeArticles
            ->where('usage_type', 'mixture') ?? collect();

        foreach ($recipeArticles as $ra) {
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'      => $mixture->id,
                'article_name_id'            => $ra->article_name_id,
                'supplier_id'                => $ra->supplier_id,
                'planned_amount_per_mixture' => $ra->planned_amount_units,
                'is_auto_generated'          => true,
            ]);
        }

        return response()->json(['data' => new ShiftItemMixtureResource($mixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $shiftItemMixture->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $shiftItemMixture->user_id,
        ]);

        return response()->json(['data' => new ShiftItemMixtureResource($shiftItemMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);
        $shiftItemMixture->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] **Step 5: Run mixture tests and confirm they pass**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter=mixture --compact
```

Expected: 4 passed.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftItemMixtureController.php tests/Feature/Shifts/ShiftSubResourceTest.php
git commit -m "feat: auto-populate mixture entries from recipe on batch creation"
```

---

### Task 2: Fruit controller — auto-populate from recipe

**Files:**
- Modify: `app/Http/Controllers/Shifts/ShiftItemFruitController.php`
- Modify: `tests/Feature/Shifts/ShiftSubResourceTest.php`

- [ ] **Step 1: Replace the three existing fruit tests with new ones**

Remove `test_can_create_fruit_with_entries`, `test_can_update_fruit_replaces_entries`, and `test_can_delete_fruit`. Replace them with:

```php
// --- Fruits ---

public function test_can_create_fruit_auto_populates_entries_from_recipe(): void
{
    $this->tenant->run(function () {
        RecipeArticle::create([
            'recipe_id'            => $this->recipeId,
            'article_name_id'      => $this->articleNameId,
            'supplier_id'          => $this->supplierId,
            'usage_type'           => 'fruit',
            'sort_number'          => 0,
            'planned_amount_units' => 5.0,
        ]);
    });

    $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/fruits", [
        'amount' => 30.0,
    ])->assertStatus(201)
      ->assertJsonPath('data.amount', 30.0)
      ->assertJsonCount(1, 'data.entries')
      ->assertJsonPath('data.entries.0.article_name_id', $this->articleNameId)
      ->assertJsonPath('data.entries.0.planned_amount_per_mixture', 5.0);
}

public function test_can_create_fruit_with_no_recipe_articles(): void
{
    $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/fruits", [
        'amount' => 30.0,
    ])->assertStatus(201)
      ->assertJsonPath('data.amount', 30.0)
      ->assertJsonCount(0, 'data.entries');
}

public function test_can_update_fruit_amount_only(): void
{
    $fruitId = $this->tenant->run(fn () => ShiftItemFruit::create([
        'shift_item_id' => $this->shiftItemId,
        'amount'        => 10.0,
    ])->id);

    $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/fruits/{$fruitId}", [
        'amount' => 45.0,
    ])->assertStatus(200)
      ->assertJsonPath('data.amount', 45.0);
}

public function test_can_delete_fruit(): void
{
    $fruitId = $this->tenant->run(fn () => ShiftItemFruit::create([
        'shift_item_id' => $this->shiftItemId,
        'amount'        => 10.0,
    ])->id);

    $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/fruits/{$fruitId}")
        ->assertStatus(204);
}
```

- [ ] **Step 2: Run the new fruit tests to confirm they fail**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter=fruit --compact
```

Expected: failures on create/update tests.

- [ ] **Step 3: Rewrite `ShiftItemFruitController`**

Replace the entire file content of `app/Http/Controllers/Shifts/ShiftItemFruitController.php`:

```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemFruitResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemFruit;
use App\Models\ShiftItemFruitEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemFruitController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $fruit = ShiftItemFruit::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);

        $shiftItem->load('order.product.recipe.recipeArticles');
        $recipeArticles = $shiftItem->order?->product?->recipe?->recipeArticles
            ->where('usage_type', 'fruit') ?? collect();

        foreach ($recipeArticles as $ra) {
            ShiftItemFruitEntry::create([
                'shift_item_fruit_id'        => $fruit->id,
                'article_name_id'            => $ra->article_name_id,
                'supplier_id'                => $ra->supplier_id,
                'planned_amount_per_mixture' => $ra->planned_amount_units,
            ]);
        }

        return response()->json(['data' => new ShiftItemFruitResource($fruit->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $shiftItemFruit->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $shiftItemFruit->user_id,
        ]);

        return response()->json(['data' => new ShiftItemFruitResource($shiftItemFruit->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);
        $shiftItemFruit->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] **Step 4: Run fruit tests and confirm they pass**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter=fruit --compact
```

Expected: 4 passed.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftItemFruitController.php tests/Feature/Shifts/ShiftSubResourceTest.php
git commit -m "feat: auto-populate fruit entries from recipe on batch creation"
```

---

### Task 3: SF Mixture controller — auto-populate from recipe

**Files:**
- Modify: `app/Http/Controllers/Shifts/ShiftItemSemiFinishedProductMixtureController.php`
- Modify: `tests/Feature/Shifts/ShiftSubResourceTest.php`

- [ ] **Step 1: Replace the three existing SF mixture tests**

Remove `test_can_create_semi_finished_mixture`, `test_can_update_semi_finished_mixture`, and `test_can_delete_semi_finished_mixture`. Replace them with:

```php
// --- Semi-Finished Mixtures ---

public function test_can_create_semi_finished_mixture_auto_populates_from_recipe(): void
{
    $this->tenant->run(function () {
        RecipeProduct::create([
            'recipe_id'            => $this->recipeId,
            'product_id'           => $this->productId,
            'planned_amount_units' => 40.0,
        ]);
    });

    $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures", [
        'amount' => 40.0,
    ])->assertStatus(201)
      ->assertJsonPath('data.amount', 40.0)
      ->assertJsonCount(1, 'data.entries')
      ->assertJsonPath('data.entries.0.product_id', $this->productId)
      ->assertJsonPath('data.entries.0.amount', 40.0);
}

public function test_can_create_semi_finished_mixture_with_no_recipe_products(): void
{
    $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures", [
        'amount' => 40.0,
    ])->assertStatus(201)
      ->assertJsonPath('data.amount', 40.0)
      ->assertJsonCount(0, 'data.entries');
}

public function test_can_update_semi_finished_mixture_amount_only(): void
{
    $sfId = $this->tenant->run(fn () => ShiftItemSemiFinishedProductMixture::create([
        'shift_item_id' => $this->shiftItemId,
        'amount'        => 20.0,
    ])->id);

    $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures/{$sfId}", [
        'amount' => 35.0,
    ])->assertStatus(200)
      ->assertJsonPath('data.amount', 35.0);
}

public function test_can_delete_semi_finished_mixture(): void
{
    $sfId = $this->tenant->run(fn () => ShiftItemSemiFinishedProductMixture::create([
        'shift_item_id' => $this->shiftItemId,
        'amount'        => 10.0,
    ])->id);

    $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures/{$sfId}")
        ->assertStatus(204);
}
```

- [ ] **Step 2: Run SF mixture tests to confirm they fail**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter=semi_finished --compact
```

Expected: failures on create/update tests.

- [ ] **Step 3: Rewrite `ShiftItemSemiFinishedProductMixtureController`**

Replace the entire file content of `app/Http/Controllers/Shifts/ShiftItemSemiFinishedProductMixtureController.php`:

```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemSemiFinishedProductMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemSemiFinishedProductMixture;
use App\Models\ShiftItemSemiFinishedProductMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemSemiFinishedProductMixtureController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $sfMixture = ShiftItemSemiFinishedProductMixture::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);

        $shiftItem->load('order.product.recipe.recipeProducts');
        $recipeProducts = $shiftItem->order?->product?->recipe?->recipeProducts ?? collect();

        foreach ($recipeProducts as $rp) {
            ShiftItemSemiFinishedProductMixtureEntry::create([
                'shift_item_semi_finished_product_mixture_id' => $sfMixture->id,
                'product_id' => $rp->product_id,
                'amount'     => $rp->planned_amount_units,
            ]);
        }

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($sfMixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $sfMixture): JsonResponse
    {
        abort_if($sfMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'  => 'required|numeric|min:0',
            'user_id' => 'nullable|integer|exists:users,id',
        ]);

        $sfMixture->update([
            'amount'  => $validated['amount'],
            'user_id' => array_key_exists('user_id', $validated) ? $validated['user_id'] : $sfMixture->user_id,
        ]);

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($sfMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $sfMixture): JsonResponse
    {
        abort_if($sfMixture->shift_item_id !== $shiftItem->id, 404);
        $sfMixture->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] **Step 4: Run SF mixture tests and confirm they pass**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter=semi_finished --compact
```

Expected: 4 passed.

- [ ] **Step 5: Run the full test suite to confirm nothing is broken**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --compact
```

Expected: 18 passed (same count as before, just different test names).

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftItemSemiFinishedProductMixtureController.php tests/Feature/Shifts/ShiftSubResourceTest.php
git commit -m "feat: auto-populate SF mixture entries from recipe on batch creation"
```

---

### Task 4: Frontend — remove manual entry forms from batch modals

**Files:**
- Modify: `frontend/app/pages/shifts/[id].vue`

- [ ] **Step 1: Simplify `makeBatchState` factory (lines 254–306)**

Replace the entire `makeBatchState` function:

```typescript
function makeBatchState(apiSuffix: string, itemKey: keyof ShiftItem) {
  const form = reactive({
    amount: null as number | null,
  })
  const saving = ref(false)
  const error  = ref('')

  function reset() { form.amount = null; error.value = '' }

  async function save() {
    saving.value = true
    error.value  = ''
    try {
      const res = await api.post<{ data: ShiftItemMixture }>(`/api/shifts/${id}/${apiSuffix}`, {
        amount: form.amount ?? 0,
      })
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

  return { form, saving, error, reset, save, deletingId, deleteBatch }
}
```

- [ ] **Step 2: Strip entry form from the Mixtures modal "Add batch" section (lines 791–812)**

Replace:
```html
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
```

With: *(nothing — delete the block entirely)*

- [ ] **Step 3: Update the Mixtures save button disabled condition (line 814)**

Replace:
```html
                  <button @click="mixtureState.save()" :disabled="mixtureState.saving.value || !mixtureState.form.amount || !mixtureState.form.entries.length"
```

With:
```html
                  <button @click="mixtureState.save()" :disabled="mixtureState.saving.value || !mixtureState.form.amount"
```

- [ ] **Step 4: Strip entry form from the SF Mixtures modal "Add batch" section (lines 864–885)**

Replace:
```html
                  <div>
                    <div class="flex items-center justify-between mb-2">
                      <p class="text-xs font-medium text-slate-600">Entries</p>
                      <button @click="sfMixState.addEntry()" class="text-xs text-blue-600 hover:text-blue-700">+ Add entry</button>
                    </div>
                    <div v-if="sfMixState.form.entries.length" class="space-y-2">
                      <div v-for="(entry, i) in sfMixState.form.entries" :key="i" class="flex gap-2 items-center">
                        <div class="flex-1">
                          <SearchableSelect v-model="entry.article_name_id" :options="articleNames" placeholder="Article name…" />
                        </div>
                        <div class="flex-1">
                          <SearchableSelect v-model="entry.supplier_id" :options="suppliers" placeholder="Supplier…" :clearable="true" />
                        </div>
                        <input v-model.number="entry.planned_amount_per_mixture" type="number" min="0" step="0.001" placeholder="Amount"
                          class="w-28 px-2 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                        <button @click="sfMixState.removeEntry(i)" class="text-slate-400 hover:text-red-500">
                          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                      </div>
                    </div>
                    <p v-else class="text-xs text-slate-400">No entries yet. Click "Add entry" to start.</p>
                  </div>
```

With: *(nothing — delete the block entirely)*

- [ ] **Step 5: Update the SF Mixtures save button disabled condition (line 887)**

Replace:
```html
                  <button @click="sfMixState.save()" :disabled="sfMixState.saving.value || !sfMixState.form.amount || !sfMixState.form.entries.length"
```

With:
```html
                  <button @click="sfMixState.save()" :disabled="sfMixState.saving.value || !sfMixState.form.amount"
```

- [ ] **Step 6: Strip entry form from the Fruits modal "Add batch" section (lines 937–958)**

Replace:
```html
                  <div>
                    <div class="flex items-center justify-between mb-2">
                      <p class="text-xs font-medium text-slate-600">Entries</p>
                      <button @click="fruitState.addEntry()" class="text-xs text-blue-600 hover:text-blue-700">+ Add entry</button>
                    </div>
                    <div v-if="fruitState.form.entries.length" class="space-y-2">
                      <div v-for="(entry, i) in fruitState.form.entries" :key="i" class="flex gap-2 items-center">
                        <div class="flex-1">
                          <SearchableSelect v-model="entry.article_name_id" :options="articleNames" placeholder="Article name…" />
                        </div>
                        <div class="flex-1">
                          <SearchableSelect v-model="entry.supplier_id" :options="suppliers" placeholder="Supplier…" :clearable="true" />
                        </div>
                        <input v-model.number="entry.planned_amount_per_mixture" type="number" min="0" step="0.001" placeholder="Amount"
                          class="w-28 px-2 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                        <button @click="fruitState.removeEntry(i)" class="text-slate-400 hover:text-red-500">
                          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                      </div>
                    </div>
                    <p v-else class="text-xs text-slate-400">No entries yet. Click "Add entry" to start.</p>
                  </div>
```

With: *(nothing — delete the block entirely)*

- [ ] **Step 7: Update the Fruits save button disabled condition (line 960)**

Replace:
```html
                  <button @click="fruitState.save()" :disabled="fruitState.saving.value || !fruitState.form.amount || !fruitState.form.entries.length"
```

With:
```html
                  <button @click="fruitState.save()" :disabled="fruitState.saving.value || !fruitState.form.amount"
```

- [ ] **Step 8: Commit**

```bash
git add frontend/app/pages/shifts/[id].vue
git commit -m "feat: remove manual entry selection from batch creation modals"
```
