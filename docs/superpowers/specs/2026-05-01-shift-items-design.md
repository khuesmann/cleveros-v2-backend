# Shift Items — Frontend Design

**Date:** 2026-05-01
**Status:** Approved

## Overview

Build the shift detail page (`/shifts/[id]`) — the primary tablet interface production workers use to document everything they produce during a shift. The page shows a 6-column grid of section cards. Tapping a card opens a full-screen closeable modal for that section's CRUD. Sections are implemented one at a time in separate steps.

---

## Backend Changes

### 1. Recipe model — computed flags

Add three computed attributes to `app/Models/Recipe.php`. The `usage_type` string values in v2 match the old project's integer constants (confirm from seeder data, but assumed: `'ingredients'`, `'fill_fruits'`, `'brines'`):

```php
public function fillFruits(): HasMany
{
    return $this->hasMany(RecipeArticle::class, 'recipe_id')
        ->where('usage_type', 'fruit');
}

public function brines(): HasMany
{
    return $this->hasMany(RecipeArticle::class, 'recipe_id')
        ->where('usage_type', 'brine');
}

public function getHasFruitsAttribute(): bool
{
    return $this->relationLoaded('fillFruits')
        ? $this->fillFruits->isNotEmpty()
        : $this->fillFruits()->exists();
}

public function getHasBrinesAttribute(): bool
{
    return $this->relationLoaded('brines')
        ? $this->brines->isNotEmpty()
        : $this->brines()->exists();
}

public function getHasRecipeProductsAttribute(): bool
{
    return $this->relationLoaded('recipeProducts')
        ? $this->recipeProducts->isNotEmpty()
        : $this->recipeProducts()->exists();
}
```

### 2. ShiftItemResource — expose recipe flags

`app/Http/Resources/Shifts/ShiftItemResource.php` already exposes `order` via `OrderResource`. The `OrderResource` must include `product.recipe` with the three flags so the frontend can conditionally show/hide cards.

Add to `OrderResource`:
```php
'product' => $this->whenLoaded('product', fn () => [
    'id'             => $this->product->id,
    'name'           => $this->product->name,
    'product_number' => $this->product->product_number,
    'recipe'         => $this->product->recipe ? [
        'has_fruits'          => $this->product->recipe->has_fruits,
        'has_brines'          => $this->product->recipe->has_brines,
        'has_recipe_products' => $this->product->recipe->has_recipe_products,
    ] : null,
]),
```

Eager-load `product.recipe.recipeArticles` (needed to compute the flags without extra queries) in `ShiftItemController::loadedShiftItem`.

### 3. New backend controllers (per-section, future steps)

These sections need new controllers before their modals can be built. Documented here for completeness — each will be implemented as its own step:

| Section | Model/Table | Notes |
|---|---|---|
| Weight Control | `shift_item_weightings` | Migration exists |
| Rework | `shift_item_reworks` | Migration exists |
| HACCP | `shift_item_product_haccps` | Migration exists |
| Comment | `shift_item_documentation_comment_type_shift_item` | Migration exists |
| Stored Product | No model/migration | Needs migration too |
| Fotos | No model/migration | Needs file storage + migration |

Gas and Waste are **direct fields** on `shift_items` — edited via the existing `PATCH /api/shifts/{id}` endpoint.

---

## Page: `/shifts/[id]`

### Data fetched on load (parallel)

- `GET /api/shifts/{id}` — full shift with `order.product.recipe`, `shiftType`, `shiftState`, `mixtures.entries`, `fruits.entries`, `brines`, `packagings`, `employees`, `sfMixtures.entries`
- `GET /api/settings/employees?per_page=500`
- `GET /api/settings/work-steps?per_page=500`
- `GET /api/settings/article-names?per_page=500`
- `GET /api/settings/suppliers?per_page=500`
- `GET /api/settings/pallet-types?per_page=500`

### Header bar

```
← [back to /orders/{order_id}]   Shift #[charge]   [state badge]   [Advance button]   [Delete button]
```

- **State badge colours:** scheduled=slate, production=amber, prove=blue, completed=emerald
- **Advance button:** label shows next state name. Calls `POST /api/shifts/{id}/advance`. Disabled when state=completed.
- **Delete button:** inline confirm banner (shows backend error if advance state already passed scheduled).

### Section card grid

6-column grid. Each card shows:
- Icon (PNG from old project, served as static assets)
- Section title
- Sub-count or value (e.g. "3 assigned", "2 batches", "0.00 m³")

**Conditionally shown cards** (hidden when recipe flag is false):
- **Fruits** — hidden if `order.product.recipe.has_fruits === false`
- **Brines** — hidden if `order.product.recipe.has_brines === false`
- **Semi-Finished** — hidden if `order.product.recipe.has_recipe_products === false`

**Card order (original):**

