# Warehouse Spacers Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Allow users to define visual spacer gaps between any grid row or column in the warehouse layout, reflecting physical divides (walkways, separators) in both the settings editor and the live warehouse overview.

**Architecture:** A nullable `spacers` JSON column on the `warehouses` table stores `{ rows: number[], cols: number[] }` — zero-based grid indices after which a gap is inserted. The frontend reads these indices to build a custom CSS grid template that includes `0.5rem` spacer tracks at the right positions. In the settings editor, invisible hit-areas between column headers and between rows reveal a faint blue tint on hover (edit-mode only) and toggle spacers on click.

**Tech Stack:** Laravel 12 (PHP), Nuxt 4 / Vue 3 (TypeScript), Tailwind CSS, CSS Grid

---

## Task 1: Backend — migration, model, resource, controller validation, test

**Files:**
- Create: `database/migrations/tenant/2026_06_09_000001_add_spacers_to_warehouses_table.php`
- Modify: `app/Models/Warehouse.php`
- Modify: `app/Http/Resources/Settings/WarehouseResource.php`
- Modify: `app/Http/Controllers/Settings/WarehouseController.php`
- Modify: `tests/Feature/Settings/WarehouseTest.php`

- [ ] **Step 1: Write the failing test**

Add a new test method to `tests/Feature/Settings/WarehouseTest.php`:

```php
public function test_can_save_and_retrieve_spacers(): void
{
    $response = $this->asManager()->postJson('/api/settings/warehouses/update', [
        'warehouses' => [
            [
                'id'          => null,
                'slug'        => 'spacer-wh',
                'name'        => 'Spacer WH',
                'sort_number' => 1,
                'is_external' => false,
                'location'    => null,
                'spacers'     => ['rows' => [1, 3], 'cols' => [2]],
                'rows'        => [],
            ],
        ],
    ]);

    $response->assertStatus(200)
        ->assertJsonPath('data.0.spacers.rows.0', 1)
        ->assertJsonPath('data.0.spacers.rows.1', 3)
        ->assertJsonPath('data.0.spacers.cols.0', 2);

    $this->tenant->run(function () {
        $this->assertDatabaseHas('warehouses', ['slug' => 'spacer-wh']);
        $wh = \App\Models\Warehouse::where('slug', 'spacer-wh')->first();
        $this->assertEquals(['rows' => [1, 3], 'cols' => [2]], $wh->spacers);
    });
}
```

- [ ] **Step 2: Run the test to confirm it fails**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Settings/WarehouseTest.php --filter test_can_save_and_retrieve_spacers
```

Expected: FAIL — column `spacers` does not exist.

- [ ] **Step 3: Create the migration**

Create `database/migrations/tenant/2026_06_09_000001_add_spacers_to_warehouses_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->json('spacers')->nullable()->after('location');
        });
    }

    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn('spacers');
        });
    }
};
```

- [ ] **Step 4: Update the Warehouse model**

Replace the contents of `app/Models/Warehouse.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $fillable = ['slug', 'name', 'sort_number', 'is_external', 'location', 'spacers'];

    protected $casts = ['is_external' => 'boolean', 'spacers' => 'array'];

    public function rows(): HasMany
    {
        return $this->hasMany(WarehouseRow::class)->orderBy('sort_number');
    }
}
```

- [ ] **Step 5: Update WarehouseResource to expose spacers**

Replace the contents of `app/Http/Resources/Settings/WarehouseResource.php`:

```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WarehouseResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'slug'        => $this->slug,
            'name'        => $this->name,
            'sort_number' => $this->sort_number,
            'is_external' => $this->is_external,
            'location'    => $this->location,
            'spacers'     => $this->spacers,
            'rows'        => WarehouseRowResource::collection($this->whenLoaded('rows')),
        ];
    }
}
```

- [ ] **Step 6: Add spacers validation to WarehouseController**

In `app/Http/Controllers/Settings/WarehouseController.php`, in the `update` method's `$request->validate([...])` array, add these rules after `'warehouses.*.location'`:

```php
'warehouses.*.spacers'           => 'nullable|array',
'warehouses.*.spacers.rows'      => 'nullable|array',
'warehouses.*.spacers.rows.*'    => 'integer|min:0',
'warehouses.*.spacers.cols'      => 'nullable|array',
'warehouses.*.spacers.cols.*'    => 'integer|min:0',
```

Then in the `$warehouse->fill([...])` call, add:

```php
'spacers' => $wData['spacers'] ?? null,
```

- [ ] **Step 7: Run the test again to confirm it passes**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Settings/WarehouseTest.php --filter test_can_save_and_retrieve_spacers
```

