# Weight Control Design

## Goal

Allow operators to record multiple weight measurements (in kg) per shift — separately for fruits and mixtures. Measurements are added and deleted individually within a modal on the shift detail page.

## Data Model

New tenant migration creates `shift_item_weight_controls`:

| column | type | notes |
|---|---|---|
| `id` | bigint PK | auto-increment |
| `shift_item_id` | bigint FK | references `shift_items.id`, cascades on delete |
| `type` | enum `fruits`, `mixtures` | discriminates which sub-form the entry belongs to |
| `kg` | decimal(8,3) | min 0.001 |
| `created_at` / `updated_at` | timestamps | |

`ShiftItem` gains a `weightControls()` hasMany relationship. `ShiftItemController::loadedShiftItem()` is extended to eager-load `weightControls`. `ShiftItemResource` includes `weight_controls` when loaded.

## Backend

### Model

`ShiftItemWeightControl` with:
- `$fillable`: `shift_item_id`, `type`, `kg`
- `$casts`: `kg` → `decimal:3`

### Controller

`ShiftItemWeightControlController` with three methods:

- **`store(Request $request, ShiftItem $shiftItem)`** — validates `type` (required, in: `fruits,mixtures`) and `kg` (required, numeric, min:0.001), creates the record, returns 201 with resource.
- **`update(Request $request, ShiftItem $shiftItem, ShiftItemWeightControl $weightControl)`** — `abort_if` ownership check, validates same rules, returns 200 with resource.
- **`destroy(ShiftItem $shiftItem, ShiftItemWeightControl $weightControl)`** — `abort_if` ownership check, deletes, returns 204. No lock — weight entries can always be edited/deleted.

### Resource

`ShiftItemWeightControlResource` returns: `id`, `shift_item_id`, `type`, `kg` (cast to float).

### Routes

Three routes added to `routes/shifts.php` under the existing `auth:sanctum` + `role:manager,admin,pro` middleware group:

```
POST   /{shiftItem}/weight-controls
PATCH  /{shiftItem}/weight-controls/{weightControl}
DELETE /{shiftItem}/weight-controls/{weightControl}
```

## Frontend

**File:** `frontend/app/pages/shifts/[id].vue`

### Types

```ts
interface ShiftItemWeightControl {
  id: number
  shift_item_id: number
  type: 'fruits' | 'mixtures'
  kg: number
}
```

`ShiftItem` gains `weight_controls?: ShiftItemWeightControl[]`.

### State & functions

Two independent inline forms — one per type — each with:
- `fruitsKg` / `mixturesKg` ref (number | null) for the input value
- `fruitsSaving` / `mixturesSaving` ref (boolean)
- `fruitsError` / `mixturesError` ref (string)
- `deletingWcId` ref (number | null) shared across both panels
- `saveWeightControl(type)` — POSTs to `/api/shifts/${id}/weight-controls`, appends result to `shiftItem.weight_controls`
- `deleteWeightControl(wcId)` — DELETEs, filters from `shiftItem.weight_controls`

### Modal layout

Two-panel grid (responsive: stacked on mobile, side-by-side on wider screens). Each panel:

1. List of existing entries for that type — each row shows `kg` value and a delete button (disabled while `deletingWcId === entry.id`)
2. Running total line: `Total: X.XXX kg`
3. "No entries yet." empty state
4. Number input (min 0.001, step 0.001) + "Add" button (disabled while saving or input is null/empty)
5. Inline error display per panel

Card counter on the icon grid shows `shiftItem.weight_controls?.length ?? 0` entries.
