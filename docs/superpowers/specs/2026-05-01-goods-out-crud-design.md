# Goods Out CRUD — Frontend Design

**Date:** 2026-05-01
**Status:** Approved

## Overview

Build the Goods Out frontend module. The backend is fully implemented (CRUD + product line items + `open → packed → completed` state machine). This spec covers the two new frontend pages and one backend index change.

## Backend Change

Update `GoodsOutController::index` to eager-load `products.palletType`, `forwarder`, and `htSenderName` alongside the already-loaded `customerAddress` and `status`. This allows the list page to compute product count and pallet count client-side without additional requests. No new endpoints needed.

## Pages

### Index — `/goods-out`

Replaces the current "coming soon" placeholder. Mirrors the Goods In index pattern.

**Data fetched on load (parallel):**
- `GET /api/goods-out?per_page=500` — all goods-out records (with products, addresses, statuses)
- `GET /api/settings/customer-addresses?per_page=500`
- `GET /api/settings/forwarders?per_page=500`
- `GET /api/settings/ht-sender-names?per_page=500`

**Toolbar:**
- Search input — filters by delivery address name, forwarder name, delivery slip, status name
- "New goods out" button — opens create slide-over panel

**Table columns:**
| Column | Source |
|---|---|
| # | `id` |
| Delivery address | `customer_address.name` |
| Shipping address | `ht_sender_name.name` or `—` |
| Forwarder | `forwarder.name` or `—` |
| Status | badge (open=blue, packed=amber, completed=emerald) |
| Collection date | `collection_at` |
| Delivery date | `delivery_at` |
| Delivery slip | `delivery_slip` |
| Products | count of `products` array |
| Pallets | `sum(ceil(ordered_amount / units_per_pallet))` across product lines (treat `units_per_pallet = 0` as 0 pallets) |

Row click → navigate to `/goods-out/{id}`.

**Create slide-over panel:**
- Delivery address (`customer_address_id`) — required, SearchableSelect
- Forwarder (`forwarder_id`) — optional, SearchableSelect
- Shipping address (`ht_sender_name_id`) — optional, SearchableSelect
- Delivery slip — optional, text input
- Collection date (`collection_at`) — optional, date input
- Delivery date (`delivery_at`) — optional, date input
- Customer order number — optional, text input
- Footer note: "Products can be added after creation on the detail page."
- On save → `POST /api/goods-out` → navigate to `/goods-out/{id}`

---

### Detail — `/goods-out/[id]`

**Data fetched on load (parallel):**
- `GET /api/goods-out/{id}` — full record with products, logs, all relations
- `GET /api/settings/products?per_page=500`
- `GET /api/settings/articles?per_page=500`
- `GET /api/settings/forwarders?per_page=500`
- `GET /api/settings/ht-sender-names?per_page=500`
- `GET /api/settings/pallet-types?per_page=500`

**Header bar:**
- Back arrow → `/goods-out`
- Title: "Goods Out #N"
- Status badge (open=blue, packed=amber, completed=emerald)
- Advance button: "Mark as packed" (when open) / "Mark as completed" (when packed) → `POST /api/goods-out/{id}/advance`
- Delete button → shows inline confirm banner → `DELETE /api/goods-out/{id}` → navigate to `/goods-out`

**Details card** (edit-in-place):
- Read-only: Delivery address (cannot change after creation)
- Editable fields: Forwarder, Shipping address, Delivery slip, Collection date, Delivery date, Customer order number
- Edit / Save / Cancel controls in card header
- Save → `PATCH /api/goods-out/{id}`

**Products card:**

Add/edit form (inline, opens above table):
- Type toggle: `Product` | `Article` (radio-style buttons) — controls which SearchableSelect is shown
- Item select: SearchableSelect for products or articles (depending on type selection)
- Grid row: Ordered amount (numeric), Units per pallet (integer), Pallet type (SearchableSelect, optional)
- Checkbox: "External warehouse" (`is_external`)
- Sequence number: auto-assigned as `max(existing sequence_numbers) + 1`, starting at 1 when no products exist yet; not shown in form

Table columns: Seq, Type, Name, Ordered amount, Units/pallet, Pallets (computed as `ceil(ordered_amount / units_per_pallet)`, 0 when `units_per_pallet = 0`), Pallet type, External (badge), edit icon, delete icon.

Endpoints:
- Add → `POST /api/goods-out/{id}/products`
- Edit → `PATCH /api/goods-out/{id}/products/{productId}`
- Remove → `DELETE /api/goods-out/{id}/products/{productId}`

**Activity log card:**
- Shows `logs` array from the loaded GoodsOut, newest-first
- Each entry: dot indicator, description text, timestamp

## Status Machine

| Current | Advance button label | Next |
|---|---|---|
| open | Mark as packed | packed |
| packed | Mark as completed | completed |
| completed | — (no button) | — |

## Field Reference

**GoodsOut:**
- `customer_address_id` (required on create, read-only after)
- `forwarder_id` (nullable)
- `ht_sender_name_id` (nullable) — "Shipping address"
- `delivery_slip` (nullable)
- `collection_at` (nullable, datetime)
- `delivery_at` (nullable, datetime)
- `customer_order_number` (nullable)

**GoodsOutProduct:**
- `saleable_type` — `"product"` or `"article"`
- `saleable_id` — FK to products or articles table
- `pallet_type_id` (nullable)
- `ordered_amount` (numeric)
- `units_per_pallet` (integer)
- `is_external` (boolean) — "External warehouse"
- `sequence_number` (auto-assigned)
