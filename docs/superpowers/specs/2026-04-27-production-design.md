# Phase 5: Production — Design Spec

**Goal:** Implement the full production domain — production settings (production lines, recipes, products), order management, shift execution with tablet check-in sub-resources (mixtures, fruit mixes, brines, packagings, semi-finished carry-overs), and Goods Out product line items (polymorphic saleable: Product or Article).

**Architecture:** Four subsystems sharing one branch. Production settings extend `routes/settings.php` (role:manager,admin). Orders and shifts each get their own route files (role:manager,admin,pro so tablet workers can access). Goods Out Products extend the existing `routes/goods-out.php`. No new migrations — all tables already exist in the scaffold. The `Product` model introduced here unblocks the `goods_out_products` morph that was deferred in Phase 4.

**Tech Stack:** Laravel 12, PHP 8.4, stancl/tenancy v3, Laravel Sanctum, PHPUnit/SQLite in-memory

**Domain language:**
- **Products** — goods that are manufactured (have a recipe, produced by shifts)
- **Articles** — raw materials purchased from suppliers; can also be saleable directly

---

## Domain Model

```
Recipe ──< RecipeArticle (usage_type: mixture|fruit|brine, article_name, supplier, planned_amount)
       ──< RecipeProduct (semi-finished product inputs, product, planned_amount)

Product ──> Recipe
        ──> ProductionLine
        ──> PalletType
        ──> ArticleSubType
        ──< ProductWorkStep (ordered work steps)

Order ──> Product
      ──> ProductionLine
      ──> PalletType
      ──< ShiftItem

ShiftItem ──> Order
          ──> ShiftType   (seeded: early|late|night)
          ──> ShiftState  (seeded: scheduled|production|prove|completed)
          ──< ShiftItemMixture ──< ShiftItemMixtureEntry (article_name, supplier, planned_amount)
          ──< ShiftItemFruit   ──< ShiftItemFruitEntry   (article_name, supplier, planned_amount)
          ──< ShiftItemBrine                              (article_name, supplier, amount)
          ──< ShiftItemPackaging                          (article_name, supplier, article)
          ──< ShiftItemSemiFinishedProductMixture
                ──< ShiftItemSemiFinishedProductMixtureEntry (product, amount)

GoodsOut ──< GoodsOutProduct (saleable: Product OR Article, pallet_type, ordered_amount,
                               units_per_pallet, is_external, sequence_number)
```

---

## Section 1: Production Settings

Routes added to `routes/settings.php` — middleware: `auth:sanctum`, `role:manager,admin`

### Production Lines

Simple name-only CRUD.

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/api/settings/production-lines` | Paginated list |
| POST | `/api/settings/production-lines` | Create (name) |
| GET | `/api/settings/production-lines/{id}` | Show |
| PUT | `/api/settings/production-lines/{id}` | Update |
| DELETE | `/api/settings/production-lines/{id}` | Delete |

### Recipes

CRUD on the recipe header plus managed ingredient and semi-finished product line lists.

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/api/settings/recipes` | Paginated list |
| POST | `/api/settings/recipes` | Create (recipe_number, name, unit_type, comment) |
| GET | `/api/settings/recipes/{id}` | Show with recipe_articles and recipe_products |
| PUT | `/api/settings/recipes/{id}` | Update header fields |
| DELETE | `/api/settings/recipes/{id}` | Delete (cascades to recipe_articles, recipe_products) |
| POST | `/api/settings/recipes/{id}/articles` | Add ingredient line (article_name_id, supplier_id, usage_type, sort_number, planned_amount_units) |
| DELETE | `/api/settings/recipes/{id}/articles/{article}` | Remove ingredient line |
| POST | `/api/settings/recipes/{id}/products` | Add semi-finished product input (product_id, planned_amount_units) |
| DELETE | `/api/settings/recipes/{id}/products/{product}` | Remove semi-finished input |

`usage_type` on recipe_articles distinguishes which production step an ingredient belongs to (mixture / fruit / brine).

### Products