Expected: PASS.

- [ ] **Step 8: Run the full warehouse test suite**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Settings/WarehouseTest.php
```

Expected: all tests PASS.

- [ ] **Step 9: Commit**

```bash
git add database/migrations/tenant/2026_06_09_000001_add_spacers_to_warehouses_table.php \
        app/Models/Warehouse.php \
        app/Http/Resources/Settings/WarehouseResource.php \
        app/Http/Controllers/Settings/WarehouseController.php \
        tests/Feature/Settings/WarehouseTest.php
git commit -m "feat: add spacers JSON column to warehouses with API support"
```

---

## Task 2: Frontend settings — spacer state, types, load/save/revert

**Files:**
- Modify: `frontend/app/pages/settings/warehouses.vue` (script section only)

- [ ] **Step 1: Add `spacers` to the `Warehouse` interface**

In `warehouses.vue`, update the `Warehouse` interface at the top of `<script setup>`:

```ts
interface Warehouse {
  id: number | null; slug: string; name: string; sort_number: number
  is_external: boolean; location: string | null; rows: WRow[]
  spacers?: { rows: number[]; cols: number[] } | null
}
```

- [ ] **Step 2: Add spacer reactive state below the existing `rowColors` ref**

```ts
const spacerRowIndices = ref<number[]>([])
const spacerColIndices = ref<number[]>([])
const hoveredGap       = ref<string | null>(null)
```

- [ ] **Step 3: Add computed for the CSS grid column template**

Place this computed after `rowSlotCount`:

```ts
const gridColTemplate = computed(() => {
  const parts = ['1.5rem']
  for (let ci = 0; ci < gridCols.value; ci++) {
    parts.push('3.125rem')
    if (ci < gridCols.value - 1 && (gridEditing.value || spacerColIndices.value.includes(ci))) {
      parts.push('0.5rem')
    }
  }
  return parts.join(' ')
})
```

- [ ] **Step 4: Add spacer toggle functions**

Place these after `removeRow`:

```ts
function toggleRowSpacer(ri: number) {
  const i = spacerRowIndices.value.indexOf(ri)
  if (i === -1) spacerRowIndices.value = [...spacerRowIndices.value, ri].sort((a, b) => a - b)
  else spacerRowIndices.value = spacerRowIndices.value.filter(x => x !== ri)
}

