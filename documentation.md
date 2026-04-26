# Clever OS — Technical Documentation

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Technology Stack](#2-technology-stack)
3. [Architecture](#3-architecture)
4. [Deployment & Infrastructure](#4-deployment--infrastructure)
5. [Modules](#5-modules)
   - [5.1 Production Module](#51-production-module)
   - [5.2 Goods In (Intake)](#52-goods-in-intake)
   - [5.3 Goods Out (Shipment)](#53-goods-out-shipment)
   - [5.4 Warehouse Management](#54-warehouse-management)
   - [5.5 Evaluation & Reporting](#55-evaluation--reporting)
   - [5.6 Settings & Master Data](#56-settings--master-data)
6. [Food Safety & HACCP](#6-food-safety--haccp)
7. [Data Model](#7-data-model)
8. [PDF & Excel Exports](#8-pdf--excel-exports)
9. [Access Control](#9-access-control)
10. [API & Tablet Interface](#10-api--tablet-interface)
11. [Configuration Reference](#11-configuration-reference)

---

## 1. Project Overview

Clever OS is a Laravel-based ERP system purpose-built for a food manufacturing company. It covers the full production lifecycle — from raw material intake and warehouse management, through production planning and shift execution, to finished goods shipment — with a strong emphasis on food safety compliance.

Key capabilities:

- **Production planning** — order management, shift scheduling, recipe management
- **HACCP compliance** — configurable quality control templates enforced at every production step
- **Traceability** — full batch-level traceability from supplier delivery slip to customer shipment
- **Warehouse management** — slot-level stock tracking with FIFO allocation and MHD (shelf-life) monitoring
- **Cost tracking** — per-shift cost calculations covering labor, materials, and fixed costs
- **Document generation** — printable HACCP reports, delivery notes, packing lists, pallet labels
- **Specifications** — versioned product specification sheets for regulatory submission

---

## 2. Technology Stack

| Layer | Technology |
|---|---|
| Framework | Laravel 5.x |
| Language | PHP 7.4 |
| Database | MySQL 5.7 |
| Web Server | Nginx + PHP-FPM |
| Containerization | Docker / Docker Compose |
| File Storage | Spatie MediaLibrary |
| Frontend | Vue.js, Bootstrap |
| PDF Generation | TCPDF (via PrintablePdf base class) |
| Excel Export | PhpSpreadsheet |

---

## 3. Architecture

### Directory Structure

```
/
├── app/
│   ├── Http/
│   │   ├── Controllers/      # 99 controllers grouped by module
│   │   └── Middleware/       # Auth, role checks
│   ├── Models/               # 89 Eloquent models
│   ├── Helpers/              # 28+ domain helpers
│   ├── Pdf/                  # 20 PDF document classes
│   └── Excel/                # 5 Excel export classes
├── database/
│   └── migrations/           # 153 migrations (~80 tables)
├── routes/
│   ├── desktop/              # Desktop web routes (by module)
│   ├── tablet/               # Tablet-optimised routes
│   ├── shared/               # Authentication routes
│   └── api.php               # REST API routes
├── config/
│   └── cleveros.php          # Application-specific config
├── resources/
│   ├── views/                # Blade templates
│   ├── js/                   # Vue.js components
│   └── lang/                 # Localisation files
├── nginx/conf.d/app.conf     # Nginx vhost
├── Dockerfile                # PHP 7.4-FPM image
└── docker-compose.yml        # Service orchestration
```

### Request Lifecycle

```
Browser/Tablet
    │
    ▼
Nginx (reverse proxy)
    │
    ▼
PHP-FPM (Laravel)
    ├── Middleware: auth, role guards
    ├── Controller
    │   ├── Eloquent Models (MySQL 5.7)
    │   ├── Helpers (cost calculation, HACCP, warehouse)
    │   └── PDF/Excel generation
    └── Response (HTML / JSON / File download)
```

### Data Flows

**Supplier → Warehouse → Production → Customer**

```
GoodsIn ──► GoodsInArticle ──► WarehouseItem
                                    │
                          ShiftItemMixtureEntry (consumed)
                                    │
                             OrderProduct ──► WarehouseItem (finished goods)
                                                    │
                                            GoodsOutProduct ──► GoodsOut
```

---

## 4. Deployment & Infrastructure

### Docker Setup

The application runs in two containers defined in `docker-compose.yml`:

| Service | Image | Port |
|---|---|---|
| `db` | mysql:5.7 | 3307 (host) → 3306 |
| `app` | php:7.4-fpm (custom) | 9000 |

The MySQL data volume (`my-db`) persists data between container restarts.

**Dockerfile** installs the following PHP extensions in addition to the base image:

- `pdo_mysql` — database connectivity
- `mbstring`, `bcmath` — string and precision math
- `gd` — image processing (product photos)
- `zip` — PDF packaging
- `exif`, `pcntl` — image metadata and process control

### Nginx

`nginx/conf.d/app.conf` configures Nginx as a reverse proxy in front of PHP-FPM, routing all requests to `public/index.php` with standard Laravel `try_files` fallback. FastCGI parameters are forwarded to the PHP-FPM socket on port 9000.

### Database

Default connection: `cleveros` database on MySQL 5.7. All credentials are configured via environment variables (`.env`). The schema is fully managed through Laravel migrations — 153 migrations define the complete schema.

---

## 5. Modules

### 5.1 Production Module

The production module covers everything from product definition to completed shift documentation.

#### Products & Recipes

A **Product** represents a finished sellable food item. Each product has:

- A unique `product_number`
- An MHD (shelf-life) duration in days
- A **Recipe** defining its ingredients, brines, fill-fruits, and semi-finished sub-products
- A **ProductHaccp** template defining all quality control parameters (see §6)
- One or more **PackagingArticles** listing required packaging materials
- **ProductWorkSteps** — the ordered list of work steps required in production
- **ProductDefaultLoss** — expected yield loss percentages

A **Recipe** contains:

| Child Model | `usage_type` | Description |
|---|---|---|
| `RecipeArticle` | `ingredients` | Raw material ingredients |
| `RecipeArticle` | `fill-fruits` | Fruit components |
| `RecipeArticle` | `brines` | Salt/brine solutions |
| `RecipeProduct` | — | Semi-finished products |

#### Orders

A **Production Order** (`Order`) represents a customer order for a specific product:

| State | Code | Meaning |
|---|---|---|
| Planned | 1 | Order created, not yet started |
| In Production | 2 | Active production |
| Completed | 3 | Fully produced |
| Edited | 4 | Modified after completion |

Orders carry planned quantities (units and kg), a customer order number, and a completion deadline.

#### Shifts & Shift Items

A **ShiftItem** is the atomic production execution record. One shift item represents a single product being produced on a single shift:

- References an Order and a specific shift date/type (early/late/night — see `config/cleveros.php`)
- Records: `mhd` (batch expiry), `charge` (batch number), `amount` (produced kg), `waste_mixture`, `waste_fruits`, `gas` readings
- Has an associated `ShiftState`: `scheduled → production → prove → completed`

On creation, the system auto-generates:

- `ShiftEmployee` records (one per required `WorkStep`)
- `ShiftItemPackaging` allocations based on recipe
- `ShiftItemBrine` calculations based on recipe

**Ingredient tracking** records created during shift execution:

| Model | Purpose |
|---|---|
| `ShiftItemMixture` / `ShiftItemMixtureEntry` | Ingredient batch preparation |
| `ShiftItemFruit` / `ShiftItemFruitEntry` | Fill-fruit containers |
| `ShiftItemBrine` | Brine additions |
| `ShiftItemPackaging` | Packaging material consumption |
| `ShiftItemSemiFinishedProductMixture` | Semi-finished product batches |
| `ShiftItemRework` | Failed product designated for rework |

#### Shift Documentation

`ShiftItemDocumentation` captures the full narrative record of a shift including: articles used (with source `GoodsInArticle` references), employee participation, comment types, and all shift-level observations.

#### Traceability

The `TraceController` and `TraceArticleHelper` provide batch-level traceability queries linking:

- `GoodsInArticle.delivery_slip` ↔ `WarehouseItem.details['delivery_slip']`
- `ShiftItem.charge` ↔ `OrderProduct` ↔ outbound `GoodsOutProduct`

This allows a full chain-of-custody query in either direction (forward from supplier batch, backward from customer complaint).

#### Specifications

`Specification` records store versioned product specification sheets in structured JSON. Sections include:

- Product identity (name, article number, packaging unit, temperatures, MHD)
- Physical dimensions and weights (gross, net, drained)
- Sensoric properties (colour, smell, consistency, taste)
- Microbiological limits (aerobic count, yeasts, E. coli, Listeria, Salmonella, etc.)
- Nutritional values (energy, fat, carbohydrates, sugar, fibre, protein, salt)
- Allergen matrix (14 allergen categories per EU Regulation 1169/2011)
- Ingredients list and marketing claims

`SpecificationTemplate` records provide reusable starting points.

---

### 5.2 Goods In (Intake)

Manages raw material and packaging deliveries from suppliers.

**Workflow:**

1. Create a `GoodsIn` record with supplier and planned/actual delivery date.
2. Add `GoodsInArticle` lines (article, quantity, units, MHD, storage area units).
3. Perform a `GoodsInHaccp` check (temperature readings, visual control, biological certification).
4. Warehouse the articles — each `GoodsInArticle` creates a `WarehouseItem` in the assigned slot.

**States:** `open → warehoused → completed`

All state transitions are recorded in `GoodsInLog`.

**Supporting features:**

- Gas delivery recording (`GasDeliveryController`) for industrial gas used in modified atmosphere packaging
- Article master data management including nutritional data and pricing history
- Supplier management with order email for automatic purchase order generation (PDF)

---

### 5.3 Goods Out (Shipment)

Manages finished product shipments to customers.

**Workflow:**

1. Create a `GoodsOut` record with customer address, forwarder, and collection/delivery dates.
2. Add `GoodsOutProduct` lines (polymorphic `saleable` — either `OrderProduct` from production or rework products).
3. Assign warehouse allocations (`WarehouseItemAllocation`) per pallet/unit.
4. Perform a `GoodsOutHaccp` check (visual control, cargo temperature).
5. Complete the shipment — generates delivery note and packing list PDFs.

**Collective Pickup:** `CollectivePickup` handles multi-customer group pickups with a combined HACCP check (`CollectivePickupHaccp`).

All state transitions are recorded in `GoodsOutLog`.

---

### 5.4 Warehouse Management

Manages physical stock at slot level across multiple warehouses.

#### Structure

```
Warehouse
  └── WarehouseRow
        └── WarehouseColumn
              └── WarehouseSlot
                    └── WarehouseItem (stock record)
                          └── WarehouseItemAllocation (FIFO tracking)
```

Each `WarehouseItem` holds:

- A polymorphic `item` (GoodsInArticle, OrderProduct, or ProductionRework)
- `amount`, `reserved`, `blocked` quantities
- Extended details (JSON: delivery_slip, charge, mhd)

`WarehouseItemAllocation` records track partial allocation events for FIFO stock rotation, storing `old_amount` before each movement.

Warehouses have an `is_external` flag for offsite cold stores.

#### Features

| Feature | Description |
|---|---|
| Stock overview | Current stock levels per slot, product, and warehouse |
| MHD monitoring | Alerts for approaching shelf-life expiry |
| Stock control | Inventory reconciliation tool |
| Stock valuation | Inventory value based on article prices |
| Blocking | `WarehouseItemBlock` records quarantined stock with reason |
| Audit log | `WarehouseLogEntry` records every stock movement |

---

### 5.5 Evaluation & Reporting

Access restricted to **manager role and above**.

| Report | Description |
|---|---|
| Production evaluation | Shift performance, yield vs. planned quantity |
| Product evaluation | Per-product analysis across a date range |
| Consumption analysis | Raw material usage and variance |
| Profit analysis | Revenue minus material, labor, and fixed costs |
| Fixed cost management | Define and allocate periodic fixed costs |

Cost calculation (`ShiftItemCostsHelper`) aggregates:

- Ingredient costs (per kg/unit from article prices)
- Fruit and brine costs
- Gas costs
- Semi-finished product costs
- Labor costs (ShiftEmployee work time × EmployeePosition hourly rate)
- Fixed cost share (`EvaluationFixedCost`)

---

### 5.6 Settings & Master Data

Access restricted to **manager role and above**.

| Section | What it manages |
|---|---|
| Users | User accounts, role assignments |
| Employees | Staff records, positions, hourly rates |
| Articles | Raw material master data, types, packaging names |
| Warehouse | Warehouse definitions, row/column/slot structure |
| Work Steps | Work step templates and types |
| Forwarders | Logistics provider records |

---

## 6. Food Safety & HACCP

HACCP (Hazard Analysis and Critical Control Points) is enforced at three points: goods intake, production, and goods outflow.

### 6.1 Product HACCP Template (`product_haccps`)

Every product has a `ProductHaccp` record defining its quality control specification. Parameters are individually enabled with `*_show` boolean flags. The following control categories are supported:

#### Weighing
| Field | Description |
|---|---|
| `weighing_show` | Enable net weight check |
| `weighing_target` | Target weight |
| `weighing_tolerance_from/to` | Acceptable deviation range |
| `weighing_unit` | Unit (g / kg) |

Variants: `weighing_packaging` (packaging weight), `weighing_breading`, `weighing_cheese`, `weighing_fruit`.

#### Temperature
| Field | Description |
|---|---|
| `temperature_show` | Enable temperature check |
| `temperature_from/to` | Acceptable temperature range |
| `temperature_container1/2/3` | Multiple probe readings |
| `fritteuse_temperature_*` | Deep fryer control points |
| `froster_temperature_*` | Freezer/chiller control points |

#### Metal Detection
| Field | Description |
|---|---|
| `metal_show` | Enable metal detection check |
| `metal_fe` / `metal_fe2` | Ferrous detection threshold |
| `metal_nonfe` | Non-ferrous detection threshold |
| `metal_sis` | Stainless steel detection threshold |
| `metal_*_weight` | Test piece weights |

#### Dimensional Controls
Configurable for: `length`, `width`, `height`, `diameter` — each with `_show`, `_target`, `_from`, `_to` fields.

#### Chemical / Physical Parameters
| Field | Description |
|---|---|
| `ph_show` / `ph_target` / `ph_from/to` | pH value check |
| `rest_oxigen_show` / `rest_oxigen_to` | Residual oxygen (MAP packaging) |
| `deep_fryer_polarity_show` / `_max` | Frying oil polarity |

#### Hygienic Controls (boolean flags)
| Field | Description |
|---|---|
| `machine_hygiene_show` | Machine cleaning verification |
| `employee_hygiene_show` | Staff hygiene check |
| `allergenic_management_show` | Allergen cross-contamination control |
| `foreign_body_management_show` | Foreign body prevention check |
| `labeling_show` | Label correctness check |
| `sieve_show` | Sieve condition check |
| `eject_checkweighter_show` | Checkweighter reject function test |
| `bandstop_metal_show` | Metal detector band-stop test |

#### Sampling
`is_sample_optional` — whether a reserve sample is required or optional for this product.

---

### 6.2 Production HACCP Execution (`shift_item_product_haccps`)

During production, operators record actual measurements against the template. Each `ShiftItemProductHaccp` record stores:

- Weighing result, packaging weight
- Temperature reading(s)
- Metal detection results (Fe, Fe2, Non-Fe, SiS)
- Residual oxygen, pH
- Dimensional measurements (length, width, height, diameter)
- Deep-fryer polarity reading
- Damage flag, visual comment, timestamp
- `user_id` (who recorded), `approved_by_id` + `approved_time` (who reviewed)

Multiple HACCP records can exist per shift item (e.g., hourly checks). Review completion is tracked via `ShiftItemProductHaccpReview`.

---

### 6.3 Visual Controls (`shift_item_visual_controls`)

Minimum two visual inspections are required per shift (`hasVisualControls()` guard). Each record captures:

- `parts_without_damage` — product parts free of damage
- `knifes_without_damage` — blade/cutter integrity
- `hygiene_acceptable` — general hygiene status
- `sieve_control` — sieve inspection result
- `type`, `user_id`, `time`

---

### 6.4 Quality Management Checklist (`shift_item_quality_managements`)

One record per shift item, covering eight production-line compliance checks:

| Check | Description |
|---|---|
| `machine_hygiene` | Equipment cleaned and sanitised |
| `employee_hygiene` | Staff PPE and hygiene protocols followed |
| `allergenic_management` | Allergen separation and controls in place |
| `foreign_body_management` | Foreign body prevention measures active |
| `labeling` | Labels correct and applied |
| `sieve` | Sieve in correct condition |
| `eject_checkweighter` | Checkweighter reject function verified |
| `bandstop_metal` | Metal detector band-stop pass confirmed |

---

### 6.5 Goods In HACCP (`goods_in_haccps`)

Quality check performed on every incoming delivery:

- `delivery_slip` — references the supplier delivery document
- `view_control` — visual inspection checklist (JSON)
- `temperature_cargo` — cargo hold temperature
- `temperature_between_goods` — internal product temperature
- `bio` — biological certification data (JSON); `isBio()` method checks organic status

---

### 6.6 Goods Out HACCP (`goods_out_haccps`)

Quality check before every outbound shipment:

- `delivery_slip` — outbound reference
- `view_control` — final visual inspection (JSON)
- `temperature_cargo` — loading temperature
- `user_id` — inspector on record

---

### 6.7 HACCP Audit Trail

All HACCP records are timestamped and user-attributed. The `HACCPVersionHelper` manages versioning of HACCP templates so that historical production records always reference the spec that was active at the time of production.

---

## 7. Data Model

### Core Entity Relationships

```
Product ──── Recipe
   │             ├── RecipeArticle (ingredients / brines / fill-fruits)
   │             └── RecipeProduct (semi-finished)
   ├── ProductHaccp
   ├── ProductWorkStep ──► WorkStep
   └── Order
          └── ShiftItem
                 ├── ShiftItemProductHaccp (many, hourly)
                 ├── ShiftItemMixture ──► ShiftItemMixtureEntry
                 ├── ShiftItemFruit ──► ShiftItemFruitEntry
                 ├── ShiftItemBrine
                 ├── ShiftItemPackaging
                 ├── ShiftItemVisualControl (min. 2)
                 ├── ShiftItemQualityManagement
                 ├── ShiftItemSample
                 ├── ShiftItemDocumentation
                 └── OrderProduct ──► WarehouseItem
```

```
GoodsIn ◄── Supplier
   ├── GoodsInArticle ──► Article ──► ArticleName
   ├── GoodsInHaccp
   └── WarehouseItem (warehousing creates these)
          ├── WarehouseSlot ◄── WarehouseColumn ◄── WarehouseRow ◄── Warehouse
          └── WarehouseItemAllocation

GoodsOut ──► CustomerAddress ──► Customer
   ├── GoodsOutProduct (polymorphic: OrderProduct | ProductionRework)
   ├── GoodsOutHaccp
   └── WarehouseItemAllocation (deducts from stock)
```

### Key Tables Summary

| Table | Rows / Description |
|---|---|
| `products` | Finished product catalogue |
| `recipes` / `recipe_articles` | Product formulations |
| `orders` | Production orders |
| `shift_items` | Individual shift executions |
| `product_haccps` | HACCP templates (47+ configurable fields) |
| `shift_item_product_haccps` | Recorded HACCP measurements |
| `goods_ins` / `goods_in_articles` | Supplier deliveries |
| `goods_outs` / `goods_out_products` | Customer shipments |
| `warehouse_items` | Physical stock positions |
| `warehouse_item_allocations` | FIFO allocation tracking |
| `specifications` | Versioned product spec sheets |
| `articles` / `article_names` | Raw material master data |
| `employees` / `employee_positions` | Staff and labor costs |

---

## 8. PDF & Excel Exports

### PDF Documents

All PDF classes extend `PrintablePdf` and are rendered via the `PdfController`.

#### Goods In Documents
| Class | Document |
|---|---|
| `GoodsInBestellung` | Purchase order |
| `GoodsInLagerPlan` | Warehouse storage plan |
| `GoodsInPalettenZettel` | Inbound pallet label |
| `GoodsInHACCP` | Goods intake HACCP report |
| `GoodsInEtikett` | Warehouse stock label |
| `GoodsInArticleEtikett` | Article-specific label |
| `GoodsInArticleTrace` | Traceability document |

#### Goods Out Documents
| Class | Document |
|---|---|
| `GoodsOutHACCP` | Shipment HACCP verification sheet |
| `GoodsOutLieferschein` | Delivery note (Lieferschein) |
| `GoodsOutPackliste` | Packing list |
| `GoodsOutPalettenZettel` | Outbound pallet label |
| `GoodsOutLadeliste` | Loading list |
| `GoodsOutLadelisteHACCP` | Loading list with HACCP |

#### Production Documents
| Class | Document |
|---|---|
| `ShiftItemPalettenZettel` | Production pallet label |
| `ShiftItemPalettenZettelSingle` | Single-product pallet label |
| `ShiftItemPalettenZettelRework` | Rework pallet label |
| `ShiftItemProductHaccp` | Production HACCP report |
| `ShiftItemCompleted` | Shift completion documentation |
| `CollectivePickupHACCP` | Collective pickup HACCP sheet |

### Excel Exports

Served via `ExcelController`.

| Class | Export |
|---|---|
| `MhdListExporter` | Shelf-life (MHD) inventory list |
| `ProductListExporter` | Product catalogue |
| `ArticleListExporter` | Raw material article list |
| `BlockedArticlesListExporter` | Quarantined stock list |
| `StockExporter` | Current warehouse stock snapshot |

---

## 9. Access Control

### Roles

| Role | Code | Access |
|---|---|---|
| Administrator | `admin` | Full system access |
| Manager | `manager` | All modules including evaluation and settings |
| Professional | `pro` | Production, goods, warehouse operations |
| Worker | `worker` | Shift operations, tablet interface |

### Route Middleware

| Middleware | Applied to |
|---|---|
| `auth` | All authenticated routes |
| `manager-or-higher` | Evaluation module, Settings module |

Role checks are implemented via `AccessUserTrait` (`isManagerOrHigher()`) and `AccessRoleTrait`. Role lookups use the `Cachable` trait to avoid redundant queries.

---

## 10. API & Tablet Interface

### REST API (`/api`)

Lightweight JSON API for master data lookups, used by frontend Vue.js components:

| Controller | Endpoint purpose |
|---|---|
| `API/ArticleSelectController` | Article search/select for form inputs |
| `API/MasterDataController` | General master data lookups |
| `API/SupplierController` | Supplier data for intake forms |

### Tablet Interface (`/tablet`)

A simplified, touch-optimised interface designed for warehouse workers on tablets:

| Controller | Screen |
|---|---|
| `Tablet/HomeController` | Tablet home/dashboard |
| `Tablet/ShiftOverviewController` | Active shift list |
| `Tablet/WarehousingController` | Warehouse pick and put-away operations |

Tablet routes share the same authentication layer but render streamlined Blade templates suited for touchscreen use.

---

## 11. Configuration Reference

### `config/cleveros.php`

Company-specific application configuration.

#### Scheduler Colours
Visual calendar colour coding for different entity types:

| Entity | Hex |
|---|---|
| ShiftItem (production) | `#FEFABA` (yellow) |
| GoodsIn (intake) | `#BAFEDA` (cyan/green) |
| GoodsOut (shipment) | `#BADAFE` (blue) |

#### Production Order States

| Code | Label (DE) |
|---|---|
| 1 | Geplant |
| 2 | In Produktion |
| 3 | Fertig |
| 4 | Geändert |

#### Default Shift Times

| Shift | Start | End | Break |
|---|---|---|---|
| `early` | 06:00 | 13:00 | 90 min |
| `late` | 13:00 | 20:00 | 90 min |
| `night` | 20:00 | 05:00 | 90 min |

#### Shift Capacity Options
Available capacity percentages: `120, 110, 100, 75, 50, 25`

### Environment Variables (`.env`)

| Variable | Description |
|---|---|
| `APP_KEY` | Laravel application encryption key |
| `APP_URL` | Public application URL |
| `DB_HOST` | MySQL host |
| `DB_DATABASE` | Database name (default: `cleveros`) |
| `DB_USERNAME` | Database user |
| `DB_PASSWORD` | Database password |
| `MAIL_*` | Mail transport settings |

---

*Documentation generated 2026-04-24.*