CRUD on the product plus managed ordered work steps.

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/api/settings/products` | Paginated list (with recipe, production_line) |
| POST | `/api/settings/products` | Create (product_number, name, recipe_id, production_line_id, pallet_type_id, article_sub_type_id, mhd_days, work_shift_capacity, weight_primary, price_per_kg_in_cent, is_archived, default_loss_mixture, default_loss_fruits, default_loss_packaging) |
| GET | `/api/settings/products/{id}` | Show with recipe, production_line, pallet_type, work_steps |
| PUT | `/api/settings/products/{id}` | Update any field |
| DELETE | `/api/settings/products/{id}` | Delete (restrict if referenced by orders) |
| POST | `/api/settings/products/{id}/work-steps` | Add work step (work_step_id, sort_number) |
| DELETE | `/api/settings/products/{id}/work-steps/{workStep}` | Remove work step |

---

## Section 2: Orders

New file `routes/orders.php` — middleware: `auth:sanctum`, `role:manager,admin,pro`

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/api/orders` | Paginated list ordered by sort_number, with product + production_line |
| POST | `/api/orders` | Create (order_number, product_id, production_line_id, pallet_type_id, planned_quantity_units, planned_quantity_kg, completion_date, customer_order_number, sort_number) |
| GET | `/api/orders/{order}` | Show with product, production_line, pallet_type, shift_items |
| PATCH | `/api/orders/{order}` | Update (all fields except product_id — product is immutable once ordered) |
| DELETE | `/api/orders/{order}` | Delete — only when no shift_items exist |
| POST | `/api/orders/{order}/confirm` | Toggle confirmed boolean (bidirectional) |

`current_order_state` is updated automatically as a side effect of shift transitions (not via a dedicated endpoint):
- Any shift advances to `production` → order state = 2
- All shifts reach `completed` → order state = 3

---

## Section 3: Shifts

New file `routes/shifts.php` — middleware: `auth:sanctum`, `role:manager,admin,pro`

### Shift Item CRUD + State

| Method | Route | Description |
|--------|-------|-------------|
| GET | `/api/shifts` | Paginated list, latest first, with order + shift_type + shift_state |
| POST | `/api/shifts` | Create (order_id, shift_type_id, shift_date, charge, planned_quantity_units, planned_quantity_kg) — auto-assigned shift_state = scheduled |
| GET | `/api/shifts/{shift}` | Show with all relations and sub-resources |
| PATCH | `/api/shifts/{shift}` | Update metadata (shift_date, charge, amounts, waste_mixture, waste_fruits, gas, start_time) |
| DELETE | `/api/shifts/{shift}` |  |
| POST | `/api/shifts/{shift}/advance` | scheduled → production → prove → completed |

Advancing to `production` triggers `current_order_state` update on the parent order.
Advancing to `completed` checks if all sibling shifts are complete and updates order state accordingly.

### Mixtures

| Method | Route | Description |
|--------|-------|-------------|
| POST | `/api/shifts/{shift}/mixtures` | Create mixture (amount, user_id) with entries array (article_name_id, supplier_id, planned_amount_per_mixture, is_auto_generated) |
| PATCH | `/api/shifts/{shift}/mixtures/{mixture}` | Update amount + replace entries |
| DELETE | `/api/shifts/{shift}/mixtures/{mixture}` | Delete (cascades to entries) |

### Fruit Mixes

Same shape as mixtures — entries: article_name_id, supplier_id, planned_amount_per_mixture.

| Method | Route |
|--------|-------|
| POST | `/api/shifts/{shift}/fruits` |
| PATCH | `/api/shifts/{shift}/fruits/{fruit}` |
| DELETE | `/api/shifts/{shift}/fruits/{fruit}` |

### Brines

Flat — no sub-entries table.

| Method | Route | Fields |
|--------|-------|--------|
| POST | `/api/shifts/{shift}/brines` | article_name_id, supplier_id, amount |
| PATCH | `/api/shifts/{shift}/brines/{brine}` | Update |
| DELETE | `/api/shifts/{shift}/brines/{brine}` | Delete |

### Packagings

Flat — tracks which packaging article was used.

| Method | Route | Fields |
|--------|-------|--------|
| POST | `/api/shifts/{shift}/packagings` | article_name_id, supplier_id, article_id |
| PATCH | `/api/shifts/{shift}/packagings/{packaging}` | Update |
| DELETE | `/api/shifts/{shift}/packagings/{packaging}` | Delete |

### Shift Employees

Workers assigned to specific work steps during a shift.

| Method | Route | Fields |
|--------|-------|--------|
| POST | `/api/shifts/{shift}/employees` | employee_id, work_step_id, start_time, end_time, break_minutes |
| PATCH | `/api/shifts/{shift}/employees/{shiftEmployee}` | Update times |
| DELETE | `/api/shifts/{shift}/employees/{shiftEmployee}` | Remove |

### Semi-Finished Product Mixtures (carry-over)

When a shift reuses a mixture prepared in a previous shift. Entries reference a `Product` by id.

| Method | Route | Fields |
|--------|-------|--------|
| POST | `/api/shifts/{shift}/semi-finished-mixtures` | amount, user_id, entries: [{product_id, amount}] |
| PATCH | `/api/shifts/{shift}/semi-finished-mixtures/{sfMixture}` | Update amount + replace entries |
| DELETE | `/api/shifts/{shift}/semi-finished-mixtures/{sfMixture}` | Delete (cascades to entries) |