function toggleColSpacer(ci: number) {
  const i = spacerColIndices.value.indexOf(ci)
  if (i === -1) spacerColIndices.value = [...spacerColIndices.value, ci].sort((a, b) => a - b)
  else spacerColIndices.value = spacerColIndices.value.filter(x => x !== ci)
}
```

- [ ] **Step 5: Trim out-of-bounds spacers when grid dimensions change**

The existing `watch([gridRows, gridCols], ...)` block (around line 82) currently only handles assignments and selection. Add two more lines at the end of the watch callback:

```ts
watch([gridRows, gridCols], ([r, c]) => {
  assignments.value = makeAssignments(r, c, assignments.value)
  for (const key of selection.value) {
    const [ri, ci] = key.split('-').map(Number)
    if (ri >= r || ci >= c) selection.value.delete(key)
  }
  spacerRowIndices.value = spacerRowIndices.value.filter(ri => ri < r - 1)
  spacerColIndices.value = spacerColIndices.value.filter(ci => ci < c - 1)
})
```

- [ ] **Step 6: Update `GridSnapshot` interface and `startGridEdit` / `revertGridEdit`**

Replace the `GridSnapshot` interface:

```ts
interface GridSnapshot {
  rows: number; cols: number
  assignments: (number | null)[][]
  warehouseRows: string[]; rowColors: string[]
  spacerRowIndices: number[]; spacerColIndices: number[]
}
```

In `startGridEdit`, add these two lines to the snapshot object:

```ts
gridSnapshot.value = {
  rows:             gridRows.value,
  cols:             gridCols.value,
  assignments:      assignments.value.map(r => [...r]),
  warehouseRows:    [...warehouseRows.value],
  rowColors:        [...rowColors.value],
  spacerRowIndices: [...spacerRowIndices.value],
  spacerColIndices: [...spacerColIndices.value],
}
```

In `revertGridEdit`, restore spacer state (add two lines after the existing restores):

```ts
spacerRowIndices.value = [...s.spacerRowIndices]
spacerColIndices.value = [...s.spacerColIndices]
```

- [ ] **Step 7: Load spacers in `selectWarehouse`**

In `selectWarehouse`, after the block that sets `assignments.value`, add:

```ts
spacerRowIndices.value = [...(w.spacers?.rows ?? [])]
spacerColIndices.value = [...(w.spacers?.cols ?? [])]
```

- [ ] **Step 8: Clear spacers in `startNew`**

In `startNew`, after `assignments.value = makeAssignments(6, 12)`, add:

```ts
spacerRowIndices.value = []
spacerColIndices.value = []
```

- [ ] **Step 9: Include spacers in `buildPayload`**

In `buildPayload`, add `spacers` to the returned object:

```ts
return {
  id:          existing?.id ?? null,
  slug:        form.name.toLowerCase().replace(/\s+/g, '-').replace(/[^a-z0-9-]/g, ''),
  name:        form.name,
  sort_number: existing?.sort_number ?? warehouses.value.length + 1,
  is_external: form.is_external,
  location:    form.location || null,
  spacers:     { rows: [...spacerRowIndices.value], cols: [...spacerColIndices.value] },
  rows,
}
```

- [ ] **Step 10: Commit**

```bash
git add frontend/app/pages/settings/warehouses.vue
git commit -m "feat: add spacer state management to warehouse settings"
```

---

## Task 3: Frontend settings — spacer UI in the grid template

**Files:**
- Modify: `frontend/app/pages/settings/warehouses.vue` (template section only)

The grid section starts at the `<div class="overflow-auto select-none"` wrapper. The changes below replace only the inner grid `<div>` and its children.

- [ ] **Step 1: Replace the grid container's column template binding**

Change:

```html
<div class="grid gap-0.5 w-fit" :style="`grid-template-columns: 1.5rem repeat(${gridCols}, 3.125rem)`">
```

To:

```html
<div class="grid gap-0.5 w-fit" :style="`grid-template-columns: ${gridColTemplate}`">
```

- [ ] **Step 2: Replace the column header loop**

Change:

```html
<div />
<div v-for="c in gridCols" :key="c"
  class="h-5 flex items-center justify-center text-xs text-slate-400 font-medium">
  {{ c }}
</div>
```

To:

```html
<div />
<template v-for="c in gridCols" :key="`ch-${c}`">
  <div class="h-5 flex items-center justify-center text-xs text-slate-400 font-medium">{{ c }}</div>
  <div
    v-if="c < gridCols && (gridEditing || spacerColIndices.includes(c - 1))"
    class="h-5 rounded-sm transition-colors"
    :class="gridEditing ? 'cursor-pointer' : ''"
    :style="{
      backgroundColor: spacerColIndices.includes(c - 1)
        ? '#e2e8f0'
        : hoveredGap === `col-${c - 1}` ? '#dbeafe' : 'transparent'
    }"
    @mouseenter="gridEditing && (hoveredGap = `col-${c - 1}`)"
    @mouseleave="gridEditing && (hoveredGap = null)"
    @click.stop="gridEditing && toggleColSpacer(c - 1)"
  />
