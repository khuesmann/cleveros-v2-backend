# Warehouse Expiry Page — Design Spec

**Date:** 2026-06-10

## Overview

A dedicated page in the warehouse module that lists all warehoused items whose best-by date (MHD) is about to expire or has already expired. The user controls the look-ahead window; the value persists across sessions.

---

## Backend

### Route

`GET /api/warehouse/expiry?days=N` (default: `days=30`)

Registered in a new `routes/warehouse.php` file, included in `routes/api.php` alongside the existing domain route files.

### Controller

`App\Http\Controllers\Warehouse\WarehouseExpiryController`

Queries `WarehouseItem` with morphed relations loaded:
- `GoodsInArticle` → `article.articleName`
- `ShiftItem` (via `OrderProduct`)

Filters to items where `mhd` is not null, then splits by date:
- **expired** — `mhd < today`
- **expiring** — `today <= mhd <= today + N days`

Items without an `mhd` are excluded entirely.

### Response shape

```json
{
  "expired":  [ { ...item... } ],
  "expiring": [ ...item... ]
}
```

Each item object:

| Field | Source |
|---|---|
| `id` | `warehouse_items.id` |
| `article_name` | `item->article->articleName->name` |
| `article_number` | `item->article->article_number` |
| `lot_number` | `item->lot_number` |
| `mhd` | `item->mhd` (ISO date string) |
| `amount` | `warehouse_items.amount` |
| `weight_unit` | `item->article->weight_unit` |
| `amount_of_units` | `item->amount_of_units` |
| `slot_code` | `slot->code` |
| `slot_name` | `slot->name` |
| `warehouse_name` | resolved via slot → column → row → warehouse |
| `goods_in_id` | `item->goods_in_id` (nullable) |
| `order_id` | `item->shiftItem->order_id` (nullable) |
| `shift_item_id` | `item->shift_item_id` (nullable) |
| `reserved` | `warehouse_items.reserved > 0` |
| `blocked` | `warehouse_items.blocked > 0` |

---

## Frontend

### Shared component extraction

`WarehouseSlotItemsModal.vue` — extracted from the inline modal in `warehouse/index.vue`. Accepts a `slot` prop (`{ code: string; name: string; items: SlotItem[] } | null`) and emits `close`. Both the overview and expiry pages use this component.

### Sidebar

`WarehouseSidebar.vue` gets a second nav entry: **Expiry** → `/warehouse/expiry`.

### Expiry page

`frontend/app/pages/warehouse/expiry.vue`

**State:**
- `days` — number, read/written to `localStorage` key `warehouse_expiry_days`, default `30`.
- Fetched via `GET /api/warehouse/expiry?days={days}` using `useAsyncData`, re-triggered when `days` changes (watch + refresh).

**Layout:**
1. Page header with a number input ("Show items expiring within ___ days").
2. **Expiring soon** section — table of items from the `expiring` bucket, sorted by `mhd` ascending.
3. **Already expired** section — table of items from the `expired` bucket, sorted by `mhd` ascending (oldest first).

**Table columns:** Article · Lot · MHD · Quantity · Slot · Source link (Goods In / Order / Shift)

Clicking a row opens `WarehouseSlotItemsModal` populated with that item's slot info. The modal items array is constructed from the single clicked item to match the existing `SlotItem` interface.

**Empty states:** each section shows a brief message when its list is empty.

---

## Files changed

| Action | Path |
|---|---|
| Create | `routes/warehouse.php` |
| Edit | `routes/api.php` — include `warehouse.php` |
| Create | `app/Http/Controllers/Warehouse/WarehouseExpiryController.php` |
| Extract | `frontend/app/components/WarehouseSlotItemsModal.vue` |
| Edit | `frontend/app/pages/warehouse/index.vue` — use extracted modal |
| Create | `frontend/app/pages/warehouse/expiry.vue` |
| Edit | `frontend/app/components/WarehouseSidebar.vue` — add Expiry nav entry |
