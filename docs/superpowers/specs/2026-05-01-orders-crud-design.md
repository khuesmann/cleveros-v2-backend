# Orders CRUD + Pagination Fix — Frontend Design

**Date:** 2026-05-01
**Status:** Approved

## Overview

Build the Orders frontend module (list + detail page) and fix missing pagination on the goods-out list. The Orders backend is fully implemented (CRUD + confirm toggle). Two small backend changes are needed: add `withCount('shiftItems')` to the orders index, and expose `current_order_state` labels on the frontend.

---

## Backend Changes

### OrderController::index
Add `withCount('shiftItems')` and `palletType` to the eager load:

```php
Order::with(['product', 'productionLine', 'palletType'])
    ->withCount('shiftItems')
    ->orderBy('sort_number')
    ->paginate(25)
```

This exposes `shift_items_count` in the index response so the list can display shift count without loading full relations.

### GoodsOutController::index
No change needed — already returns paginated response. Frontend just needs to read `meta.total`.

---

## Pagination Pattern (goods-out + orders)

Both list pages get the same pagination treatment:

- `currentPage` ref (default 1), `pageSize` ref (default 25), `total` ref (default 0)
- Initial `useAsyncData` fetches page 1, reads `meta.total` from Laravel paginated response
- `watch([currentPage, pageSize])` re-fetches the list only (dropdown data loads once)
- `AppPagination` component below the table, bound to `currentPage`, `pageSize`, `total`
- Client-side search filters the current page's loaded records only

---

## Pages

### Goods-out index fix (`/goods-out`)

Existing page gets pagination added. No structural changes — just:
1. Track `currentPage`, `pageSize`, `total`
2. Fetch uses `?page=${currentPage}&per_page=${pageSize}`
3. `AppPagination` added below table

---

### Orders index — `/orders`

Replaces the current "coming soon" placeholder.

**Data fetched on load (parallel):**
- `GET /api/orders?page=1&per_page=25` — paginated, includes `product`, `productionLine`, `palletType`, `shift_items_count`
- `GET /api/settings/products?per_page=500`
- `GET /api/settings/production-lines?per_page=500`
- `GET /api/settings/pallet-types?per_page=500`

**Toolbar:** search input + "New order" button (opens create panel).

**Table columns — all client-side sortable (▲▼):**

| Column | Source |
|---|---|
| Order number | `order_number` |
| Product no. | `product.product_number` |
| Name | `product.name` |
| Planned qty | `planned_quantity_units` units / `planned_quantity_kg` kg |
| Created | `created_at` (date part) |
| Collection date | `completion_date` |
| Shifts | `shift_items_count` |
| Planning | `confirmed` badge — "Confirmed" (emerald) / "Open" (slate) |

Row click → navigate to `/orders/{id}`.

**Client-side sorting:** `sortKey` + `sortDir` refs. Clicking a column header sets the sort key and toggles direction. The `filtered` computed sorts the page's loaded records before rendering.

**Create slide-over panel:**
- Order number — required, text input
- Product (`product_id`) — required, SearchableSelect
- Production line (`production_line_id`) — optional, SearchableSelect (clearable)
- Pallet type (`pallet_type_id`) — optional, SearchableSelect (clearable)
- Planned qty units + kg — optional, side-by-side numeric inputs
- Collection date (`completion_date`) — optional, date input
- Customer order number — optional, text input
- Sort number — optional, integer input

On save → `POST /api/orders` → navigate to `/orders/{id}`.

---

### Orders detail — `/orders/[id]`

**Data fetched on load (parallel):**
- `GET /api/orders/{id}` — full order with `product`, `productionLine`, `palletType`, `shiftItems`
- `GET /api/settings/production-lines?per_page=500`
- `GET /api/settings/pallet-types?per_page=500`

**Header bar:**
- Back arrow → `/orders`
- Title: "Order #`order_number`"
- State badge (`current_order_state`): 1=Planned (blue), 2=In Production (amber), 3=Completed (emerald), 4=Edited (orange)
- Planning toggle button: "Confirm planning" when `confirmed=false`, "Unconfirm planning" when `confirmed=true` → `POST /api/orders/{id}/confirm`
- Delete button with inline confirm banner (shows backend error if order has shifts)

**Details card** (edit-in-place):
- Read-only: Product (cannot change after creation)
- Editable: Order number, Production line, Pallet type, Planned qty units, Planned qty kg, Collection date, Customer order number, Sort number
- Edit / Save / Cancel in card header → `PATCH /api/orders/{id}`

**Shifts card:**
- Table showing shift item IDs from the `shiftItems` relation (minimal placeholder — full shift detail is a future feature)
- Empty state: "No shifts yet — shifts can be added from the production module."
- No add/edit/remove actions (future feature)

---

## State Reference

| `current_order_state` | Label | Badge colour |
|---|---|---|
| 1 | Planned | blue |
| 2 | In Production | amber |
| 3 | Completed | emerald |
| 4 | Edited | orange |

## Field Reference

**Order:**
- `order_number` (required, unique string)
- `product_id` (required FK — read-only after creation)
- `production_line_id` (nullable FK)
- `pallet_type_id` (nullable FK)
- `planned_quantity_units` (integer, default 0)
- `planned_quantity_kg` (decimal, default 0)
- `completion_date` (nullable date) — "Collection date" in UI
- `confirmed` (boolean, default false) — "Planning" in UI
- `customer_order_number` (nullable string)
- `current_order_state` (integer 1–4, auto-computed from shifts, display-only)
- `sort_number` (integer, default 0)
