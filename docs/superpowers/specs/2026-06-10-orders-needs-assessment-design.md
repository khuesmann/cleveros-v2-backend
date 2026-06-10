# Orders — Needs Assessment Design

**Date:** 2026-06-10
**Goal:** A dedicated page at `/orders/needs` showing which ingredients are required for upcoming confirmed orders, how much is already in the warehouse, and the resulting shortfall or surplus per article.

---

## Scope

**Orders included:** `confirmed = true`, `completion_date` between the selected date range, `current_order_state < 3` (state 3 = fully produced).

**Remaining units per order:**
```
remaining_units = max(0, order.planned_quantity_units − sum(shiftItems.planned_quantity_units))
```
ShiftItems already planned against an order reduce the remaining need.

**Needed per article per order:**
```
needed = remaining_units × recipeArticle.planned_amount_units
```
Where `recipeArticle` rows come from `order.product.recipe.recipeArticles`, grouped by `article_name_id`. Orders whose product has no recipe (`recipe_id IS NULL`) are silently skipped — they contribute nothing to the totals.

**Stock per article name:**
Sum of `warehouse_items.amount` where `item_type = App\Models\GoodsInArticle` and the linked GoodsInArticle's article has the matching `article_name_id`. This uses the existing polymorphic WarehouseItem → GoodsInArticle → Article → ArticleName chain.

---

## Backend

### New endpoint

`GET /api/orders/needs?from=YYYY-MM-DD&to=YYYY-MM-DD`

Registered in `routes/orders.php` under the existing auth middleware, before the `/{order}` wildcard routes to avoid conflicts.

### Controller method

New method `needs(Request $request)` on `OrderController`.

**Steps:**
1. Validate `from` and `to` as required dates.
2. Query orders: `confirmed = true`, `completion_date` between `[from, to]`, `current_order_state < 3`. Eager-load `shiftItems`, `product.recipe.recipeArticles.articleName`.
3. For each order, compute `remaining_units = max(0, planned_quantity_units − shiftItems.sum('planned_quantity_units'))`.
4. For each `recipeArticle` on the order's recipe, accumulate into a keyed collection indexed by `article_name_id`:
   - `needed += remaining_units × recipeArticle.planned_amount_units`
   - Append to `orders` array: `{ order_id, order_number, product_name, completion_date, needed }`
5. Collect all `article_name_id` values from step 4. Query warehouse stock in one query:
   ```sql
   SELECT goods_in_articles.article_id, articles.article_name_id, SUM(warehouse_items.amount) as stock
   FROM warehouse_items
   JOIN goods_in_articles ON warehouse_items.item_id = goods_in_articles.id
     AND warehouse_items.item_type = 'App\Models\GoodsInArticle'
   JOIN articles ON goods_in_articles.article_id = articles.id
   WHERE articles.article_name_id IN (...)
   GROUP BY articles.article_name_id
   ```
6. Merge stock into the collection. Compute `diff = in_stock − needed`.
7. Sort rows: shortfalls first (diff ascending), then by article name.

### Response shape

```json
{
  "data": [
    {
      "article_name_id": 12,
      "article_name": "Apfel (Holsteiner Cox)",
      "weight_unit": "kg",
      "needed": 1200.0,
      "in_stock": 800.0,
      "diff": -400.0,
      "orders": [
        { "order_id": 1, "order_number": "AUF-2026-001", "product_name": "Apfelmus Classic", "completion_date": "2026-06-20", "needed": 600.0 },
        { "order_id": 2, "order_number": "AUF-2026-002", "product_name": "Apfelmus Bio",    "completion_date": "2026-06-25", "needed": 400.0 }
      ]
    }
  ],
  "meta": {
    "order_count": 4,
    "article_count": 8,
    "shortfall_count": 3
  }
}
```

### Test

New test `test_needs_assessment_returns_correct_totals` in `tests/Feature/Orders/OrderTest.php`:
- Creates 2 confirmed orders with future completion dates, same recipe article, different remaining units.
- One order has a ShiftItem (reducing its remaining units).
- One WarehouseItem linked to a GoodsInArticle for the same article name.
- Asserts correct `needed`, `in_stock`, `diff`, and order breakdown in the response.
- Also asserts that an order with `current_order_state = 3` is excluded.
- Also asserts that an unconfirmed order is excluded.

---

## Frontend

### New page — `frontend/app/pages/orders/needs.vue`

**Layout:**
- Page header with title "Needs Assessment" and subtitle.
- Top-right: `from` date input, `to` date input, "Apply" button. Default range: today to +30 days. On mount, auto-fetches with defaults.
- Summary bar (below header, above table): "X orders · Y articles · Z shortfalls".
- Full-width table:

| Column | Notes |
|--------|-------|
| Article | Row name; chevron to expand/collapse |
| Needed | Total across matching orders, e.g. `1.200 kg` — unit from `ArticleName.weight_unit` |
| In stock | From warehouse, e.g. `800 kg` — same unit |
| Diff | Red + bold for shortfall (−), green for surplus (+), grey for zero |
| Orders | Count of contributing orders |

- Shortfall rows have a faint red background tint (`#fff8f8`).
- Clicking a row expands it to show the per-order breakdown: order number, product name, completion date, needed amount for that order.
- Expanded state is local reactive (`expandedIds = ref<Set<number>>(new Set())`).
- Empty state: "No upcoming orders in this date range."
- Loading state: spinner while fetching.

### Sidebar update — `frontend/app/components/OrdersSidebar.vue`

Add a second item to the existing `orders` section:
```ts
{ label: t('sidebar.orders.needsAssessment'), to: '/orders/needs' }
```

Update `isActive` so `/orders/needs` does not activate the `/orders` (All orders) link. Currently the sidebar marks `/orders` active for all `/orders/*` paths. The fix: change the `/orders` check to `route.path === '/orders'` (exact match only) since the `needs` page has its own sidebar entry.

### i18n

Add keys to the German and English locale files:
- `sidebar.orders.needsAssessment` → "Bedarfsplanung" / "Needs Assessment"

---

## What's not in scope

- Exporting to CSV/Excel.
- Filtering by article type or supplier.
- Accounting for in-transit goods (GoodsIn not yet warehoused).
- Editing orders from this page.
