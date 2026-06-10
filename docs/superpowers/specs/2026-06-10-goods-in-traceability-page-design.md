# Goods-In Traceability Page

**Date:** 2026-06-10
**Module:** Goods In
**Status:** Approved

## Overview

A dedicated Traceability page in the Goods In module. Two tabs handle opposite trace directions: the Article tab traces a raw material forward to the production orders and shipments it ended up in; the Product tab traces a finished product backward to the raw materials and goods-in deliveries that contributed to it.

## Routing & URL Design

**Page:** `frontend/app/pages/goods-in/traceability.vue`

All selections are persisted in URL query params so any trace state is bookmarkable and shareable:

- Article tab: `?tab=article&q=Tomatoes&gia_id=34`
- Product tab: `?tab=product&q=Paste&order_id=12`

On load the page restores its full state from the URL. Changing any selection updates the URL without a full navigation (via `useRouter().replace`).

**Sidebar:** A new "Traceability" entry is added under the Deliveries section in `GoodsInSidebar.vue` and its i18n key.

## Article Tab (Forward Trace)

**Flow:** search article → pick a goods-in article entry → see trace

**Step 1 — Search**
Debounced text input (300 ms) with query param `q`. Calls a new endpoint:

```
GET /api/goods-in/article-search?q={query}
```

Searches `article_names.name` and `articles.article_number` across all `goods_in_articles`. Returns a flat list of matching GoodsInArticle entries, each containing:
- `goods_in_article_id`, `goods_in_id`
- `article_name`, `article_number`
- `lot_number`, `mhd`
- `delivered_quantity`, `weight_unit`
- `supplier_name`, `delivery_date`

**Step 2 — Pick entry**
Results render as a selectable list. Picking one sets `gia_id` in the URL.

**Step 3 — Trace panel**
Calls the existing endpoint (no new backend work needed):
```
GET /api/goods-in/{goods_in_id}/articles/{gia_id}/trace
```
Displays:
- Article info header (name, number, lot, MHD, delivered quantity)
- Current warehouse location/stock (if present)
- Production orders table: order number, product name, shift date
  - Each order row expandable to show goods-out shipments: customer name, delivery date

## Product Tab (Backward Trace)

**Flow:** search product → see matching orders → click order → see raw materials used

**Step 1 — Search**
Debounced text input (300 ms) with query param `q`. Calls a new endpoint:

```
GET /api/traceability/product-orders?q={query}
```

Searches `products.name` and `products.product_number`. Returns a flat list of production orders for matching products:
- `order_id`, `order_number`
- `product_id`, `product_name`, `product_number`
- `shift_date`

**Step 2 — Pick order**
Results render as a selectable list. Clicking an order sets `order_id` in the URL.

**Step 3 — Materials panel**
Calls a new endpoint:
```
GET /api/orders/{order}/trace-materials
```

Traverses: `orders → shift_items → shift_item_documentation_articles → shift_item_documentation_article_goods_in_articles → goods_in_articles → goods_in + articles`

Returns a list of raw materials used in the order's production:
- `goods_in_article_id`, `goods_in_id`
- `article_name`, `article_number`
- `lot_number`, `mhd`
- `supplier_name`, `delivery_date`

Displayed as a table below the selected order.

## New Backend Endpoints

| Method | Route | Controller | Purpose |
|--------|-------|------------|---------|
| GET | `/api/goods-in/article-search` | `GoodsIn\GoodsInArticleSearchController` | Search GoodsInArticles by article name/number |
| GET | `/api/traceability/product-orders` | `Traceability\ProductOrderSearchController` | Search orders by product name/number |
| GET | `/api/orders/{order}/trace-materials` | `Traceability\OrderTraceMaterialsController` | Get raw materials used in a production order |

Routes for the first endpoint go in `routes/goods-in.php`. The last two go in a new `routes/traceability.php` file, registered in `bootstrap/app.php`.

## Frontend Components

All logic lives in `traceability.vue` — no sub-components needed given the focused scope. The page uses the existing `SearchableSelect` and `useApi` patterns from the rest of the module.

## Tests

- `GoodsInArticleSearchTest` — covers empty query, name match, number match, no results
- `ProductOrderSearchTest` — covers name match, number match, no results
- `OrderTraceMaterialsTest` — covers order with materials, order with no materials
