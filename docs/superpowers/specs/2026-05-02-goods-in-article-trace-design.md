# Goods-In Article Trace — Design Spec

**Date:** 2026-05-02  
**Context:** Food recall tracing. When an article from a supplier must be recalled, users need to know whether remaining stock is still in the warehouse, which production orders consumed it, and which goods-out shipments already left the building.

---

## Overview

Add a "Trace" action link to each article row on the Goods-In detail page. Clicking it opens a read-only modal that shows the full downstream journey of that specific goods-in article delivery: warehouse stock remaining, orders it was used in, and goods-out shipments it appeared in.

---

## Backend

### New endpoint

```
GET /api/goods-in/{goodsIn}/articles/{goodsInArticle}/trace
```

- Auth: `auth:sanctum` + `role:manager,admin,pro` (same as existing goods-in routes)
- `{goodsInArticle}` must belong to `{goodsIn}` (validate via scoping or explicit check)
- New controller: `App\Http\Controllers\GoodsIn\GoodsInArticleTraceController@show`

### Query chain

The documentation pivot tables have no Eloquent models; use raw DB queries:

```
goods_in_articles (goods_in_article_id)
  → shift_item_documentation_article_goods_in_articles  (goods_in_article_id)
  → shift_item_documentation_articles                   (shift_item_documentation_article_id → id)
  → shift_items                                          (shift_item_id → id)
  → orders                                               (order_id → id)
```

For goods-out, join from the order's product:
```
orders.product_id
  → goods_out_products  (saleable_type = 'App\Models\Product', saleable_id = product_id)
  → goods_outs          (goods_out_id)
  → customer_addresses  (customer_address_id) → customers (customer_id)
```

For warehouse status, query:
```
warehouse_items WHERE item_type = 'App\Models\GoodsInArticle' AND item_id = {goodsInArticle}
  → warehouse_slots (warehouse_slot_id) for slot code
```

### Response shape

```json
{
  "data": {
    "article_name": "Erdbeere TK",
    "article_number": "ART-0042",
    "lot_number": "LOT-2024-A",
    "mhd": "2026-12-31",
    "delivered_quantity": 200.000,
    "weight_unit": "kg",
    "warehouse": {
      "amount": 50.000,
      "reserved": 10.000,
      "blocked": 0.000,
      "slot": "A-1-01"
    },
    "orders": [
      {
        "order_id": 1,
        "order_number": "ORD-2026-001",
        "product_name": "Erdbeer-Joghurt 500g",
        "shift_date": "2026-04-01",
        "goods_outs": [
          {
            "goods_out_id": 5,
            "delivery_at": "2026-04-10",
            "customer": "REWE Berlin"
          }
        ]
      }
    ]
  }
}
```

- `warehouse` is `null` if no `WarehouseItem` record exists for this goods-in article.
- `orders` is an empty array if no production usage is recorded.
- `goods_outs` per order may be empty if the order's product has not yet been shipped.
- **Note on goods-out scope:** The goods-out link is `order.product_id → GoodsOutProduct (saleable)`. Since multiple orders share the same product type, the goods-outs returned for an order include all shipments of that product — not only batches provably derived from this goods-in. This is intentional: for recall purposes, over-reporting is safer than under-reporting.

---

## Frontend

### Trigger

In `frontend/app/pages/goods-in/[id].vue`, add a "Trace" text link in the article row action column (alongside the existing Edit and Remove buttons).

New reactive state:
- `traceArticle: GoodsInArticle | null` — the article being traced (drives modal open/close)
- `traceResult` — the API response data, or `null` while loading
- `traceLoading: boolean`
- `traceError: string`

Clicking "Trace" sets `traceArticle` and fires the fetch. Closing the modal clears `traceArticle` and `traceResult`.

### Modal layout

**Header:** Article name + article number. Sub-line: Lot and MHD.

**Status summary bar** (3 chips, always visible):

| Chip | Condition | Style |
|------|-----------|-------|
| `{amount} kg remaining` | `warehouse !== null && amount > 0` | amber |
| `Not in stock` | `warehouse === null` | slate |
| `{n} order(s)` | orders.length > 0 | blue |
| `No production use` | orders.length === 0 | slate |
| `{n} shipment(s)` | any goods_outs exist | red |
| `Not shipped` | no goods_outs | slate |

**Orders section:** Shown only when `orders.length > 0`. Each order is a block with:
- Order number (bold) + product name + shift date
- Indented list of goods-out entries: goods-out ID + delivery date + customer name
- If `goods_outs` is empty for an order: "Not yet shipped" in slate

**Empty state:** When `orders` is empty and `warehouse` is null: "No production usage or warehouse stock recorded for this delivery."

**Loading state:** Spinner while fetching.

**Error state:** Inline error message if fetch fails.

Modal is read-only — no actions beyond close.

---

## Recall use-case states

| Warehouse | Orders | Meaning |
|-----------|--------|---------|
| not null | empty | Stock on shelf, not yet used — pull it |
| null | populated | Fully consumed in production — check goods-out |
| both | both | Partially consumed — pull remaining + check shipped |
| null | empty | Not warehoused and not used (data anomaly or deleted) |

---

## Route registration

Add to `routes/goods-in.php`:
```php
Route::get('{goodsIn}/articles/{goodsInArticle}/trace', [GoodsInArticleTraceController::class, 'show']);
```
