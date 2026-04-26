# Clever OS — Backend Reimplementation Guide

This document explains every model relationship and every controller/route in enough detail to reimplement the system from scratch. Sections are ordered by data layer first, then HTTP layer.

---

## Table of Contents

1. [Stack & Conventions](#1-stack--conventions)
2. [Domain Groups](#2-domain-groups)
3. [Models & Relationships](#3-models--relationships)
   - [3.1 User & Access Control](#31-user--access-control)
   - [3.2 Article Taxonomy](#32-article-taxonomy)
   - [3.3 Articles](#33-articles)
   - [3.4 Suppliers & Customers](#34-suppliers--customers)
   - [3.5 Products & Recipes](#35-products--recipes)
   - [3.6 Orders & Shifts](#36-orders--shifts)
   - [3.7 Shift Item — Production Detail](#37-shift-item--production-detail)
   - [3.8 Goods In](#38-goods-in)
   - [3.9 Goods Out](#39-goods-out)
   - [3.10 Warehouse](#310-warehouse)
   - [3.11 HACCP & Quality](#311-haccp--quality)
   - [3.12 Specifications](#312-specifications)
   - [3.13 Cost & Evaluation](#313-cost--evaluation)
   - [3.14 Auxiliary / Lookup Tables](#314-auxiliary--lookup-tables)
4. [Polymorphic Relationships](#4-polymorphic-relationships)
5. [Routes & Controllers](#5-routes--controllers)
   - [5.1 Route File Structure](#51-route-file-structure)
   - [5.2 Dashboard](#52-dashboard)
   - [5.3 Production Module](#53-production-module)
   - [5.4 ShiftItem Sub-routes](#54-shiftitem-sub-routes)
   - [5.5 Goods In Module](#55-goods-in-module)
   - [5.6 Goods Out Module](#56-goods-out-module)
   - [5.7 Warehouse Module](#57-warehouse-module)
   - [5.8 Evaluation Module](#58-evaluation-module)
   - [5.9 Settings Module](#59-settings-module)
   - [5.10 PDF Routes](#510-pdf-routes)
   - [5.11 Excel Routes](#511-excel-routes)
   - [5.12 API Routes](#512-api-routes)
   - [5.13 Tablet Routes](#513-tablet-routes)
   - [5.14 Utility Routes](#514-utility-routes)
6. [Key Business Logic Patterns](#6-key-business-logic-patterns)

---

## 1. Stack & Conventions

- **Framework:** Laravel 5.x, PHP 7.4
- **ORM:** Eloquent with the `GeneaLabs\LaravelModelCaching\Traits\Cachable` trait on frequently-read lookup models
- **Base model:** `App\Models\BaseModel` — all models extend this; it provides `getSearchable()` for table filtering
- **Route namespacing:** Desktop routes live under `App\Http\Controllers\{ModuleName}`. Every route group sets `'namespace'` so controllers are resolved relative to the module folder
- **Middleware:** All desktop routes require `auth`. Evaluation and Settings additionally require a custom `manager-or-higher` middleware
- **Response convention:** HTML views for full-page loads; `response()->json($model)` for Vue.js fetch endpoints; redirects after state-changing operations
- **Eager loading:** Controllers always eager-load related models explicitly to avoid N+1 queries

---

## 2. Domain Groups

The application is divided into six business domains. Every model, controller, and route file belongs to exactly one:

| Domain | What it covers |
|---|---|
| **Production** | Products, recipes, orders, shifts, all shift-level detail |
| **Goods In** | Supplier deliveries, article intake, goods-in HACCP |
| **Goods Out** | Customer shipments, collective pickups, goods-out HACCP |
| **Warehouse** | Physical stock positions, allocation, blocking, MHD |
| **Evaluation** | Reporting, cost analysis, profitability |
| **Settings** | Master data: articles, employees, users, forwarders, warehouses |

---

## 3. Models & Relationships

### 3.1 User & Access Control

#### `User`
Central authentication model. Users have many roles through a pivot table.

```
users
  id, name, email, password, is_active

relationships:
  belongsToMany(Role)  via role_user pivot (user_id, role_id)
  belongsTo(GoodsInLog)  via user_id
```

Helper methods: `isAdmin()`, `isManager()`, `isManagerOrHigher()`, `hasRoleIn($slugs[])`.

#### `Role`
Lookup table. Codes: `admin`, `manager`, `pro`, `worker`.

```
roles
  id, code, name, description
```

No declared Eloquent relationships on `Role` itself — the pivot is owned by `User`.

#### `Employee`
A staff member, optionally linked to a `User` account.

```
employees
  id, name, shift_position_id (FK → employee_positions), user_id (nullable FK → users)

relationships:
  hasOne(EmployeePosition)  via id ← shift_position_id
  belongsTo(User)
```

#### `EmployeePosition`
Defines a job title and its hourly rate (stored in cents).

```
employee_positions
  id, name, hourly_rate

relationships:
  hasMany(Employee)  via shift_position_id
  belongsTo(Employee)  (inverse of hasOne, unusual — used for single lookups)
```

Accessor `getHourlyRateInEuroAttribute()` converts cents → euros.

---

### 3.2 Article Taxonomy

A three-level hierarchy classifies every raw material.

```
ArticleBaseType  (e.g. "Rohware")
    └── ArticleType  (e.g. "Fleisch")
            └── ArticleSubType  (e.g. "Rindfleisch", has is_brine flag)
```

#### `ArticleBaseType`
```
relationships:
  hasMany(ArticleType)  via base_type_id
  belongsTo(Article)    via base_type  (unusual — a reverse convenience)
```

#### `ArticleType`
```
relationships:
  hasMany(ArticleSubType)  via type_id
  belongsTo(ArticleBaseType)
```

#### `ArticleSubType`
Key flag: `is_brine` — marks sub-types whose articles are brine/salt solutions.

```
relationships:
  hasOne(ArticleType)    via id ← type_id
  hasMany(Article)       via sub_type_id
  hasMany(ArticleName)   via sub_type_id
```

Helper: `getBaseTypeIfAble()`, `getTypeIfAble()` walk up the chain safely. `articleNumberPrefix()` derives the article number prefix from the hierarchy.

---

### 3.3 Articles

#### `ArticleName`
A name template for a class of raw material (e.g. "Bio-Karotte"). Multiple concrete `Article` records share one `ArticleName`.

```
article_names
  id, name, weight_unit, is_rework, sub_type_id (FK → article_sub_types)

relationships:
  hasMany(Article)           via article_name_id
  hasOne(ArticleSubType)     via id ← sub_type_id
  hasMany(ShiftItemPackaging)
  hasMany(ShiftItemBrine)
  hasMany(ProductionRework)
```

`type()` and `baseType()` are convenience methods that traverse to `ArticleSubType → ArticleType → ArticleBaseType`. Not Eloquent relations — they call the chain of `subType->type->baseType`.

Scope `noRework()` filters out rework article names. `is_brine` accessor delegates to `subType->is_brine`.

#### `Article`
A concrete purchasable item from a specific supplier. Combines an `ArticleName` with supplier and weight data.

```
articles
  id, article_number, supplier_id, article_name_id, packaging_name_id (nullable),
  sub_type_id, weight_primary, weight_unit, weight_conversion, allergenics (JSON)

relationships:
  hasOne(ArticleNutrition)
  hasOne(Supplier)             via id ← supplier_id
  hasOne(ArticlePrice)
  hasOne(ArticleName)          via id ← article_name_id
  hasOne(ArticlePackagingName) via id ← packaging_name_id
  hasMany(GoodsInArticle)      via article_id
```

Key computed attributes: `getNameAttribute()` delegates to `articleName`, `getWeightUnitAttribute()` resolves the unit string. `getWarehouseItems()` fetches all `WarehouseItem` morphed from this article's `GoodsInArticle` children.

#### `ArticlePrice`
Price history entry for an article.

```
relationships:
  belongsTo(Article)
```

#### `ArticleNutrition`
Nutritional data stored flat (no declared Eloquent relationships — belongs to Article via FK).

#### `ArticlePackagingName`
An alternate naming for packaging-specific articles.

```
relationships:
  belongsTo(Article)  via id ← packaging_name_id
  hasMany(Article)    via packaging_name_id
```

---

### 3.4 Suppliers & Customers

#### `Supplier`
```
suppliers
  id, name, order_email, legal_form_id

relationships:
  hasMany(Article)   via supplier_id
  hasMany(GoodsIn)
```

#### `Customer`
```
customers
  id, name, contact_name, legal_form_id

relationships:
  hasMany(CustomerAddress)
  hasMany(HtSenderName)
  hasOne(LegalForm)  via id ← legal_form_id
  hasMany(GoodsOut)
```

#### `CustomerAddress`
A delivery address belonging to a customer.

```
relationships:
  belongsTo(Customer)
  hasMany(GoodsOut)
```

#### `HtSenderName`
A branded sender identity for high-throughput (HT) shipments. Linked to a customer.

```
relationships:
  hasOne(Customer)
```

#### `Forwarder`
Logistics provider used on `GoodsOut`.

```
relationships:
  hasMany(GoodsOut)
```

#### `LegalForm`
Lookup table (GmbH, etc.).

```
relationships:
  belongsTo(Supplier)  via id ← legal_form_id
```

#### `GasDelivery`
Records industrial gas deliveries from a supplier.

```
relationships:
  belongsTo(Supplier)
```

---

### 3.5 Products & Recipes

#### `Product`
A finished saleable food product.

```
products
  id, product_number, name, recipe_id, production_line_id, pallet_type_id,
  article_sub_type_id, mhd_days, work_shift_capacity, weight_primary,
  price_per_kg_in_cent, is_archived, ...loss_percentages

relationships:
  belongsTo(ArticleSubType)
  belongsTo(Recipe)
  belongsTo(ProductionLine)
  belongsTo(PalletType)
  hasMany(Order)
  hasMany(RecipeProduct)         — products using this as a semi-finished ingredient
  hasMany(ProductPackagingArticle)
  hasMany(ProductDefaultLoss)
  hasOne(ProductHaccp)
  morphMany(GoodsOutProduct, 'saleable')  — shipped as finished product
  belongsToMany(WorkStep) via product_work_steps pivot
  hasMany(ProductWorkStep)
```

`isSemiFinishedProduct()` checks if any recipe references this product as a `RecipeProduct`.

#### `Recipe`
Defines the formula for a product. One recipe can be shared by multiple products.

```
recipes
  id, recipe_number, name, unit_type, comment

relationships:
  hasMany(RecipeArticle)  via recipe_id  (eager-loads articleName, recipe, supplier)
  hasMany(RecipeProduct)                 (eager-loads product)
  hasMany(Product)        via recipe_id
```

Computed scoped collections: `ingredients()`, `fillFruits()`, `brines()` all filter `RecipeArticle` by `usage_type`. `appendForProduction()` adds computed weight totals used in the shift UI.

#### `RecipeArticle`
One ingredient/brine/fill-fruit line in a recipe.

```
recipe_articles
  id, recipe_id, article_name_id, supplier_id, usage_type, sort_number,
  planned_amount_units

  usage_type: 'ingredients' | 'fill-fruits' | 'brines'

relationships:
  belongsTo(ArticleName)  (with subType eager-loaded)
  belongsTo(Supplier)
  hasOne(Recipe)           via id ← recipe_id
```

#### `RecipeProduct`
A semi-finished product used in a recipe (e.g. a pre-made sauce).

```
recipe_products
  id, recipe_id, product_id, planned_amount_units

relationships:
  belongsTo(Recipe)
  belongsTo(Product)
```

#### `ProductPackagingArticle`
Maps packaging materials to a product. One product has many packaging lines.

```
relationships:
  belongsTo(ArticleName)  (with subType)
  belongsTo(Supplier)
  hasOne(Product)   via id ← product_id
```

#### `ProductWorkStep`
Pivot between `Product` and `WorkStep`. Ordered work steps required to produce the product.

```
relationships:
  belongsTo(Product)
  belongsTo(WorkStep)
```

#### `ProductDefaultLoss`
Expected loss percentage for a product over a date range. Multiple records per product for historical tracking.

```
relationships:
  belongsTo(Product)
```

#### `ProductHaccp`
The HACCP quality control specification template for one product. 47+ fields covering weighing, temperature, metal detection, dimensions, pH, oxygen, and hygiene checks — all individually toggled with `*_show` boolean flags.

No Eloquent relationships declared on `ProductHaccp` itself (it belongs to `Product` via FK). `Product::productHaccp()` is the owning side.

Static helper `cloneFromExistingProduct(Product $from, Product $to)` copies the entire HACCP template when cloning a product.

#### `WorkStep`
A named production step (e.g. "Sortieren", "Abfüllen").

```
relationships:
  hasOne(WorkStepType)     via id ← work_step_type_id
  hasMany(ShiftEmployee)
```

#### `WorkStepType`
Category of work steps.

```
relationships:
  hasMany(WorkStep)
```

#### `ProductionLine`
A named production line. Orders are assigned to a line.

```
relationships:
  hasMany(Order)  via production_line_id
```

---

### 3.6 Orders & Shifts

#### `Order`
A production request for a specific product and quantity.

```
orders
  id, order_number, product_id, production_line_id, pallet_type_id,
  planned_quantity_units, planned_quantity_kg, completion_date,
  confirmed, customer_order_number, current_order_state (1-4)

relationships:
  belongsTo(Product)
  hasOne(PalletType)    via id ← pallet_type_id
  hasOne(ProductionLine) via id ← production_line_id
  hasMany(ShiftItem)
```

State machine: `updateOrderState()` recalculates `current_order_state` from the states of child `ShiftItem` records. States: 1=Geplant, 2=In Produktion, 3=Fertig, 4=Geändert.

`createInitialShifts()` generates `ShiftItem` stubs from the order. `createInitialMixtureIfRequired()` auto-generates mixture entries for shifts if the recipe has ingredients.

#### `ShiftItem`
The atomic execution record. Represents producing one product on one shift on one date.

```
shift_items
  id, order_id, shift_type_id, shift_state_id, shift_date, mhd, charge,
  amount (produced kg), planned_quantity_units, planned_quantity_kg,
  waste_mixture, waste_fruits, start_time, total_costs (JSON)

relationships:
  hasOne(ShiftType)   via id ← shift_type_id
  hasOne(ShiftState)  via id ← shift_state_id
  belongsTo(Order)
  hasMany(ShiftEmployee)                          (with employee, workStep)
  hasMany(OrderProduct)
  belongsTo(ShiftItemDocumentationCommentType)
  belongsToMany(ShiftItemDocumentationCommentType)  via pivot (with timestamps)
  hasMany(ShiftItemWeighting)
  hasMany(ShiftItemMixture)
  hasMany(ShiftItemFruit)
  hasMany(ShiftItemProductHaccp)                  (ordered by time)
  hasMany(ShiftItemBrine)
  hasMany(ShiftItemRework)
  hasMany(ProductionRework)                       via shift_id
  hasMany(ShiftItemPackaging)
  hasMany(ShiftItemSemiFinishedProductMixture)
  hasMany(ShiftItemSample)
  hasOne(ShiftItemProductHaccpReview)
  hasMany(ShiftItemVisualControl)
  hasOne(ShiftItemQualityManagement)
```

**State lifecycle:** `scheduled → production → prove → completed`

Key methods:
- `complete()` — delegates to `CompleteShiftHelper`, creates `OrderProduct` records and warehouses them
- `isHaccpReviewed()` — checks `ShiftItemProductHaccpReview`
- `hasVisualControls()` — requires at least two `ShiftItemVisualControl` records
- `recalculateCosts()` — rebuilds `total_costs` JSON via `ShiftItemCostsHelper`
- `getSchedulerData*()` — returns data for the calendar scheduler view

`boot()` handles auto-generating `ShiftEmployee` records and `ShiftItemPackaging` entries on save.

#### `ShiftEmployee`
Assignment of an employee to a work step within a shift. Tracks work times.

```
shift_employees
  id, shift_item_id, employee_id, work_step_id, work_time (JSON)

relationships:
  hasOne(ShiftItem)   via id ← shift_item_id
  hasOne(Employee)    via id ← employee_id
  hasOne(WorkStep)    via id ← work_step_id
```

Accessors: `getWorkTimeStringAttribute()`, `getWorkTimeArrayAttribute()`, `getWorkTimeInMinutesAttribute()`.

#### `OrderProduct`
A pallet/batch of finished product created when a `ShiftItem` is completed. This becomes a warehouseable and shippable item.

```
order_products
  id, shift_item_id, pallet_type_id, amount, creator_id, ...

relationships:
  morphOne(WarehouseItem, 'item')  — creates a warehouse stock record
  belongsTo(PalletType)
  hasOne(User)    via id ← creator_id
  belongsTo(ShiftItem)  via shift_item_id
```

Implements `StorableInterface` and `SaleableInterface`. `getStorageDetails()` returns the JSON details stored on `WarehouseItem` (charge, mhd, delivery_slip from the parent ShiftItem).

#### `ShiftType`
Lookup: `early`, `late`, `night`.

```
relationships:
  belongsTo(ShiftItem)  via id ← shift_type_id  (inverse lookup)
```

Static `getCurrentShift()` returns the active shift type based on current time.

#### `ShiftState`
Lookup: `scheduled`, `production`, `prove`, `completed`.

```
relationships:
  belongsTo(ShiftItem)  via id ← shift_item_id  (inverse lookup)
```

Static `getId($slug)` returns the ID for a given slug.

#### `SchedulerWeek`
Calendar week helper — no Eloquent relationships. `getSchedulableData()` assembles `ShiftItem`, `GoodsIn`, and `GoodsOut` records for the week view.

---

### 3.7 Shift Item — Production Detail

All models in this group belong to a `ShiftItem` and record what happened during production.

#### `ShiftItemMixture` / `ShiftItemMixtureEntry`
One mixture batch (a physical bowl/tub of ingredients) and its individual ingredient lines.

```
shift_item_mixtures:        id, shift_item_id, user_id, amount
shift_item_mixture_entries: id, shift_item_mixture_id, article_name_id, supplier_id,
                             planned_amount_per_mixture, is_auto_generated

ShiftItemMixture:
  belongsTo(ShiftItem)
  hasMany(ShiftItemMixtureEntry)
  belongsTo(User)

ShiftItemMixtureEntry:
  belongsTo(ShiftItemMixture)
  belongsTo(Supplier)
  belongsTo(ArticleName)
```

`is_auto_generated` marks entries created automatically from the recipe (as opposed to manually added). `getObtainedWeightAttribute()` sums allocated warehouse weight.

Each entry implements `AllocatorInterface` — has `getFrontendId()`, `allocatorLabel()`, `getAllocatorUrl()` for the warehouse allocation UI.

#### `ShiftItemFruit` / `ShiftItemFruitEntry`
Same pattern as mixtures but for fill-fruit containers.

```
ShiftItemFruit:
  belongsTo(ShiftItem)
  hasMany(ShiftItemFruitEntry)
  belongsTo(User)

ShiftItemFruitEntry:
  belongsTo(ShiftItemFruit)
  belongsTo(Supplier)
  belongsTo(ArticleName)
```

#### `ShiftItemBrine`
A brine allocation line for the shift.

```
shift_item_brines: id, shift_item_id, article_name_id, supplier_id, amount

relationships:
  belongsTo(ShiftItem)
  belongsTo(ArticleName)
  belongsTo(Supplier)
```

Implements `AllocatorInterface`.

#### `ShiftItemPackaging`
A packaging material line for the shift. Auto-generated from `ProductPackagingArticle` on ShiftItem creation.

```
shift_item_packagings: id, shift_item_id, article_name_id, supplier_id, article_id

relationships:
  belongsTo(ShiftItem)
  belongsTo(ArticleName)
  belongsTo(Supplier)
  belongsTo(Article)
```

#### `ShiftItemSemiFinishedProductMixture` / `ShiftItemSemiFinishedProductMixtureEntry`
Batches of semi-finished products (sub-assemblies) used in production. Same pattern as mixtures.

```
ShiftItemSemiFinishedProductMixture:
  belongsTo(ShiftItem)
  hasMany(ShiftItemSemiFinishedProductMixtureEntry)
  belongsTo(User)

ShiftItemSemiFinishedProductMixtureEntry:
  belongsTo(ShiftItemSemiFinishedProductMixture)
  belongsTo(Product)    — the semi-finished product being consumed
```

#### `ShiftItemWeighting`
A single weight measurement event during the shift.

```
relationships:
  belongsTo(ShiftItem)
  belongsTo(ShiftItemWeightingType)
  belongsTo(User)
```

#### `ShiftItemWeightingType`
Classification of weighting checks.

```
relationships:
  hasMany(ShiftItemWeighting)
```

#### `ShiftItemSample`
A reserve sample collected during the shift.

```
relationships:
  belongsTo(ShiftItem)
```

#### `ShiftItemRework`
Links a `ShiftItem` to a `WarehouseItem` that is being consumed as rework input.

```
relationships:
  belongsTo(ShiftItem)
  belongsTo(WarehouseItem)
  belongsTo(User)
```

#### `ProductionRework`
A `WarehouseItem` of failed/rework product that was produced from a shift. Implements `StorableInterface` and `SaleableInterface` — can be warehoused and shipped.

```
production_reworks: id, shift_id, product_id, article_name_id, user_id,
                    original_weight, new_weight, amount, ...

relationships:
  morphOne(WarehouseItem, 'item')
  belongsTo(ShiftItem)   via shift_id
  belongsTo(User)
  belongsTo(ArticleName)
```

`getNextFreeSlotForRework()` finds the designated rework warehouse slot.

#### `ShiftItemDocumentation`
The completed documentation record for a finished shift. Created when a shift moves to `prove` state.

```
relationships:
  belongsTo(ShiftItem)
```

`createLinkedArticles()` copies used `GoodsInArticle` references from shift allocations into `ShiftItemDocumentationArticle` records. `completed()` marks the shift as fully documented.

#### `ShiftItemDocumentationArticle`
An article used in the shift, recorded for the documentation.

```
relationships:
  belongsTo(ArticleName)
  belongsTo(ShiftItem)
  hasMany(ShiftItemDocumentationArticleGoodsInArticle)
```

Implements `AllocatorInterface`.

#### `ShiftItemDocumentationArticleGoodsInArticle`
Links a documentation article to the specific `GoodsInArticle` batch it came from (traceability pivot).

```
relationships:
  belongsTo(ShiftItemDocumentationArticle)
  belongsTo(GoodsInArticle)
```

#### `ShiftItemDocumentationEmployee`
An employee participation record in the shift documentation.

```
relationships:
  belongsTo(Employee)
  belongsTo(ShiftItemDocumentationEmployeeType)
  belongsTo(ShiftItem)
  belongsTo(WorkStep)
```

#### `ShiftItemDocumentationCommentType`
A comment category that can be attached to a shift.

```
relationships:
  belongsToMany(ShiftItem)  via pivot (with timestamps)
```

---

### 3.8 Goods In

#### `GoodsIn`
A supplier delivery event.

```
goods_ins: id, supplier_id, status_id, delivery_date, planned_delivery_date,
           delivery_slip, comment, order_id (nullable)

relationships:
  belongsTo(GoodsInLog)   via id ← goods_in_id  (audit log back-ref)
  belongsTo(Order)
  belongsTo(Supplier)
  hasOne(GoodsInStatus)   via id ← status_id
  hasMany(GoodsInArticle) (with article.articleName.subType)
  belongsToMany(Article)  via goods_in_articles pivot
  hasOne(GoodsInHaccp)
```

State machine via `setStatus($code)` and `hasStatus($code)`. Codes: `open`, `warehoused`, `completed`. All transitions are logged to `GoodsInLog`.

`hasUnallocatedArticles()` checks if any `GoodsInArticle` is not yet warehoused.
`getSchedulerData*()` provides calendar scheduler data.

#### `GoodsInArticle`
One article line within a delivery. Becomes a `WarehouseItem` when warehoused.

```
goods_in_articles: id, goods_in_id, article_id, delivered_quantity,
                   amount_of_units, mhd, units_per_storage_area, is_warehoused

relationships:
  hasOne(Article)   via id ← article_id
  hasOne(GoodsIn)   via id ← goods_in_id
  morphMany(WarehouseItem, 'item')   — creates warehouse stock records
```

Implements `StorableInterface`. `getStorageDetails()` returns JSON for the `WarehouseItem.details` column (delivery_slip, mhd, article_number, supplier).

`tryToDelete()` / `tryToReset()` guard against deletion when allocations exist.

#### `GoodsInStatus`
Lookup: `open`, `warehoused`, `completed`.

```
relationships:
  belongsTo(GoodsIn)  via id ← status_id
```

Static `getStatus($code)` returns the status record by code string.

#### `GoodsInHaccp`
Quality check record attached to one `GoodsIn`.

```
goods_in_haccps: id, goods_in_id, supplier_id, user_id, delivery_slip,
                 view_control (JSON), temperature_cargo, temperature_between_goods,
                 bio (JSON)

relationships:
  belongsTo(GoodsIn)
  belongsTo(Supplier)
  belongsTo(User)
```

`isBio()` checks the `bio` JSON field for organic certification. `getViewControlAttribute()` decodes the JSON.

#### `GoodsInLog`
Append-only audit trail for `GoodsIn` state changes.

```
goods_in_logs: id, goods_in_id, user_id, action, description, created_at

relationships:
  hasOne(GoodsIn)  via id ← goods_in_id
  hasOne(User)     via id ← user_id
```

Static `log(GoodsIn $goodsIn, $action, $description)` creates the entry.

---

### 3.9 Goods Out

#### `GoodsOut`
A customer shipment.

```
goods_outs: id, customer_address_id, forwarder_id, goods_out_status_id,
            ht_sender_name_id, delivery_slip, collection_at, delivery_at,
            customer_order_number

relationships:
  hasOne(GoodsOutStatus)   via id ← goods_out_status_id
  hasOne(Forwarder)        via id ← forwarder_id
  hasMany(GoodsOutLog)
  hasOne(HtSenderName)     via id ← ht_sender_name_id
  belongsTo(CustomerAddress)
  hasMany(GoodsOutProduct) (ordered by sequence_number)
  hasOne(GoodsOutHaccp)
```

Virtual `getCustomerAttribute()` navigates `customerAddress.customer`. State changes are logged to `GoodsOutLog`.

`hasUnallocatedProducts()` checks if any product line lacks warehouse allocation.
`flatAllocatedItemsForDeliverySlip()` and `palletSeperatedData()` build the data structure for PDF generation.

#### `GoodsOutProduct`
One product line on a shipment. The shipped item is polymorphic (`saleable`).

```
goods_out_products: id, goods_out_id, saleable_id, saleable_type, pallet_type_id,
                    ordered_amount, units_per_pallet, is_external, sequence_number

relationships:
  belongsTo(GoodsOut)
  morphTo('saleable')   — resolves to OrderProduct, GoodsInArticle, or ProductionRework
  belongsTo(PalletType)
```

Implements `AllocatorInterface` (via `WarehouseItemAllocatorTrait`). `registerPallets()` splits allocations into pallets based on `units_per_pallet` and whether the pallet type is mixable.

#### `GoodsOutStatus`
Lookup slugs: `open`, `packed`, `completed`.

```
relationships:
  belongsTo(GoodsOut)  via id ← status_id
```

#### `GoodsOutHaccp`
Quality check before shipment.

```
goods_out_haccps: id, goods_out_id, customer_id, user_id, delivery_slip,
                  view_control (JSON), temperature_cargo, bio (JSON)

relationships:
  belongsTo(GoodsOut)
  belongsTo(Customer)
  belongsTo(User)
```

#### `GoodsOutLog`
Audit trail for shipment state changes.

```
relationships:
  belongsTo(GoodsOut)
  belongsTo(User)
```

Static `log(GoodsOut $goodsOut, $action, $description)` creates the entry.

#### `CollectivePickup`
A multi-customer group pickup event.

```
relationships:
  belongsTo(Forwarder)
  hasMany(CollectivePickupItem)
  hasOne(CollectivePickupHaccp)
```

`getGoodsOuts()` collects the `GoodsOut` records from all items.

#### `CollectivePickupItem`
One shipment within a collective pickup.

```
relationships:
  hasOne(CollectivePickup)
  belongsTo(GoodsOut)
```

#### `CollectivePickupHaccp`
Quality check for a collective pickup.

```
relationships:
  belongsTo(CollectivePickup)
  belongsTo(User)
```

---

### 3.10 Warehouse

#### `Warehouse`
A named physical warehouse. `is_external` flag marks offsite cold stores.

```
warehouses: id, slug, name, sort_number, is_external

relationships:
  hasMany(WarehouseRow)
  hasManyThrough(WarehouseColumn, WarehouseRow)
```

#### `WarehouseRow`
A row/section within a warehouse.

```
relationships:
  hasMany(WarehouseColumn)  (ordered by sort_number)
  belongsTo(Warehouse)      via warehouse_id
```

#### `WarehouseColumn`
A shelving unit in a row.

```
relationships:
  hasMany(WarehouseSlot)
  belongsTo(WarehouseRow)   via warehouse_row_id
```

`addSlot($name)` creates a slot in this column.

#### `WarehouseSlot`
A physical storage position. One slot holds many `WarehouseItem` records.

```
relationships:
  hasMany(WarehouseItem)
  belongsTo(WarehouseColumn)     via warehouse_column_id
  belongsTo(WarehouseItemBlock)  via id ← warehouse_slot_id  (if blocked)
```

Static `nextReworkSlot()` finds the designated rework storage slot.

#### `WarehouseItem`
A stock position — the central inventory record. Polymorphic: the actual item can be a `GoodsInArticle`, `OrderProduct`, or `ProductionRework`.

```
warehouse_items: id, warehouse_slot_id, item_id, item_type, amount, reserved, blocked

relationships:
  morphTo('item')           — GoodsInArticle | OrderProduct | ProductionRework
  hasMany(WarehouseLogEntry)
  hasOne(WarehouseSlot)     via id ← warehouse_slot_id
  hasMany(WarehouseItemAllocation)
```

Constants: `STORABLE_TYPE_ARTICLE`, `STORABLE_TYPE_PRODUCT`, `STORABLE_TYPE_REWORK`.

`getDetailsAttribute()` delegates to `item->getStorageDetails()` which returns a JSON object (delivery_slip, mhd, charge, article_number, etc.). `amountMinusAllocationAmounts()` returns available (unallocated) stock. Cache management via `reloadCache()` / `removeFromCache()`.

#### `WarehouseItemAllocation`
Records a partial or full allocation of a `WarehouseItem` to an allocator (a `ShiftItemMixtureEntry`, `ShiftItemPackaging`, `GoodsOutProduct`, etc.).

```
warehouse_item_allocations: id, warehouse_item_id, allocator_id, allocator_type,
                             amount, old_amount

relationships:
  morphTo('allocator')        — the model that holds the allocation
  belongsTo(WarehouseItem)
```

`old_amount` stores the amount before the last modification — enables FIFO tracking and PDF generation showing original vs. remaining quantities.

`takeOutOfWarehouse($user)` removes the allocated stock from the warehouse (decrements `WarehouseItem.amount`). `transferToWarehouse(Warehouse $warehouse)` moves to a different warehouse.

#### `WarehouseItemBlock`
Quarantine record for a warehouse slot.

```
relationships:
  hasOne(WarehouseItem)
```

#### `WarehouseLogEntry`
Append-only audit record for every stock movement.

No declared Eloquent relationships — written via static helper.

#### `WarehouseRemoval`
Records of deliberate stock removal (write-offs).

No declared Eloquent relationships.

---

### 3.11 HACCP & Quality

#### `ShiftItemProductHaccp`
One HACCP measurement event during a production shift. Multiple records per `ShiftItem` (e.g. hourly checks).

```
shift_item_product_haccps: id, shift_item_id, user_id, approved_by_id, approved_time,
  weighing_amount, weighing_value, weighing_packaging,
  temperature, is_damaged,
  metal_fe, metal_fe2, metal_nonfe, metal_sis,
  ph, oxigen, length, width, height, diameter,
  deep_fryer_polarity, time, comment,
  weighing_breading, weighing_cheese, weighing_fruit, ...
```

No declared Eloquent relations — belongs to `ShiftItem` via FK. Accessed via `ShiftItem::shiftItemProductHaccps()`.

#### `ShiftItemProductHaccpReview`
One review/approval record per `ShiftItem`. `isReviewed()` checks completeness.

No declared Eloquent relations — accessed via `ShiftItem::shiftItemProductHaccpReview()`.

#### `ShiftItemVisualControl`
A visual inspection event.

```
shift_item_visual_controls: id, shift_item_id, user_id, type, time,
  parts_without_damage, knifes_without_damage, hygiene_acceptable, sieve_control
```

No declared Eloquent relations — accessed via `ShiftItem::shiftItemVisualControls()`. `ShiftItem::hasVisualControls()` requires at least two records.

#### `ShiftItemQualityManagement`
One QA checklist per `ShiftItem`.

```
shift_item_quality_managements: id, shift_item_id,
  machine_hygiene, employee_hygiene, allergenic_management, foreign_body_management,
  labeling, sieve, eject_checkweighter, bandstop_metal
```

No declared Eloquent relations — accessed via `ShiftItem::shiftItemQualityManagement()`.

#### `MhdTasting`
Shelf-life tasting record. Standalone — not related to any shift.

---

### 3.12 Specifications

#### `Specification`
A versioned product specification sheet with structured JSON data.

```
specifications: id, product_id, version, details (JSON)

relationships:
  belongsTo(Product)
  hasOne(SpecificationTemplate)
```

The `details` JSON contains 10 sections: product info, packaging dimensions, sensoric, microbiologic, nutrition, allergenics (14 types), claims, ingredients, and changes. `getDetail($key)` extracts a single section. Static `round($type, $value)` applies food-label rounding rules.

#### `SpecificationTemplate`
A reusable starting template for a specification.

```
relationships:
  belongsTo(Specification)
```

---

### 3.13 Cost & Evaluation

#### `FixedCost`
A periodic fixed cost entry (e.g. rent, leasing) with a date range.

No declared Eloquent relationships.

Accessors: `getDateFromGermanAttribute()`, `getDateToGermanAttribute()`.

#### `EvaluationFixedCost`
The system-wide fixed cost setting used in profitability calculations. Stored as a single-row configuration.

Static methods: `setPriceInEuro($value)`, `getPriceInEuro()`. Accessor `getPriceInEuroAttribute()` converts from cent.

---

### 3.14 Auxiliary / Lookup Tables

| Model | Purpose |
|---|---|
| `PalletType` | Pallet definitions: name, `is_mixable`, color. Used by `Order`, `OrderProduct`, `GoodsOutProduct` |
| `LegalForm` | Company legal form (GmbH, etc.) for `Supplier` and `Customer` |
| `HtSenderName` | Branded sender identity for HT labels on `GoodsOut` |
| `LastUpdateLog` | Tracks database migration/update events. Static helpers update warehouse valuation caches |
| `DownloadLog` | Audit trail for file downloads. Polymorphic `entity` (any model) and polymorphic `user` |

---

## 4. Polymorphic Relationships

Three polymorphic patterns are used throughout the system:

### 4.1 `WarehouseItem.item` — Storable items

A `WarehouseItem` record can hold any of three item types:

| `item_type` constant | Model | When created |
|---|---|---|
| `STORABLE_TYPE_ARTICLE` | `GoodsInArticle` | When a goods-in article is warehoused |
| `STORABLE_TYPE_PRODUCT` | `OrderProduct` | When a completed shift is warehoused |
| `STORABLE_TYPE_REWORK` | `ProductionRework` | When rework product is set aside |

All three implement `StorableInterface` with `getStorageDetails(WarehouseItem $parent)` which returns the JSON persisted in `WarehouseItem` (delivery_slip, mhd, charge, article_number, supplier).

### 4.2 `GoodsOutProduct.saleable` — Shippable items

A `GoodsOutProduct` can ship any of three saleable types:

| `saleable_type` | Model | What it ships |
|---|---|---|
| `OrderProduct` class | `OrderProduct` | Finished production batches |
| `GoodsInArticle` class | `GoodsInArticle` | Raw articles sold directly |
| `ProductionRework` class | `ProductionRework` | Reworked product |

All three implement `SaleableInterface`.

### 4.3 `WarehouseItemAllocation.allocator` — Allocation owners

An allocation belongs to whichever model "used" the stock:

| `allocator_type` | Model |
|---|---|
| `ShiftItemMixtureEntry` | Ingredient consumed in a mixture |
| `ShiftItemFruitEntry` | Fruit consumed |
| `ShiftItemBrine` | Brine consumed |
| `ShiftItemPackaging` | Packaging material consumed |
| `ShiftItemSemiFinishedProductMixtureEntry` | Semi-finished product consumed |
| `GoodsOutProduct` | Finished product shipped |

### 4.4 `DownloadLog.entity` / `.user`
Both polymorphic — `entity` points to the downloaded record, `user` points to the downloading user (unusual: both sides are morphTo).

---

## 5. Routes & Controllers

### 5.1 Route File Structure

```
routes/
  desktop/
    web.php              — root file; wraps all desktop groups in 'auth' middleware
    modules/
      dashboard.php
      production.php     — includes shiftItem/* sub-files programmatically
      goodsIn.php
      goodsOut.php
      warehouse.php
      evaluation.php     — additionally protected by 'manager-or-higher'
      settings.php       — additionally protected by 'manager-or-higher'
      pdf.php
      excel.php
      shiftItem/         — one file per ShiftItem sub-resource
        brines.php, documentation.php, employees.php, fruits.php,
        gas.php, haccp.php, mixtures.php, packaging.php,
        qualityManagement.php, rework.php, sample.php,
        semiFinishedProduct.php, storedProduct.php, visualControl.php,
        waste.php, weighting.php
  tablet/
    web.php
    modules/
      shiftOverview.php
      warehousing.php
  shared/web.php
  api.php
```

Desktop `web.php` registers six top-level route groups, each with its own prefix, named prefix, and controller namespace:

| Group prefix | Named prefix | Namespace | Extra middleware |
|---|---|---|---|
| `/` | `dashboard.` | `Dashboard` | — |
| `goodsIn` | `goodsIn.` | `GoodsIn` | — |
| `goodsOut` | `goodsOut.` | `GoodsOut` | — |
| `warehouse` | `warehouse.` | `Warehouse` | — |
| `production` | `production.` | `Production` | — |
| `evaluation` | `evaluation.` | `Evaluation` | `manager-or-higher` |
| `settings` | `settings.` | `Settings` | `manager-or-higher` |

PDF and Excel route groups sit outside the `auth` middleware group (publicly accessible print/download endpoints).

---

### 5.2 Dashboard

**File:** `modules/dashboard.php`  
**Namespace:** `Dashboard`  
**Named prefix:** `dashboard.`

| Method | URI | Controller | Name |
|---|---|---|---|
| GET | `/` | `DashboardOverviewController@index` | `dashboardOverview.index` |

The `DashboardOverviewController` loads the current week's `ShiftItem`, `GoodsIn`, and `GoodsOut` records for the scheduler calendar view.

---

### 5.3 Production Module

**File:** `modules/production.php`  
**Namespace:** `Production`  
**Named prefix:** `production.`

#### Recipes

| Method | URI | Controller@Method | Name |
|---|---|---|---|
| GET | `recipes` | `RecipeController@index` | `recipes.index` |
| GET | `recipe/create` | `RecipeController@create` | `recipes.create` |
| GET | `recipe/copy/{recipe}` | `RecipeController@copy` | `recipes.copy` |
| GET | `recipe/edit/{recipe}` | `RecipeController@edit` | `recipes.edit` |
| GET | `recipe/delete/{recipe}` | `RecipeController@destroy` | `recipes.destroy` |
| POST | `recipe` | `RecipeController@store` | `recipes.store` |
| POST | `recipe/comment/{recipe}` | `RecipeController@updateComment` | `recipes.updateComment` |
| POST | `recipe/{recipe}` | `RecipeController@update` | `recipes.update` |

`copy` clones the recipe and all its `RecipeArticle` and `RecipeProduct` children.

Recipe article CRUD is served through the **API routes** (see §5.12) — `POST /api/create/recipeArticle/ingredients/{recipe}`, etc.

#### Products

| Method | URI | Controller@Method | Name |
|---|---|---|---|
| GET | `products/` | `ProductController@index` | `products.index` |
| GET | `products/archived` | `ProductController@archived` | `products.archived` |
| GET | `products/{product}` | `ProductController@show` | `products.show` |
| GET | `product/create` | `ProductController@create` | `products.create` |
| GET | `product/edit/{product}` | `ProductController@edit` | `products.edit` |
| POST | `product/` | `ProductController@store` | `products.store` |
| POST | `product/{product}` | `ProductController@update` | `products.update` |
| POST | `product/clone/{product}` | `ProductController@cloneProduct` | `products.cloneProduct` |
| DELETE | `product/{product}` | `ProductController@destroy` | `products.destroy` |
| GET | `product/fetch/{product}` | `ProductController@fetch` | `products.fetch` |
| GET | `product/fetchByNumber/{n}` | `ProductController@fetchByNumber` | `products.fetchByNumber` |
| POST | `product/set-price/{product}` | `ProductController@setPrice` | `products.set-price` |
| POST | `product/update-shift-capacity/{product}` | `ProductController@updateShiftCapacity` | `products.updateShiftCapacity` |
| POST | `product/upload-photo/{product}` | `ProductController@uploadPhotoFile` | `products.uploadPhotoFile` |

`cloneProduct` duplicates the product, its `ProductHaccp` (via `cloneFromExistingProduct`), `ProductPackagingArticle`, and `ProductWorkStep` records.

#### Product Sub-resources

| Method | URI | Controller@Method | Name |
|---|---|---|---|
| POST | `productPackaging/store/{product}` | `ProductPackagingController@store` | `productPackagings.store` |
| POST | `productPackaging/update/{ppa}` | `ProductPackagingController@update` | `productPackagings.update` |
| GET | `productPackaging/destroy/{product}/{ppa?}` | `ProductPackagingController@destroy` | `productPackagings.destroy` |
| POST | `productWorkStep/store/{product}` | `ProductWorkStepController@store` | `productWorkSteps.store` |
| GET | `productWorkStep/destroy/{product}/{step?}` | `ProductWorkStepController@destroy` | `productWorkSteps.destroy` |
| GET | `product-haccp/fetch/{product}` | `ProductHaccpController@fetch` | `productHaccp.fetch` |
| POST | `product-haccp/update/{productHaccp}` | `ProductHaccpController@update` | `productHaccp.update` |
| GET | `product-default-loss/fetch-by-product/{product}` | `ProductDefaultLossController@fetchByProduct` | `productDefaultLoss.fetchByProduct` |
| POST | `product-default-loss/store` | `ProductDefaultLossController@store` | `productDefaultLoss.store` |
| POST | `product-default-loss/update/{pdl}` | `ProductDefaultLossController@update` | `productDefaultLoss.update` |
| GET | `product-default-loss/destroy/{pdl}` | `ProductDefaultLossController@destroy` | `productDefaultLoss.destroy` |

#### Specifications

| Method | URI | Controller@Method | Name |
|---|---|---|---|
| GET | `specifications/` | `SpecificationController@index` | `specifications.index` |
| GET | `specifications/create` | `SpecificationController@create` | `specifications.create` |
| POST | `specifications/store` | `SpecificationController@store` | `specifications.store` |
| POST | `specifications/update/{spec}` | `SpecificationController@update` | `specifications.update` |
| GET | `specifications/edit/{spec}` | `SpecificationController@edit` | `specifications.edit` |
| GET | `specifications/fetch/{spec}` | `SpecificationController@fetch` | `specifications.fetch` |
| GET | `specifications/load-from-product/{product}` | `SpecificationController@loadFromProduct` | `specifications.loadFromProduct` |
| GET | `specifications/load-from-template/{template}` | `SpecificationController@loadFromTemplate` | `specifications.loadFromTemplate` |
| GET | `specification-templates/fetch-all` | `SpecificationTemplateController@fetchAll` | `specificationTemplates.fetchAll` |

`loadFromProduct` pre-fills the specification form from the product's current data. `fetch` and `fetchAllVersions` return JSON for the Vue.js form.

#### Orders

| Method | URI | Controller@Method | Name |
|---|---|---|---|
| GET | `orders/` | `OrderController@index` | `orders.index` |
| GET | `orders/not-confirmed` | `OrderController@notConfirmed` | `orders.notConfirmed` |
| GET | `orders/confirmed` | `OrderController@confirmed` | `orders.confirmed` |
| GET | `orders/finished` | `OrderController@finished` | `orders.finished` |
| GET | `orders/planning` | `OrderController@planning` | `orders.planning` |
| GET | `orders/shift-planning` | `OrderController@shiftPlanning` | `orders.shiftPlanning` |
| GET | `orders/show/{order}` | `OrderController@show` | `orders.show` |
| GET | `orders/create` | `OrderController@create` | `orders.create` |
| POST | `orders/` | `OrderController@store` | `orders.store` |
| POST | `orders/{order}` | `OrderController@update` | `orders.update` |
| GET | `orders/destroy/{order}` | `OrderController@destroy` | `orders.destroy` |
| POST | `orders/auto-update-shifts` | `OrderController@autoUpdateShifts` | `orders.autoUpdateShifts` |
| POST | `orders/auto-create-semi-finished` | `OrderController@autoCreateSemiFinishedProducts` | `orders.autoCreateSemiFinishedProducts` |
| GET | `orders/rest-amount/{order}` | `OrderController@restAmount` | `orders.rest-amount` |
| GET | `orders/update-sort-number/{order}/{n}` | `OrderController@updateSortNumber` | `orders.updateSortNumber` |

`autoUpdateShifts` synchronises shift dates/amounts when an order is replanned. `autoCreateSemiFinishedProducts` generates sub-orders for any semi-finished products the main product requires.

#### Shifts

| Method | URI | Controller@Method | Name |
|---|---|---|---|
| GET | `shifts/` | `ShiftController@index` | `shifts.index` |
| GET | `shifts/in-documentation` | `ShiftController@inDocumentation` | `shifts.inDocumentation` |
| GET | `shifts/fetch/{shift}` | `ShiftController@fetch` | `shifts.fetch` |
| GET | `shifts/fetchAll/{order}` | `ShiftController@fetchAll` | `shifts.fetchAll` |
| GET | `shifts/finished` | `ShiftController@finished` | `shifts.finished` |
| GET | `shifts/delete/{shift}` | `ShiftController@destroy` | `shifts.destroy` |
| POST | `shifts/` | `ShiftController@store` | `shifts.store` |
| POST | `shifts/update/{shiftItem}` | `ShiftController@update` | `shifts.update` |
| POST | `shifts/assignemployee/{shiftEmployee}` | `ShiftController@assignEmployee` | `shifts.assignEmployee` |

#### ShiftItem (main entry points)

| Method | URI | Controller@Method | Name |
|---|---|---|---|
| GET | `shift-item/{shiftItem}` | `ShiftItemController@index` | `shiftItem.index` |
| GET | `shift-item/fetch/{shiftItem}` | `ShiftItemController@fetch` | `shiftItem.fetch` |
| GET | `shift-item/start-production/{shift}` | `ShiftItemController@startProduction` | `shiftItem.startProduction` |
| GET | `shift-item/start-documentation/{shift}` | `ShiftItemController@startDocumentation` | `shiftItem.startDocumentation` |
| GET | `shift-item/completed/{shiftItem}` | `DocumentationController@complete` | `shiftItem.complete` |
| GET | `shift-item/edit/{shiftItem}` | `ShiftItemController@edit` | `shiftItem.edit` |
| GET | `shift-item/recalculate-costs/{shiftItem}` | `ShiftItemController@recalculateCosts` | `shiftItem.recalculateCosts` |
| GET | `shift-item/take-allocations/{shiftItem}` | `ShiftItemController@takeAllocationsOutOfWarehouse` | `shiftItem.takeAllocationsOutOfWarehouse` |

`startProduction` transitions the shift from `scheduled` → `production` and records `start_time`. `startDocumentation` transitions `production` → `prove`. `complete` transitions `prove` → `completed` via `CompleteShiftHelper`.

#### Traceability

| Method | URI | Name |
|---|---|---|
| GET | `trace/semi-finished-products` | `trace.semiFinishedProducts` |
| POST | `trace/semi-finished-products/fetch-possible` | `trace.fetchPossibleSemiFinishedProducts` |
| POST | `trace/semi-finished-products/fetch-usage` | `trace.fetchSemiFinishedProductUsage` |
| GET | `trace/rework` | `trace.rework` |
| POST | `trace/rework` | `trace.reworkTrace` |

---

### 5.4 ShiftItem Sub-routes

All sub-routes are registered under `shift-item/{resource}/` using a loop in `production.php`:

```php
foreach ($shiftItemRoutes as $shiftItemRoute) {
    Route::group(['prefix' => kebab_case($shiftItemRoute), 'as' => $shiftItemRoute.'.', 'namespace' => 'ShiftItem'], function() {
        require 'shiftItem/' . $shiftItemRoute . '.php';
    });
}
```

Each sub-resource follows the same allocation pattern: fetch current state (GET), create new entry (POST store), allocate from warehouse (POST allocate), destroy (GET destroy).

#### Mixtures (`shiftItem.mixtures.*`)

| Method | URI | Controller@Method | Purpose |
|---|---|---|---|
| GET | `mixtures/{shiftItem}` | `MixturesController@index` | List all mixture batches |
| GET | `mixtures/show/{shiftItemMixture}` | `MixturesController@show` | Single batch detail |
| GET | `mixtures/load-entries/{shiftItemMixture}` | `MixturesController@loadEntries` | Entries for a batch |
| POST | `mixtures/store/{shiftItem}` | `MixturesController@store` | Create a new mixture batch |
| POST | `mixtures/add/{shiftItemMixture}` | `MixturesController@add` | Add entry to batch |
| POST | `mixtures/allocate/{shiftItemMixtureEntry}` | `MixturesController@allocate` | Allocate from warehouse |
| GET | `mixtures/destroy/{shiftItemMixture}` | `MixturesController@destroy` | Delete batch |
| GET | `mixtures/destroy-entry/{entry}` | `MixturesController@destroyEntry` | Delete one entry |
| GET | `mixtures/recipe-description/{shiftItem}` | `MixturesController@recipeDescription` | Recipe amounts for UI |
| GET | `mixtures/possible-articles` | `MixturesController@articles` | Articles for manual add |

`allocate` creates a `WarehouseItemAllocation` linking a warehouse stock record to the `ShiftItemMixtureEntry`.

#### Fruits (`shiftItem.fruits.*`)
Identical pattern to mixtures. Controller: `FruitsController`. Models: `ShiftItemFruit` / `ShiftItemFruitEntry`.

#### Semi-finished Products (`shiftItem.semiFinishedProduct.*`)
Identical pattern. Controller: `SemiFinishedProductsController`. Models: `ShiftItemSemiFinishedProductMixture` / `ShiftItemSemiFinishedProductMixtureEntry`.

#### Brines (`shiftItem.brines.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `brines/{shiftItem}` | List brine lines |
| GET | `brines/possible-brines/{shiftItem}` | Brines from recipe |
| GET | `brines/fetch/{brineType}` | Articles for a brine sub-type |
| POST | `brines/add/{shiftItem}` | Add brine line manually |
| POST | `brines/allocate/{shiftItemBrine}` | Allocate from warehouse |
| POST | `brines/add-allocations/{shiftItemBrine}` | Batch allocate |
| GET | `brines/destroy/{shiftItemBrine}` | Delete line |

#### Packaging (`shiftItem.packaging.*`)
Same structure as brines. Routes: `possible-packagings`, `fetch/{packagingType}`, `add`, `allocate`, `add-allocations`, `reload-planned-amount`, `destroy`.

#### Employees (`shiftItem.employees.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `employees/{shiftItem}` | List shift employees |
| GET | `employees/coreData` | All employees + work steps |
| POST | `employees/{shiftItem}` | Add employee to shift |
| POST | `employees/update/{shiftEmployee}` | Update work time |
| GET | `employees/destroy/{shiftEmployee}` | Remove |

#### HACCP (`shiftItem.haccp.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `haccp/fetch/{shiftItem}` | Load HACCP spec + existing measurements |
| POST | `haccp/store/{shiftItem}` | Save a HACCP measurement |
| POST | `haccp/review/{shiftItem}` | Mark HACCP as reviewed |
| GET | `haccp/is-reviewed/{shiftItem}` | Check review status |
| GET | `haccp/fetch-review/{shiftItem}` | Fetch review record |

`fetch` returns the `ProductHaccp` template and the list of existing `ShiftItemProductHaccp` records so the frontend knows which fields to show and what values are already recorded.

#### Visual Control (`shiftItem.visualControl.*`)

| Method | URI | Purpose |
|---|---|---|
| POST | `visual-control/create/{shiftItem}` | Record a visual inspection |
| GET | `visual-control/has-begin-control/{shiftItem}` | Check for start-of-shift inspection |
| GET | `visual-control/has-end-control/{shiftItem}` | Check for end-of-shift inspection |

A shift requires one inspection of `type=begin` and one of `type=end`.

#### Quality Management (`shiftItem.qualityManagement.*`)

| Method | URI | Purpose |
|---|---|---|
| POST | `quality-management/create/{shiftItem}` | Create/update QA checklist |
| GET | `quality-management/fetch/{shiftItem}` | Load current checklist |

#### Sample (`shiftItem.sample.*`)

| Method | URI | Purpose |
|---|---|---|
| POST | `sample/create/{shiftItem}` | Record a reserve sample |
| GET | `sample/has-sample/{shiftItem}` | Check if sample exists |

#### Stored Product (`shiftItem.storedProduct.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `stored-product/{shiftItem}` | List produced pallets (OrderProduct) |
| POST | `stored-product/{shiftItem}` | Create a new pallet record |
| GET | `stored-product/destroy/{orderProduct}` | Remove a pallet |
| GET | `stored-product/fetch-pallet-types` | Available pallet types |

#### Rework (`shiftItem.rework.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `rework/{shiftItem}` | Overview of rework activity |
| GET | `rework/available` | Available rework stock in warehouse |
| GET | `rework/fetch-stored/{shiftItem}` | Rework produced in this shift |
| GET | `rework/fetch-used/{shiftItem}` | Rework consumed in this shift |
| POST | `rework/take/{shiftItem}` | Register rework being produced |
| POST | `rework/update-stored/{shiftItem}` | Update rework amount |
| GET | `rework/destroy/{productionRework}` | Delete rework record |
| GET | `rework/destroy-rework-shift-item/{shiftItemRework}` | Remove rework consumption link |

#### Waste (`shiftItem.waste.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `waste/{shiftItem}` | Current waste amounts |
| POST | `waste/{shiftItem}` | Save waste_mixture and waste_fruits values |

#### Weighting (`shiftItem.weighting.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `weighting/{shiftItem}` | List weight measurements |
| GET | `weighting/types` | Available weighting types |
| POST | `weighting/{shiftItem}` | Record a weight measurement |
| GET | `weighting/destroy/{weighting}` | Delete measurement |

#### Gas (`shiftItem.gas.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `gas/{shiftItem}` | Gas usage data |
| POST | `gas/{shiftItem}` | Save gas consumption readings |

#### Documentation (`shiftItem.documentation.*`)

| Method | URI | Purpose |
|---|---|---|
| GET | `documentation/summary/{shiftItem}` | Full documentation summary |
| GET | `documentation/amount-and-rework/{shiftItem}` | Produced amounts + rework |
| GET | `documentation/ingredients/{shiftItem}` | Article usage with sources |
| GET | `documentation/packagings/{shiftItem}` | Packaging usage |
| GET | `documentation/staff/{shiftItem}` | Employee hours |
| GET | `documentation/weightings/{shiftItem}` | Weight records |
| GET | `documentation/notes/{shiftItem}` | Comments |
| POST | `documentation/update-comment/{shiftItem}` | Save comment |
| POST | `documentation/add-ingredient/{shiftItem}` | Add article to documentation |

#### Production Step Subtitles

Status endpoints that return a subtitle string for each step tab in the UI, showing a summary (e.g. "3 Batches, 240 kg"):

`GET shift-item/{shiftItem}/production-step-subtitle/{step}` for: `weighting`, `waste`, `gas`, `employee`, `packaging`, `stored-product`, `mixture`, `semi-finished-products`, `fruits`, `rework`, `brines`, `haccp`, `comment`, `photos`.

---

### 5.5 Goods In Module

**File:** `modules/goodsIn.php`  
**Namespace:** `GoodsIn`  
**Named prefix:** `goodsIn.`

#### Suppliers

| Method | URI | Name |
|---|---|---|
| GET | `supplier/` | `supplier.index` |
| GET | `supplier/create` | `supplier.create` |
| GET | `supplier/fetch-all` | `supplier.fetchAllSuppliers` |
| GET | `supplier/show/{supplier}` | `supplier.show` |
| POST | `supplier/` | `supplier.store` |
| POST | `supplier/{supplier}` | `supplier.update` |
| DELETE | `supplier/destroy/{supplier}` | `supplier.destroy` |

#### Article Names

| Method | URI | Name |
|---|---|---|
| GET | `articleName/` | `articleName.index` |
| GET | `articleName/fetch-all` | `articleName.fetchAll` |
| GET | `articleName/fetch-article-name/{articleName}` | `articleName.fetchArticleName` |
| POST | `articleName/` | `articleName.store` |
| POST | `articleName/{articleName}` | `articleName.update` |
| DELETE | `articleName/{articleName}` | `articleName.destroy` |

#### Articles

| Method | URI | Name |
|---|---|---|
| GET | `article/` | `article.index` |
| GET | `article/fetch-all` | `article.fetchAll` |
| GET | `article/create` | `article.create` |
| GET | `article/edit/{article}` | `article.edit` |
| POST | `article/` | `article.store` |
| POST | `article/{article}` | `article.update` |
| GET | `article/delete/{article}` | `article.destroy` |
| GET | `article/{article}` | `article.show` |
| POST | `article/save-nutrition/{article}` | `article.saveNutrition` |
| POST | `article/save-allergenics/{article}` | `article.saveAllergenics` |
| POST | `article/upload-supplier-specification/{article}` | `article.uploadSupplierSpecification` |
| GET | `article/fetch-all-by-name-and-supplier/{articleName}/{supplier?}` | `article.fetchAllByNameAndSupplier` |

#### Goods In

| Method | URI | Name |
|---|---|---|
| GET | `goodsIn/` | `goodsIn.index` |
| GET | `goodsIn/open` | `goodsIn.open` |
| GET | `goodsIn/create` | `goodsIn.create` |
| GET | `goodsIn/edit/{goodsIn}` | `goodsIn.edit` |
| GET | `goodsIn/{goodsIn}` | `goodsIn.show` |
| GET | `goodsIn/show-details/{goodsIn}` | `goodsIn.showDetails` |
| POST | `goodsIn/` | `goodsIn.store` |
| POST | `goodsIn/{goodsIn}` | `goodsIn.update` |
| POST | `goodsIn/status/{goodsIn}` | `goodsIn.status` |
| POST | `goodsIn/receive/{goodsIn}` | `goodsIn.receive` |
| POST | `goodsIn/article/{goodsIn}` | `goodsIn.article.create` |
| DELETE | `goodsIn/destroy/{goodsIn}` | `goodsIn.destroy` |
| GET | `goodsIn/trace-article/{goodsInArticle}` | `goodsIn.trace-article` |
| GET | `goodsIn/change-article-trace/{a}/{b}/{date}` | `goodsIn.change-article-trace` |

`receive` confirms actual delivery quantities (updating `GoodsInArticle.delivered_quantity`). `status` transitions the `GoodsIn` to a new `GoodsInStatus`.

#### Goods In Articles

| Method | URI | Name |
|---|---|---|
| POST | `goodsInArticle` | `goodsInArticle.store` |
| POST | `goodsInArticle/{goodsInArticle}` | `goodsInArticle.update` |
| POST | `goodsInArticle/delivery/{goodsInArticle}` | `goodsInArticle.update` |
| DELETE | `goodsInArticle/{goodsInArticle}` | `goodsInArticle.destroy` |
| GET | `goodsInArticle/reset/{goodsInArticle}` | `goodsInArticle.reset` |
| POST | `goodsInArticle/update-price/{goodsInArticle}` | `goodsInArticle.updatePrice` |

`reset` unwares a warehoused article, removing its `WarehouseItem` record.

#### Goods In HACCP

| Method | URI | Name |
|---|---|---|
| GET | `haccp/fetch/{goodsIn}` | `haccp.index` |
| POST | `haccp/store` | `haccp.store` |
| POST | `haccp/update/{goodsInHaccp}` | `haccp.update` |
| GET | `haccp/destroy/{goodsInHaccp}` | `haccp.destroy` |
| GET | `haccp/print/{goodsInHaccp}` | `haccp.printPDF` |

#### Gas Deliveries

Standard CRUD: `index`, `create`, `store`, `edit`, `update`, `destroy` under prefix `gas-delivery`.

---

### 5.6 Goods Out Module

**File:** `modules/goodsOut.php`  
**Namespace:** `GoodsOut`  
**Named prefix:** `goodsOut.`

#### Customers

Full CRUD plus address and sender-address management:

| Method | URI | Purpose |
|---|---|---|
| GET | `customers/` | List |
| GET | `customers/fetch-all` | JSON list for Vue.js |
| POST | `customers/` | Create |
| POST | `customers/edit/{customer}` | Update |
| POST | `customers/store-address/{customer}` | Add delivery address |
| POST | `customers/update-address/{address}` | Update address |
| POST | `customers/store-sender-address/{customer}` | Add HT sender name |
| POST | `customers/update-sender-address/{htSenderName}` | Update sender name |
| DELETE | `customers/{customer}` | Delete |
| DELETE | `customers/address/{address}` | Delete address |
| DELETE | `customers/sender-address/{htSenderName}` | Delete sender name |

#### Goods Out

| Method | URI | Name |
|---|---|---|
| GET | `goodsOuts/` | `goodsOut.index` |
| GET | `goodsOuts/open` | `goodsOut.open` |
| GET | `goodsOuts/create` | `goodsOut.create` |
| GET | `goodsOuts/edit/{goodsOut}` | `goodsOut.edit` |
| GET | `goodsOuts/show/{goodsOut}` | `goodsOut.show` |
| GET | `goodsOuts/fetch/{goodsOut}` | `goodsOut.fetch` |
| POST | `goodsOuts/` | `goodsOut.store` |
| POST | `goodsOuts/edit/{goodsOut}` | `goodsOut.update` |
| POST | `goodsOuts/add-product/{goodsOut}` | `goodsOut.addProduct` |
| POST | `goodsOuts/edit-product/{goodsOutProduct}` | `goodsOut.updateProduct` |
| POST | `goodsOuts/allocate-items/{goodsOutProduct}` | `goodsOut.allocateItems` |
| GET | `goodsOuts/remove-product/{goodsOutProduct}` | `goodsOut.removeProduct` |
| GET | `goodsOuts/unallocate-item/{goodsOutProduct}` | `goodsOut.unallocateItem` |
| GET | `goodsOuts/packed/{goodsOuts}` | `goodsOut.packed` |
| GET | `goodsOuts/completed/{goodsOuts}` | `goodsOut.completed` |
| GET | `goodsOuts/reopen/{goodsOut}` | `goodsOut.reopen` |
| GET | `goodsOuts/destroy/{goodsOut}` | `goodsOut.destroy` |
| GET | `goodsOuts/fetch-products/{isArchived?}` | `goodsOut.fetchProducts` |
| GET | `goodsOuts/saleable-goods` | `goodsOut.saleableGoods` |

`allocate-items` creates `WarehouseItemAllocation` records linking specific `WarehouseItem` positions to the `GoodsOutProduct`. `packed` / `completed` transition shipment status and trigger `CompleteGoodsOutHelper` which calls `WarehouseItemAllocation::takeOutOfWarehouse()` on all allocations.

#### Goods Out HACCP

Same structure as Goods In HACCP: `fetch`, `store`, `update`, `destroy`, `print`.

#### Collective Pickup

| Method | URI | Purpose |
|---|---|---|
| GET | `collective-pickup/` | List open pickups |
| GET | `collective-pickup/completed` | List completed |
| GET | `collective-pickup/fetch/{collectivePickup}` | JSON data |
| POST | `collective-pickup/store` | Create |
| POST | `collective-pickup/update/{collectivePickup}` | Update |
| POST | `collective-pickup/add-collective-pickup-item/{cp}` | Add a GoodsOut to the pickup |
| GET | `collective-pickup/remove-collective-pickup-item/{item}` | Remove |
| GET | `collective-pickup/complete/{collectivePickup}` | Mark complete |
| GET | `collective-pickup/ladeliste/{collectivePickup}` | Generate loading list view |
| GET | `collective-pickup/haccp/fetch/{collectivePickup}` | HACCP data |
| POST | `collective-pickup/haccp/store` | Save HACCP |

---

### 5.7 Warehouse Module

**File:** `modules/warehouse.php`  
**Namespace:** `Warehouse`  
**Named prefix:** `warehouse.`

#### Overview (stock management)

| Method | URI | Controller@Method | Purpose |
|---|---|---|---|
| GET | `overview/` | `WarehouseOverviewController@index` | Warehouse map UI |
| GET | `overview/fetchWarehouse/{warehouse}` | `@fetchWarehouse` | JSON: single warehouse |
| GET | `overview/fetchAllWarehouses` | `@fetchAllWarehouses` | JSON: all warehouses |
| GET | `overview/fetchWarehouseItem/{warehouseItem}` | `@fetchWarehouseItem` | JSON: single item |
| GET | `overview/fetchWarehouseSlot/{warehouseSlot}` | `@fetchWarehouseSlot` | JSON: slot contents |
| GET | `overview/fetchUnallocated` | `@fetchUnallocated` | Items without a slot |
| GET | `overview/fetchSlotItems/{slot}` | `@fetchSlotItems` | All items in a slot |
| GET | `overview/unallocate/{item}/{amount?}` | `@unallocate` | Remove from slot |
| POST | `overview/allocateStorable/{itemId}/{itemType}` | `@allocateStorable` | Put item in slot |
| POST | `overview/storeUnallocated/{item}` | `@storeUnallocated` | Store without slot |
| POST | `overview/blockItem/{item}` | `@blockItem` | Quarantine item |
| POST | `overview/unblockItem/{item}` | `@unblockItem` | Release quarantine |
| POST | `overview/allocate-warehouse-item-for-shift/{warehouseItem}/{shiftItem}` | `@allocateWarehouseItemForShift` | Allocate to shift |
| POST | `overview/allocate-warehouse-item-for-goods-out/{warehouseItem}/{goodsOut}` | `@allocateWarehouseItemForGoodsOut` | Allocate to shipment |
| POST | `overview/delete-warehouse-item-allocation/{allocation}` | `@deleteWarehouseItemAllocation` | Remove allocation |
| GET | `overview/articlestock/{warehouse}/{articlename}/{supplier?}` | `@articleStock` | Stock by article |
| GET | `overview/productstock/{warehouse}/{product}` | `@productStock` | Stock by product |

#### Stock Views

| Group prefix | Controller | Purpose |
|---|---|---|
| `stock` | `WarehouseStockController` | Stock by item type (articles, order products, rework) |
| `stock-external` | `WarehouseStockExternalController` | Same but for external warehouses |
| `mhd` | `WarehouseMHDController` | Expiry monitoring: `index`, `expired`, `fetch-expired` |
| `stock-control` | `WarehouseStockControlController` | Inventory reconciliation; `update-amount/{warehouseItem}/{amount}` |
| `valuation` | `WarehouseValuationController` | Stock value by articles and products; export and archive |
| `history` | `WarehouseHistoryController` | `WarehouseLogEntry` search |
| `allocations` | `WarehouseAllocationController` | `destroy/{allocation}`, `delete-by-item/{item}`, `fetch-by-ids` |
| `stock-of-goods` | `StockOfGoodsController` | `fetch-article-positions`, `fetch-allocations` — for allocation modal |

---

### 5.8 Evaluation Module

**File:** `modules/evaluation.php`  
**Namespace:** `Evaluation`  
**Named prefix:** `evaluation.`  
**Middleware:** `manager-or-higher`

| Route | Controller@Method | Purpose |
|---|---|---|
| GET `product/` | `EvaluationProductController@index` | Product-level analysis page |
| GET `product/fetch-shift-items/{product}/{from}/{to}` | `@fetchShiftItems` | Shift items in date range |
| GET `product/fetch-possible-products` | `@fetchPossibleProducts` | Products with production history |
| GET `product/recalculate/{shiftItem}/{cost}` | `@recalculate` | Recalculate one cost component |
| POST `set-fix-costs` | `EvaluationController@setFixCosts` | Save EvaluationFixedCost value |
| GET `fixed-cost/fetch-all` | `FixedCostController@fetchAll` | All FixedCost records |
| POST `fixed-cost/store` | `FixedCostController@store` | Create FixedCost |
| POST `fixed-cost/update/{fixedCost}` | `FixedCostController@update` | Update FixedCost |
| GET `fixed-cost/destroy/{fixedCost}` | `FixedCostController@destroy` | Delete FixedCost |

---

### 5.9 Settings Module

**File:** `modules/settings.php`  
**Namespace:** `Settings`  
**Named prefix:** `settings.`  
**Middleware:** `manager-or-higher`

#### Article Management (taxonomy)

`articleManagement/subTypes` — CRUD for `ArticleSubType`  
`articleManagement/baseTypes` — CRUD for `ArticleBaseType`  
`articleManagement/types` — CRUD for `ArticleType`

Each uses the same `ArticleManagementController` with methods named `indexSubTypes`, `storeSubType`, `editSubType`, `updateSubType`, `destroySubType` (and equivalents for base/type).

#### Work Steps

`worksteps/` — CRUD for `WorkStep` via `WorkstepsController`

#### Employee Positions

`employee_positions/` — CRUD for `EmployeePosition` via `EmployeePositionsController`

#### Employees

`employees/` — CRUD + `fetchAll` via `EmployeeController`

#### Users

`users/` — CRUD + `fetchAll` via `UserController`

#### Forwarders

`forwarders/` — CRUD via `ForwardersController`

#### Warehouse Settings

`warehouse/update` (POST) — saves warehouse structure via `WarehousesettingController`

#### Article Packaging Names

`articlePackagingName/` — CRUD + `fetchAll` via `ArticlePackagingNameController`

---

### 5.10 PDF Routes

**File:** `modules/pdf.php`  
**Prefix:** `pdf/`  
**Named prefix:** `pdf.`  
**No auth middleware** (public print endpoints)

All routes are GET and accept one model binding parameter:

| URI | Controller@Method | Name |
|---|---|---|
| `print-goods-in-lager-plan/{goodsIn}` | `PdfController@printGoodsInLagerPlan` | `pdf.printGoodsInLagerPlan` |
| `print-goods-in-etikett/{goodsIn}` | `@printGoodsInEtikett` | `pdf.printGoodsInEtikett` |
| `print-goods-in-paletten-zettel/{goodsIn}` | `@printGoodsInPalettenZettel` | `pdf.printGoodsInPalettenZettel` |
| `print-goods-in-haccp/{goodsIn}` | `@printGoodsInHACCP` | `pdf.printGoodsInHACCP` |
| `print-goods-in-bestellung/{goodsIn}` | `@printGoodsInBestellung` | `pdf.printGoodsInBestellung` |
| `print-goods-in-article-etikett/{goodsInArticle}` | `@printGoodsInArticleEtikett` | `pdf.printGoodsInArticleEtikett` |
| `print-goods-out-haccp/{goodsOut}` | `@printGoodsOutHACCP` | `pdf.printGoodsOutHACCP` |
| `print-goods-out-lieferschein/{goodsOut}` | `@printGoodsOutLieferschein` | `pdf.printGoodsOutLieferschein` |
| `print-goods-out-packliste/{goodsOut}` | `@printGoodsOutPackliste` | `pdf.printGoodsOutPackliste` |
| `print-goods-out-paletten-zettel/{goodsOut}` | `@printGoodsOutPalettenZettel` | `pdf.printGoodsOutPalettenZettel` |
| `print-shift-item-paletten-zettel/{shiftItem}` | `@printShiftItemPalettenZettel` | `pdf.printShiftItemPalettenZettel` |
| `print-shift-item-paletten-zettel-rework/{productionRework}` | `@printShiftItemPalettenZettelRework` | `pdf.printShiftItemPalettenZettelRework` |
| `print-shift-item-paletten-zettel-single/{orderProduct}` | `@printShiftItemPalettenZettelSingle` | — |
| `print-shift-item-product-haccp/{shiftItem}` | `@printShiftItemProductHaccp` | `pdf.printShiftItemProductHaccp` |

---

### 5.11 Excel Routes

**File:** `modules/excel.php`  
**Prefix:** `excel/`  
**Named prefix:** `excel.`  
**No auth middleware**

| URI | Controller@Method | Name |
|---|---|---|
| `mhd-list` | `ExcelController@mhdList` | `excel.mhd-list` |
| `product-list` | `ExcelController@productList` | `excel.product-list` |
| `article-list` | `ExcelController@articleList` | `excel.article-list` |
| `blocked-articles-list` | `ExcelController@blockedArticlesList` | `excel.blocked-articles-list` |
| `stock` | `ExcelController@stock` | `excel.stock` |

---

### 5.12 API Routes

**File:** `routes/api.php`  
**Named prefix:** `api.`  
**No middleware** (called by authenticated frontend via AJAX; no session)

| URI | Controller@Method | Purpose |
|---|---|---|
| GET `get/{className}` | `MasterDataController@get` | Generic model fetch by class name |
| GET `fetchAll/articleBaseTypes` | `ArticleSelectController@fetchAll` | All base types |
| GET `fetchAll/suppliers/{articleName?}` | `SupplierController@fetchAll` | Suppliers for an article name |
| GET `fetchAll/suppliersBySubTypes/{subTypes?}` | `SupplierController@fetchAllBySubTypes` | Suppliers for given sub-types |
| GET `fetchAll/articleNamesBySubType/{subType}` | `ArticleSelectController@getArticleNamesBySubType` | Article names in a sub-type |
| GET `fetchAll/suppliersByArticleName/{articleName}` | `ArticleSelectController@getSuppliersByArticleName` | Suppliers for an article name |
| GET `fetch/articleBaseType/{articleBaseType}` | `ArticleSelectController@fetch` | Single base type |
| GET `fetch/supplier/{supplier}` | `SupplierController@fetch` | Single supplier |
| POST `create/recipeArticle/ingredients/{recipe}` | `RecipeController@addIngredient` | Add ingredient to recipe |
| POST `create/recipeArticle/fillFruits/{recipe}` | `RecipeController@addFillFruit` | Add fill-fruit to recipe |
| POST `create/recipeArticle/brines/{recipe}` | `RecipeController@addBrine` | Add brine to recipe |
| POST `create/recipeArticle/products/{recipe}` | `RecipeController@addProduct` | Add semi-finished product to recipe |
| POST `save/recipeArticle/{recipeArticle?}` | `RecipeController@saveRecipeArticle` | Save article line |
| POST `save/recipeProduct/{recipeProduct?}` | `RecipeController@saveRecipeProduct` | Save product line |
| GET `remove/recipeArticle/{recipeArticle?}` | `RecipeController@removeRecipeArticle` | Remove article line |
| GET `remove/recipeProduct/{recipeProduct?}` | `RecipeController@removeRecipeProduct` | Remove product line |

---

### 5.13 Tablet Routes

**File:** `routes/tablet/web.php`  
**Prefix:** `tablet`  
**Named prefix:** `tablet.`  
**Middleware:** `auth`

| Group | Routes | Purpose |
|---|---|---|
| `shiftOverview.` | Defined in `modules/shiftOverview.php` | Show active shifts for warehouse workers |
| `warehousing.` | Defined in `modules/warehousing.php` | Put-away and picking operations |

The tablet interface uses the same models and helpers as the desktop but renders simplified Blade templates.

---

### 5.14 Utility Routes

Registered inside the `auth` group without a namespace prefix:

| URI | Controller@Method | Purpose |
|---|---|---|
| GET `pagination/{table}/{value}` | `PaginationController@index` | Set per-page value in session |
| GET `sortoptions/{table}/{value}` | `SortoptionsController@index` | Set sort column in session |
| GET `filter/{table}/{column}` | `FilterController@index` | Apply table filter |
| GET `filter/reset/{table}` | `FilterController@reset` | Clear filters |
| GET `typeahead/{table}/{column}` | `FilterController@typeahead` | Typeahead suggestions |
| POST `fetch-download-log` | `DownloadLogController@fetch` | Check if user already downloaded |
| POST `create-download-log` | `DownloadLogController@create` | Record a download event |
| GET `fetch-list` | Closure → `LaraVueTableService::fetchList` | Vue.js DataTable fetch endpoint |
| POST `translate` | Closure → GoogleTranslate | Translate text DE→EN |

DataTable routes are registered dynamically from the `DataTable::$dataTables` array:

```php
foreach(DataTable::$dataTables as $dataTable) {
    Route::get('fetch-' . kebab_case($dataTable), $dataTable.'@fetch');
    Route::get('detail-' . kebab_case($dataTable) . '/{id}', $dataTable.'@detail');
}
```

Registered DataTables: `ArticleSpecifications`, `ConfirmedOrders`, `FinishedOrders`, `FinishedShiftItems`, `Specifications`.

---

## 6. Key Business Logic Patterns

### Shift Completion (`CompleteShiftHelper`)

Called by `ShiftItemController::startDocumentation()` when transitioning a shift to `prove`:

1. Creates one `OrderProduct` per pallet from `ShiftItemPackaging` counts
2. Creates `WarehouseItem` records (morphed from each `OrderProduct`) in the production warehouse
3. Updates `Order.current_order_state` via `order->updateOrderState()`
4. Recalculates `ShiftItem.total_costs` via `ShiftItemCostsHelper`

### Shipment Completion (`CompleteGoodsOutHelper`)

Called when a `GoodsOut` is marked `completed`:

1. Iterates all `GoodsOutProduct` records
2. For each, calls `WarehouseItemAllocation::takeOutOfWarehouse()` on all its allocations — this decrements `WarehouseItem.amount`
3. Updates `GoodsOut.goods_out_status_id` to `completed`
4. Logs the transition to `GoodsOutLog`

### Warehouse Allocation Flow

Every allocation (regardless of whether it's for a shift or a shipment) follows the same three-step pattern:

1. **Select warehouse item** — frontend calls `fetchWarehouseItem` or `articleStock`/`productStock` to find stock positions
2. **Create allocation** — `POST allocate-warehouse-item-for-shift/{warehouseItem}/{shiftItem}` or `POST allocate-items/{goodsOutProduct}` creates a `WarehouseItemAllocation` with `amount` and sets `old_amount = 0`. `WarehouseItem.reserved` is incremented.
3. **Consume allocation** — on shift completion or goods-out completion, `takeOutOfWarehouse()` is called, which decrements `WarehouseItem.amount` and sets `old_amount = amount` (for PDF display of original allocation)

### Cost Calculation (`ShiftItemCostsHelper`)

`ShiftItem.total_costs` is a JSON column built from six components:

| Component | Source |
|---|---|
| Mixture costs | `ShiftItemMixtureEntry` amounts × `ArticlePrice` per kg |
| Fruit costs | `ShiftItemFruitEntry` amounts × `ArticlePrice` |
| Brine costs | `ShiftItemBrine` amounts × `ArticlePrice` |
| Semi-finished costs | `ShiftItemSemiFinishedProductMixtureEntry` × product price |
| Packaging costs | `ShiftItemPackaging` amounts × `ArticlePrice` |
| Labor costs | `ShiftEmployee.work_time_in_minutes` × `EmployeePosition.hourly_rate` |

Fixed costs are allocated at evaluation time, not per shift.

### HACCP Template → Measurement → Review Cycle

1. `Product` has one `ProductHaccp` defining which checks apply (`*_show = true`) and their target/tolerance values
2. During a shift, `ShiftItemProductHaccp` records are created via `POST shiftItem/haccp/store/{shiftItem}` — one per measurement event (e.g. hourly)
3. A supervisor creates a `ShiftItemProductHaccpReview` record via `POST shiftItem/haccp/review/{shiftItem}`
4. `ShiftItem::isHaccpReviewed()` checks if the review exists and is complete before the shift can be marked as `completed`

### Traceability

Full forward and backward traceability is achieved through the chain:

```
Supplier → GoodsIn.delivery_slip
        → GoodsInArticle
        → WarehouseItem.details['delivery_slip']
        → WarehouseItemAllocation.allocator (ShiftItemMixtureEntry, etc.)
        → ShiftItem.charge
        → OrderProduct → WarehouseItem
        → GoodsOutProduct → GoodsOut.delivery_slip
        → Customer
```

`TraceArticleHelper` performs this query in both directions. `GoodsInController::traceArticle()` exposes the forward trace as HTML/PDF via `GoodsInArticleTrace`.

### Scheduler Calendar

`SchedulerWeek::getSchedulableData()` collects all three entity types for a given week, each implementing `getSchedulerDataState()`, `getSchedulerDataTitle()`, `getSchedulerDataUrl()`, and `getSchedulerMainInfo()`. The dashboard view merges them by date and shift type. Colors are configured in `config/cleveros.php`.