| # | Section | Icon | Sub-count |
|---|---|---|---|
| 1 | Employees | employees.png | `employees.length` assigned |
| 2 | Mixtures | mixer-1.png | `mixtures.length` batches |
| 3 | Semi-Finished | 002-export_360.png | `sf_mixtures.length` batches |
| 4 | Fruits | pepper.png | `fruits.length` batches |
| 5 | Brines | oil.png | `brines.length` entries |
| 6 | Weight Control | weight.png | `weightings.length` entries |
| 7 | Packaging | open-box.png | `packagings.length` entries |
| 8 | Stored Product | shelf.png | `stored_products.length` entries |
| 9 | Gas | gas-pipe.png | `gas` m³ |
| 10 | Rework | reuse.png | `reworks.length` entries |
| 11 | Waste | trash.png | `waste_mixture` / `waste_fruits` kg |
| 12 | HACCP | 002-export_360.png | `haccps.length` entries |
| 13 | Comment | pencil-diagonal-filled-writing-tool.png | `comments.length` entries |
| 14 | Fotos | camera.png | `photos.length` photos |

### Section modal pattern

Tapping any card opens a **full-screen closeable modal** (fixed overlay, `z-50`, white background, scroll inside). Every section modal follows this structure:

```
┌─────────────────────────────────────────────────┐
│  [Section title]                          [✕]   │
│─────────────────────────────────────────────────│
│  List of existing entries                       │
│  (empty state if none)                          │
│─────────────────────────────────────────────────│
│  Add new entry form                             │
│  [Save button]                                  │
└─────────────────────────────────────────────────┘
```

- Closing the modal re-fetches only the relevant sub-resource and updates the card's sub-count.
- Editing an existing entry happens inline in the list row (edit icon → inline inputs → save).
- Delete shows a small inline confirm per row.

---

## Section Definitions

### Employees
**API:** `POST/PATCH/DELETE /api/shifts/{id}/employees/{employeeId}`

**Add form fields:**
- Employee (`employee_id`) — required, SearchableSelect from employees list
- Work step (`work_step_id`) — required, SearchableSelect from work_steps list
- Start time (`start_time`) — optional, time input
- End time (`end_time`) — optional, time input
- Break (`break_minutes`) — optional, integer input

**List columns:** Employee name, Work step, Start, End, Break, actions

### Mixtures
**API:** `POST/PATCH/DELETE /api/shifts/{id}/mixtures/{mixtureId}`

**Add form:** Amount (numeric) + ingredient entries table:
- Each entry: article name (SearchableSelect), supplier (SearchableSelect, clearable), planned amount per mixture (numeric)
- Rows can be added/removed inline

**List:** Each batch shows amount + expandable entries sub-table.

### Semi-Finished Mixtures
**API:** `POST/PATCH/DELETE /api/shifts/{id}/semi-finished-mixtures/{sfMixtureId}`

Same structure as Mixtures.

### Fruits
**API:** `POST/PATCH/DELETE /api/shifts/{id}/fruits/{fruitId}`

Same structure as Mixtures.

### Brines
**API:** `POST/PATCH/DELETE /api/shifts/{id}/brines/{brineId}`

**Add form:** Article name (SearchableSelect, required), Supplier (SearchableSelect, clearable)

**List columns:** Article name, Supplier, actions

### Packaging
**API:** `POST/PATCH/DELETE /api/shifts/{id}/packagings/{packagingId}`

**Add form:** Article name (SearchableSelect, required), Supplier (SearchableSelect, clearable), Article (SearchableSelect, clearable)

**List columns:** Article name, Supplier, Article, actions

### Gas
**API:** `PATCH /api/shifts/{id}` — updates `gas` field directly

**Modal:** Single numeric input (m³). Save calls PATCH on the shift.

### Waste
**API:** `PATCH /api/shifts/{id}` — updates `waste_mixture` and `waste_fruits` fields

**Modal:** Two numeric inputs side-by-side — Mixture waste (kg) + Fruit waste (kg). Save calls PATCH on the shift.

### Weight Control, Rework, HACCP, Comment, Stored Product, Fotos
Modals show a placeholder: *"This section will be available in a future update."* Cards still appear in the grid with 0 counts. Backend controllers will be added per-section in separate implementation steps.

---

## Static Assets

The PNG icons from the old project are copied to `frontend/public/img/shift-icons/`:

```
employees.png, mixer-1.png, 002-export_360.png, pepper.png, oil.png,
weight.png, open-box.png, shelf.png, gas-pipe.png, reuse.png,
trash.png, pencil-diagonal-filled-writing-tool.png, camera.png
```

Referenced in the Vue page as `/img/shift-icons/employees.png` etc.

---

## Shift State Reference

| Code | Label | Badge colour |
|---|---|---|
| scheduled | Scheduled | slate |
| production | In Production | amber |
| prove | Prove | blue |
| completed | Completed | emerald |
