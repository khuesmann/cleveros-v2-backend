# Warehouse Spacers

**Date:** 2026-06-08
**Status:** Approved

## Summary

Add the ability to define visual spacer gaps between rows and/or columns in the warehouse grid. Spacers represent physical separations in the warehouse (walkways, dividers) and appear in both the settings layout editor and the live warehouse overview.

## Behaviour

- A spacer is a narrow empty track inserted after a specific grid row index or grid column index.
- Any number of spacers can be placed after any row or column, independently.
- Spacers are per-warehouse and persist across sessions.
- Spacers do not affect slot numbering, slot assignment, or any warehouse item logic — they are purely visual.

## Interaction (Settings Editor)

- Spacer triggers are only visible/active when the layout is in edit mode.
- Between every pair of adjacent row labels and between every pair of adjacent column headers there is an invisible hit-area (~6 px).
- On hover the hit-area shows a faint blue-tinted highlight — no text, no icon.
- Clicking the hit-area toggles the spacer for that gap.
- An active spacer renders as a narrow strip (`0.5rem`) with a slightly darker background (`#e2e8f0`) to suggest a physical divide.
- Clicking an existing spacer strip removes it.
- Spacer state is part of the editor's local state (like `warehouseRows`, `gridRows`, etc.) and is saved together with the rest of the warehouse payload.

## Rendering (Both Pages)

- The CSS grid template is built dynamically. For each column index `ci` from `0` to `numCols-1`, if `spacer_cols` contains `ci`, a `0.5rem` track is appended after the `3.75rem` cell track.
- The same logic applies to rows via explicit row template (`grid-template-rows`).
- Each spacer track renders a div with `background: #e2e8f0` and no content.
- In the warehouse overview the spacer strip is always visible (not edit-mode-gated).

## Data Model

### Migration

Add a nullable JSON column `spacers` to the `warehouses` table:

```php
$table->json('spacers')->nullable();
```

Shape: `{ "rows": number[], "cols": number[] }` — zero-based grid indices after which a spacer gap is inserted. Absent or `null` means no spacers.

### Backend

- `Warehouse` model: add `spacers` to `$fillable` and `$casts` (`array`).
- `WarehouseResource`: expose `spacers` (returns `null` when unset).
- `WarehouseController@update` validation: `'warehouses.*.spacers' => 'nullable|array'` plus sub-rules for `rows` and `cols` arrays of integers.

### Frontend Types

```ts
interface Warehouse {
  // existing fields…
  spacers?: { rows: number[]; cols: number[] } | null
}
```

## Files Changed

| File | Change |
|------|--------|
| `database/migrations/tenant/XXXX_add_spacers_to_warehouses_table.php` | New migration |
| `app/Models/Warehouse.php` | Add `spacers` to fillable/casts |
| `app/Http/Resources/Settings/WarehouseResource.php` | Expose `spacers` |
| `app/Http/Controllers/Settings/WarehouseController.php` | Add validation for `spacers` |
| `frontend/app/pages/settings/warehouses.vue` | Hover-reveal spacer triggers, local state, build payload, render spacer tracks |
| `frontend/app/pages/warehouse/index.vue` | Read `spacers` from warehouse data, inject spacer tracks into CSS grid template |

## Out of Scope

- Spacers on the goods-in warehouse assignment modal (uses the same overview component — can be revisited later).
- Named spacers (e.g. "Walkway A") — plain visual gap is sufficient.
- Different spacer widths — one fixed width (`0.5rem`) for all spacers.