---

## Section 4: Goods Out Products

Added to existing `routes/goods-out.php` — same middleware (role:manager,admin,pro).

The `saleable` morph supports two types — `App\Models\Product` (manufactured good) or `App\Models\Article` (article being re-sold directly). The API accepts a short type string (`"product"` or `"article"`) which maps to the full class name internally.

| Method | Route | Fields |
|--------|-------|--------|
| POST | `/api/goods-out/{goodsOut}/products` | saleable_type ("product"\|"article"), saleable_id, pallet_type_id, ordered_amount, units_per_pallet, is_external, sequence_number |
| PATCH | `/api/goods-out/{goodsOut}/products/{goodsOutProduct}` | Update any field |
| DELETE | `/api/goods-out/{goodsOut}/products/{goodsOutProduct}` | Remove line item |

`GoodsOutResource` gains a `products` key (collection, whenLoaded) alongside existing `logs`. The `GoodsOutProductResource` resolves the saleable polymorphically — returns a `ProductResource` or `ArticleResource` depending on type.

---

## File Map

```
app/
  Models/
    ProductionLine.php
    Recipe.php
    RecipeArticle.php
    RecipeProduct.php
    Product.php
    ProductWorkStep.php
    Order.php
    ShiftItem.php
    ShiftType.php
    ShiftState.php
    ShiftItemMixture.php
    ShiftItemMixtureEntry.php
    ShiftItemFruit.php
    ShiftItemFruitEntry.php
    ShiftItemBrine.php
    ShiftItemPackaging.php
    ShiftItemSemiFinishedProductMixture.php
    ShiftItemSemiFinishedProductMixtureEntry.php
    GoodsOutProduct.php
  Http/
    Controllers/
      Settings/
        ProductionLineController.php
        RecipeController.php
        RecipeArticleController.php
        RecipeProductController.php
        ProductController.php
        ProductWorkStepController.php
      Orders/
        OrderController.php
      Shifts/
        ShiftItemController.php
        ShiftItemMixtureController.php
        ShiftItemFruitController.php
        ShiftItemBrineController.php
        ShiftItemPackagingController.php
        ShiftItemSemiFinishedProductMixtureController.php
        ShiftEmployeeController.php
      GoodsOut/
        GoodsOutProductController.php
    Resources/
      Settings/
        ProductionLineResource.php
        RecipeResource.php
        RecipeArticleResource.php
        RecipeProductResource.php
        ProductResource.php
        ProductWorkStepResource.php
      Orders/
        OrderResource.php
      Shifts/
        ShiftTypeResource.php
        ShiftStateResource.php
        ShiftItemResource.php
        ShiftItemMixtureResource.php
        ShiftItemMixtureEntryResource.php
        ShiftItemFruitResource.php
        ShiftItemFruitEntryResource.php
        ShiftItemBrineResource.php
        ShiftItemPackagingResource.php
        ShiftItemSemiFinishedProductMixtureResource.php
        ShiftItemSemiFinishedProductMixtureEntryResource.php
        ShiftEmployeeResource.php
      GoodsOut/
        GoodsOutProductResource.php
routes/
  settings.php    ← add production-lines, recipes, products routes
  orders.php      ← new file
  shifts.php      ← new file
  api.php         ← include orders.php and shifts.php
  goods-out.php   ← add products sub-resource routes
tests/
  Feature/
    Settings/
      ProductionLineTest.php
      RecipeTest.php
      ProductTest.php
    Orders/
      OrderTest.php
    Shifts/
      ShiftItemTest.php
    GoodsOut/
      GoodsOutProductTest.php
```

---

## Key Design Decisions

- **No new migrations** — all tables exist in the scaffold. No migration files to write.
- **Shift state auto-assignment** — new shifts always start as `scheduled`; workers advance via the `/advance` endpoint.
- **Order state is a side-effect** — `current_order_state` is not managed by the client; it updates automatically when shifts advance.
- **Morph shorthand** — the API accepts `"product"` or `"article"` as the saleable_type; mapping to full class name happens in the controller before persisting.
- **Mixture/fruit entries replace on update** — PATCH on a mixture deletes existing entries and inserts the new array (simpler than individual entry CRUD).
- **product_id immutable on orders** — once an order is created for Product A, the product cannot be changed. All other fields are patchable.
- **Shift sub-resources are independently saveable** — workers can save each step (mixture, fruit, brine, etc.) as they complete it mid-shift, not as a single bulk submit.