</template>
```

- [ ] **Step 3: Replace the data row loop**

Change the existing `<template v-for="(_, ri) in gridRows" ...>` block from:

```html
<template v-for="(_, ri) in gridRows" :key="ri">
  <div class="flex items-center justify-center text-xs text-slate-400 font-medium">{{ ri + 1 }}</div>
  <div
    v-for="(__, ci) in gridCols" :key="ci"
    class="h-10 rounded-sm border border-slate-200 flex flex-col items-center justify-center transition-colors"
    :style="cellStyle(ri, ci)"
    @mousedown.prevent="startPaint(ri, ci)"
    @mouseover="applyPaint(ri, ci)"
  >
    <template v-if="cellLabels[ri]?.[ci]">
      <span class="text-xs font-semibold leading-none">{{ cellLabels[ri][ci]!.name }}</span>
      <span class="text-xs leading-none opacity-80 mt-0.5">{{ cellLabels[ri][ci]!.pos }}</span>
    </template>
  </div>
</template>
```

To:

```html
<template v-for="(_, ri) in gridRows" :key="ri">
  <div class="flex items-center justify-center text-xs text-slate-400 font-medium">{{ ri + 1 }}</div>
  <template v-for="(__, ci) in gridCols" :key="ci">
    <div
      class="h-10 rounded-sm border border-slate-200 flex flex-col items-center justify-center transition-colors"
      :style="cellStyle(ri, ci)"
      @mousedown.prevent="startPaint(ri, ci)"
      @mouseover="applyPaint(ri, ci)"
    >
      <template v-if="cellLabels[ri]?.[ci]">
        <span class="text-xs font-semibold leading-none">{{ cellLabels[ri][ci]!.name }}</span>
        <span class="text-xs leading-none opacity-80 mt-0.5">{{ cellLabels[ri][ci]!.pos }}</span>
      </template>
    </div>
    <div
      v-if="ci < gridCols - 1 && (gridEditing || spacerColIndices.includes(ci))"
      class="h-10 rounded-sm transition-colors"
      :style="{ backgroundColor: spacerColIndices.includes(ci) ? '#e2e8f0' : 'transparent' }"
    />
  </template>

  <!-- Row spacer trigger — full-width, placed after this row's cells -->
  <div
    v-if="ri < gridRows - 1 && (gridEditing || spacerRowIndices.includes(ri))"
    :style="{
      gridColumn: '1 / -1',
      height: '0.5rem',
      borderRadius: '2px',
      transition: 'background-color 150ms',
      cursor: gridEditing ? 'pointer' : 'default',
      backgroundColor: spacerRowIndices.includes(ri)
        ? '#e2e8f0'
        : hoveredGap === `row-${ri}` ? '#dbeafe' : 'transparent'
    }"
    @mouseenter="gridEditing && (hoveredGap = `row-${ri}`)"
    @mouseleave="gridEditing && (hoveredGap = null)"
    @click.stop="gridEditing && toggleRowSpacer(ri)"
  />
</template>
```

- [ ] **Step 4: Verify in the browser**

Start the Nuxt dev server if not running:
```bash
cd /projects/clever-os-v2/frontend && npm run dev
```

Open `http://localhost:3000/settings/warehouses`. Select a warehouse, click "Edit layout":
- Hovering between column headers should show a faint blue tint.
- Clicking a column gap should insert a visible `#e2e8f0` strip in that column across all rows.
- Clicking again should remove it.
- Hovering between rows should show a faint blue row highlight.
- Clicking a row gap should insert a full-width `#e2e8f0` strip.
- Saving and reloading should persist the spacers.
- Reverting should restore the pre-edit spacers.

- [ ] **Step 5: Commit**

```bash
git add frontend/app/pages/settings/warehouses.vue
git commit -m "feat: render spacer triggers and active spacers in warehouse settings grid"
```

---

## Task 4: Frontend overview — render spacers in warehouse grid

**Files:**
- Modify: `frontend/app/pages/warehouse/index.vue`

- [ ] **Step 1: Add `spacers` to the `Warehouse` interface**

At the top of `warehouse/index.vue`, the `Warehouse` interface currently ends with `rows: WRow[]`. Update it:

```ts
interface Warehouse {
  id: number; slug: string; name: string
  sort_number: number; is_external: boolean; location: string | null
  rows: WRow[]
  spacers?: { rows: number[]; cols: number[] } | null
}
```

- [ ] **Step 2: Expose spacers from `warehouseGrid` computed**

The `warehouseGrid` computed (around line 120) currently returns `{ grid, numRows, numCols }`. Change the return to:

