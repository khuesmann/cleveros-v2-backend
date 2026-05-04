# Stored Product — Shift Detail Feature Design

**Date:** 2026-05-04  
**Status:** Approved

---

## Overview

Adds a "Stored Product" feature to the shift detail page. After production, operators record how the output was palletised and then assign each pallet to a warehouse slot using the existing visual warehouse grid. A shift can have multiple stored product entries (e.g. two separate palletisation runs).

---

## User Flow

1. Operator clicks the **Stored Product** card on the shift detail page.
2. A modal opens showing existing stored product entries and an add form.
3. Operator fills in: units produced, kg per unit, products per pallet, number of pallets, pallet type.
4. Saves → record created, appears in the list with an **"Assign warehouse →"** button.
5. Clicking that button navigates to `/warehouse?assign={storedProductId}&type=ShiftItemStoredProduct`.
6. The existing warehouse grid is shown with a sidebar showing one row (the stored product entry) with a `0/{pallets} slots` counter.
7. Operator clicks one grid slot per pallet until all are assigned.
8. On confirm → navigates back to `/shifts/{shiftItemId}`.
9. The modal entry now shows a green **"Warehoused ✓"** badge instead of the assign button.

---

## Data Model

### New table: `shift_item_stored_products`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | |
| `shift_item_id` | FK → shift_items | required |
| `units` | integer | total units produced |
| `kg_per_unit` | decimal(8,3) | weight per unit in kg |
| `products_per_pallet` | integer | units per pallet |
| `pallets` | integer | number of pallets |
| `pallet_type_id` | FK → pallet_types | required |
| `created_at` / `updated_at` | timestamps | |

### Slot assignments

Uses the existing polymorphic `WarehouseItem` model:
- `item_type = App\Models\ShiftItemStoredProduct`
- `item_id = {storedProduct.id}`
- One `WarehouseItem` record per pallet, each pointing to a distinct `WarehouseSlot`
- No new pivot table required

### Computed attribute

`warehoused` (bool) — `true` when `warehouseItems()->count() === pallets`.

---

## Backend

### Model: `ShiftItemStoredProduct`

- `belongsTo` ShiftItem
- `belongsTo` PalletType
- `morphMany` WarehouseItem (as `item`)
- `$appends = ['warehoused']`
- Fillable: `shift_item_id`, `units`, `kg_per_unit`, `products_per_pallet`, `pallets`, `pallet_type_id`

### Relationship on `ShiftItem`

```php
public function storedProducts(): HasMany
{
    return $this->hasMany(ShiftItemStoredProduct::class);
}
```

### Routes — added to `routes/shifts.php`

```
POST   /api/shifts/{shiftItem}/stored-products
PATCH  /api/shifts/{shiftItem}/stored-products/{storedProduct}
DELETE /api/shifts/{shiftItem}/stored-products/{storedProduct}
POST   /api/shifts/{shiftItem}/stored-products/{storedProduct}/assign-slots
GET    /api/shifts/stored-products/{storedProduct}   ← shallow read for warehouse page
```

The shallow `GET` route must be registered **before** the nested resource routes to avoid route conflicts.

### Controller: `ShiftItemStoredProductController`

**`store`**
- Validates: `units` (integer, min 1), `kg_per_unit` (numeric, min 0.001), `products_per_pallet` (integer, min 1), `pallets` (integer, min 1), `pallet_type_id` (exists)
- Creates record, returns `ShiftItemStoredProductResource`

**`update`**
- Same validation as store
- Blocked (422) if `warehoused === true`

**`destroy`**
- Deletes linked `WarehouseItem` records first, then the record itself
- Blocked (422) if `warehoused === true`

**`assignSlots`**
- Validates: `slots` (array, required), each item exists in `warehouse_slots`
- Rejects (422) if `count(slots) !== storedProduct->pallets`
- Rejects (422) if already warehoused
- Wraps in `DB::transaction`: deletes existing WarehouseItems, creates one per slot
- Returns updated resource

### Resource: `ShiftItemStoredProductResource`

Returns: `id`, `shift_item_id`, `units`, `kg_per_unit`, `products_per_pallet`, `pallets`, `pallet_type` (name string), `warehoused` (bool), `warehouse_slots` (array of assigned slot codes).

### `ShiftItemResource` update

Eager-loads `storedProducts.warehouseItems.warehouseSlot` so the shift detail page receives full state in one request.

---

## Frontend — Shift Detail Modal

**File:** `frontend/app/pages/shifts/[id].vue`

### Lookup data

`pallet_types` added to the existing `onMounted` `Promise.all`:
```ts
api.get<{ data: PalletType[] }>('/api/settings/pallet-types?per_page=500')
```

### Modal structure

- **List** of existing stored product entries:
  - Shows: units, kg/unit, products/pallet, pallets, pallet type
  - **"Assign warehouse →"** button if `!entry.warehoused`
  - **"Warehoused ✓"** green badge if `entry.warehoused`
  - Delete button (disabled when warehoused)
- **Add form** with five fields:
  - `units` — number input
  - `kg_per_unit` — decimal input
  - `products_per_pallet` — number input
  - `pallets` — number input
  - `pallet_type_id` — `SearchableSelect`
- Saving POSTs to `/api/shifts/{id}/stored-products`, pushes result into `shiftItem.value.stored_products`
- "Assign warehouse →" navigates to `/warehouse?assign={storedProductId}&type=ShiftItemStoredProduct`

### Card counter

The Stored Product card on the grid shows `shiftItem.stored_products?.length ?? 0` entries.

---

## Frontend — Warehouse Page Extension

**File:** `frontend/app/pages/warehouse/index.vue`

### Fetch

When `type === 'ShiftItemStoredProduct'`:
```ts
GET /api/shifts/stored-products/{id}
```
Response includes: `id`, `shift_item_id`, `pallets`, `pallet_type`, plus the shift's product name for display.

### Sidebar

- Single row: product name + pallet type
- Counter: `0/{pallets} slots`
- Auto-advances/completes once all pallets assigned

### Slot calculation

`slotsNeeded = pallets` (1 pallet : 1 slot, no division)

### Submit

```
POST /api/shifts/{shiftItemId}/stored-products/{id}/assign-slots
Body: { slots: [warehouseSlotId, ...] }
```

### Redirect

On success → `navigateTo('/shifts/{shiftItemId}')` using `shift_item_id` from the response.

---

## Error Handling

- Editing/deleting a warehoused entry returns 422 with a user-facing message
- `assignSlots` rejects if slot count doesn't match pallet count (422)
- If the warehouse page fetch fails, redirect back to the shift detail page with an error toast

---

## Out of Scope

- Partial warehouse assignment (all pallets must be assigned in one go)
- Editing slot assignments after warehousing
- Weight/unit recalculation based on recipe