```ts
return {
  grid,
  numRows,
  numCols,
  spacerRows: w.spacers?.rows ?? [] as number[],
  spacerCols: w.spacers?.cols ?? [] as number[],
}
```

- [ ] **Step 3: Add `gridColTemplate` computed in the overview**

Place this computed directly after `warehouseGrid`:

```ts
const gridColTemplate = computed(() => {
  if (!warehouseGrid.value) return ''
  const { numCols, spacerCols } = warehouseGrid.value
  const parts: string[] = []
  for (let ci = 0; ci < numCols; ci++) {
    parts.push('3.75rem')
    if (ci < numCols - 1 && spacerCols.includes(ci)) parts.push('0.5rem')
  }
  return parts.join(' ')
})
```

- [ ] **Step 4: Update the grid container binding**

Change:

```html
:style="`grid-template-columns: repeat(${warehouseGrid.numCols}, 3.75rem)`"
```

To:

```html
:style="`grid-template-columns: ${gridColTemplate}`"
```

- [ ] **Step 5: Insert column spacer divs in each data row**

Change the inner cell loop from:

```html
<div
  v-for="(cell, ci) in rowCells" :key="`c-${ci}`"
  class="h-10 rounded-sm border flex flex-col items-center justify-center relative overflow-hidden transition-colors"
  :style="slotCellStyle(cell)"
  @click="handleCellClick(cell)"
  @mouseenter="handleCellMouseEnter($event, cell)"
  @mouseleave="handleCellMouseLeave"
>
  <template v-if="cell?.slot">
    ...
  </template>
</div>
```

To:

```html
<template v-for="(cell, ci) in rowCells" :key="`c-${ci}`">
  <div
    class="h-10 rounded-sm border flex flex-col items-center justify-center relative overflow-hidden transition-colors"
    :style="slotCellStyle(cell)"
    @click="handleCellClick(cell)"
    @mouseenter="handleCellMouseEnter($event, cell)"
    @mouseleave="handleCellMouseLeave"
  >
    <template v-if="cell?.slot">
      <span
        v-if="cell.slot.items.some(i => i.reserved || i.blocked)"
        class="absolute top-0.5 right-0.5 flex gap-0.5"
      >
        <span v-if="cell.slot.items.some(i => i.reserved)" class="text-[9px] leading-none">📌</span>
        <span v-if="cell.slot.items.some(i => i.blocked)" class="text-[9px] leading-none">🔒</span>
      </span>
      <span
        class="text-xs font-semibold leading-none"
        :style="{ color: slotLabelColor(cell) }"
      >{{ parseSlotCode(cell.slot.code || cell.slot.name).name }}</span>
      <span
        class="text-xs leading-none opacity-80 mt-0.5"
        :style="{ color: slotLabelColor(cell) }"
      >{{ parseSlotCode(cell.slot.code || cell.slot.name).pos }}</span>
    </template>
  </div>
  <!-- Column spacer -->
  <div
    v-if="ci < warehouseGrid.numCols - 1 && warehouseGrid.spacerCols.includes(ci)"
    class="h-10 rounded-sm bg-slate-200"
  />
</template>
```

- [ ] **Step 6: Insert row spacer divs between grid rows**

Change the outer row loop from:

```html
<template v-for="(rowCells, ri) in warehouseGrid.grid" :key="`r-${ri}`">
  <!-- cells -->
</template>
```

To:

```html
<template v-for="(rowCells, ri) in warehouseGrid.grid" :key="`r-${ri}`">
  <!-- cells (template from step 5) -->

  <!-- Row spacer -->
  <div
    v-if="ri < warehouseGrid.numRows - 1 && warehouseGrid.spacerRows.includes(ri)"
    class="rounded-sm bg-slate-200"
    :style="{ gridColumn: '1 / -1', height: '0.5rem' }"
  />
</template>
```

- [ ] **Step 7: Verify in the browser**

Navigate to `http://localhost:3000/warehouse`. If the selected warehouse has spacers set via settings, the overview grid should show the same `#e2e8f0` gap strips. Verify with a warehouse that has no spacers — no change in appearance.

- [ ] **Step 8: Commit**

```bash
git add frontend/app/pages/warehouse/index.vue
git commit -m "feat: render warehouse spacers in overview grid"
```
