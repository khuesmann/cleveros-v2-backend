# Clever OS v2 — Design Specification

**Date:** 2026-04-25  
**Status:** Approved

---

## 1. Overview

Clever OS v2 is a full reimplementation of the Clever OS ERP system (currently Laravel 5.5 / PHP 7.4) as a modern, multi-tenant, API-only backend. The primary driver is introducing a tenant system so multiple food manufacturing companies can run on a single installation with full data isolation.

A separate frontend will be built against this API at a later stage.

---

## 2. Technology Stack

| Layer | Choice |
|---|---|
| Framework | Laravel 12, PHP 8.3 |
| Multi-tenancy | `stancl/tenancy` v3 |
| Authentication | Laravel Sanctum |
| Database | MySQL 8 — central DB + one DB per tenant |
| PDF generation | `barryvdh/laravel-dompdf` |
| Excel export | `maatwebsite/excel` |
| API documentation | `darkaonline/l5-swagger` (OpenAPI 3.0) |

---

## 3. Multi-Tenancy Architecture

### 3.1 Database Split

**Central database** — managed exclusively by `stancl/tenancy`:

| Table | Purpose |
|---|---|
| `tenants` | Tenant records (id, name, data) |
| `domains` | Subdomain/domain mappings per tenant |

**Tenant database** — full business schema, one database per tenant named `cleveros_tenant_{id}`. Contains all ERP data plus Sanctum's `personal_access_tokens` table.

### 3.2 Tenant Identification

Two strategies, both supported simultaneously:

- **Subdomain:** `acme.api.cleveros.com` — resolves tenant `acme`
- **Header fallback:** `X-Tenant: acme` — used for local development

`stancl/tenancy` middleware resolves the tenant from either signal before the request reaches any controller. If no tenant is resolved the request is rejected with `404`.

### 3.3 Tenant Provisioning

When a new tenant is created via `POST /central/tenants`:

1. `stancl/tenancy` creates a `tenants` record in the central DB
2. Creates a `domains` record for the tenant's subdomain
3. Creates and migrates a fresh tenant database with the full business schema
4. Seeds lookup data: roles, shift types, shift states, goods-in/out statuses
5. Creates a default `admin` user in the tenant database

### 3.4 Central Routes

Central routes live outside tenant context under `/central/`:

```
POST   /central/tenants          create tenant + provision database
GET    /central/tenants          list all tenants
DELETE /central/tenants/{id}     delete tenant + drop database
```

These are protected by a static API key: the request must include `X-Central-Key: {key}` where the key is stored in `.env` as `CENTRAL_API_KEY`. No user model or session is involved — central management is a privileged CLI/backend operation, not an end-user flow.

---

## 4. Authentication

All tenant API routes require a Sanctum bearer token:

```
POST /api/auth/login     returns token scoped to the resolved tenant DB
POST /api/auth/logout    revokes token
GET  /api/auth/me        returns authenticated user + role
```

Tokens are stored in the tenant database — a token from tenant A cannot authenticate against tenant B.

### 4.1 Roles & Middleware

| Role | Code | Route middleware |
|---|---|---|
| Administrator | `admin` | `role:admin` |
| Manager | `manager` | `role:manager,admin` |
| Professional | `pro` | `role:pro,manager,admin` |
| Worker | `worker` | `role:worker,pro,manager,admin` |

Evaluation and Settings routes additionally require `role:manager,admin`.

---

## 5. API Design Conventions

### 5.1 URL Structure

All tenant business routes are prefixed `/api/`. No version segment in the URL.

```
GET    /api/goods-in
POST   /api/goods-in
GET    /api/goods-in/{id}
PUT    /api/goods-in/{id}
DELETE /api/goods-in/{id}
POST   /api/goods-in/{id}/status     ← state transition
```

### 5.2 Response Envelope

```json
// Single resource
{ "data": { ... } }

// Collection
{
  "data": [ ... ],
  "meta": { "current_page": 1, "last_page": 4, "per_page": 25, "total": 89 },
  "links": { "first": "...", "prev": null, "next": "...", "last": "..." }
}

// Error
{ "message": "The given data was invalid.", "errors": { "field": ["..."] } }
```

### 5.3 HTTP Status Codes

| Scenario | Code |
|---|---|
| Fetch / update success | `200` |
| Create success | `201` |
| Delete success | `204` |
| Validation failure | `422` |
| Unauthenticated | `401` |
| Forbidden (wrong role) | `403` |
| Not found | `404` |

### 5.4 State Transitions

State changes (shift lifecycle, goods-in/out status) use dedicated action routes rather than generic PUT updates:

```
POST /api/shift-items/{id}/start-production
POST /api/shift-items/{id}/start-documentation
POST /api/shift-items/{id}/complete
POST /api/goods-in/{id}/status
POST /api/goods-out/{id}/packed
POST /api/goods-out/{id}/completed
```

### 5.5 Filtering & Sorting

Via query parameters:

```
GET /api/orders?status=planned&from=2026-01-01&sort=completion_date&direction=asc
```

### 5.6 PDF & Excel Exports

File download endpoints, authenticated via Sanctum token:

```
GET /api/pdf/goods-in/{id}/haccp
GET /api/pdf/goods-in/{id}/lager-plan
GET /api/pdf/goods-in/{id}/pallet-label
GET /api/pdf/goods-in/{id}/bestellung
GET /api/pdf/goods-out/{id}/haccp
GET /api/pdf/goods-out/{id}/lieferschein
GET /api/pdf/goods-out/{id}/packliste
GET /api/pdf/goods-out/{id}/pallet-label
GET /api/pdf/shift-items/{id}/pallet-label
GET /api/pdf/shift-items/{id}/product-haccp
GET /api/pdf/shift-items/{id}/completed
GET /api/excel/stock
GET /api/excel/mhd-list
GET /api/excel/product-list
GET /api/excel/article-list
GET /api/excel/blocked-articles
```

### 5.7 API Documentation

OpenAPI 3.0 annotations on every controller method via `darkaonline/l5-swagger`. Served at `/api/documentation` — this route sits **outside** tenant middleware so the docs are accessible without a resolved tenant. Sanctum bearer token and `X-Tenant` header are documented as global parameters on every endpoint.

---

## 6. Project Structure

```
app/
  Http/
    Controllers/
      Central/          ← tenant management
      Auth/             ← login, logout, me
      Production/       ← recipes, products, orders, shifts, shift-items + sub-resources
      GoodsIn/          ← suppliers, articles, goods-in, HACCP
      GoodsOut/         ← customers, goods-out, collective pickups, HACCP
      Warehouse/        ← overview, stock, MHD, valuation, history
      Evaluation/       ← product analysis, fixed costs
      Settings/         ← users, employees, master data
    Requests/           ← FormRequest validation classes per module
    Resources/          ← API Resource classes per module
    Middleware/
      ResolveTenantFromHeader.php
      CheckRole.php
  Models/               ← all Eloquent models
  Services/
    Production/
    GoodsIn/
    GoodsOut/
    Warehouse/
    Evaluation/
  Pdf/                  ← PDF document classes (one per document type)
  Excel/                ← Excel export classes
routes/
  api.php               ← all tenant routes (under InitializeTenancyBySubdomainOrHeader middleware)
  central.php           ← tenant management routes
database/
  migrations/           ← tenant migrations (run per-tenant on provisioning)
  migrations/central/   ← central DB migrations (tenants, domains)
  seeders/
    TenantDatabaseSeeder.php
```

---

## 7. Module Route Surface

### Dashboard
```
GET  /api/dashboard     current week: shift items, goods-in, goods-out
```

### Production
```
GET|POST              /api/recipes
GET|PUT|DELETE        /api/recipes/{id}
POST                  /api/recipes/{id}/copy

GET|POST              /api/products
GET|PUT|DELETE        /api/products/{id}
POST                  /api/products/{id}/clone
POST                  /api/products/{id}/archive
POST                  /api/products/{id}/set-price
POST                  /api/products/{id}/upload-photo

GET|PUT               /api/product-haccps/{productId}
GET|POST|DELETE       /api/product-default-losses
GET|PUT|DELETE        /api/product-default-losses/{id}
GET|POST|DELETE       /api/product-packaging-articles
GET|PUT|DELETE        /api/product-packaging-articles/{id}
GET|POST              /api/product-work-steps/{productId}
DELETE                /api/product-work-steps/{id}

GET|POST              /api/orders
GET|PUT|DELETE        /api/orders/{id}
POST                  /api/orders/{id}/auto-update-shifts
POST                  /api/orders/{id}/auto-create-semi-finished

GET|POST              /api/shifts
GET|PUT|DELETE        /api/shifts/{id}
POST                  /api/shifts/{id}/assign-employee

GET                   /api/shift-items/{id}
PUT                   /api/shift-items/{id}
POST                  /api/shift-items/{id}/start-production
POST                  /api/shift-items/{id}/start-documentation
POST                  /api/shift-items/{id}/complete
POST                  /api/shift-items/{id}/recalculate-costs

GET|POST              /api/shift-items/{id}/mixtures
GET|DELETE            /api/shift-items/{id}/mixtures/{mixtureId}
POST                  /api/shift-items/{id}/mixtures/{mixtureId}/entries
POST                  /api/shift-items/{id}/mixtures/{mixtureId}/entries/{entryId}/allocate
DELETE                /api/shift-items/{id}/mixtures/{mixtureId}/entries/{entryId}

GET|POST              /api/shift-items/{id}/fruits               (same pattern as mixtures)
GET|POST              /api/shift-items/{id}/semi-finished         (same pattern as mixtures)

GET|POST              /api/shift-items/{id}/brines
POST                  /api/shift-items/{id}/brines/{brineId}/allocate
DELETE                /api/shift-items/{id}/brines/{brineId}

GET|POST              /api/shift-items/{id}/packaging
POST                  /api/shift-items/{id}/packaging/{packagingId}/allocate
DELETE                /api/shift-items/{id}/packaging/{packagingId}

GET|POST              /api/shift-items/{id}/employees
PUT                   /api/shift-items/{id}/employees/{employeeId}
DELETE                /api/shift-items/{id}/employees/{employeeId}

GET                   /api/shift-items/{id}/haccp
POST                  /api/shift-items/{id}/haccp/measurements
POST                  /api/shift-items/{id}/haccp/review

GET|POST              /api/shift-items/{id}/visual-controls
GET|POST              /api/shift-items/{id}/quality-management
GET|POST              /api/shift-items/{id}/weightings
DELETE                /api/shift-items/{id}/weightings/{weightingId}
GET|POST              /api/shift-items/{id}/waste
GET|POST              /api/shift-items/{id}/gas
GET|POST              /api/shift-items/{id}/rework
DELETE                /api/shift-items/{id}/rework/{reworkId}
GET|POST              /api/shift-items/{id}/stored-products
DELETE                /api/shift-items/{id}/stored-products/{productId}
GET|POST              /api/shift-items/{id}/samples
GET                   /api/shift-items/{id}/documentation

GET|POST              /api/specifications
GET|PUT               /api/specifications/{id}
GET                   /api/specifications/{id}/load-from-product/{productId}
GET                   /api/specification-templates

GET                   /api/trace/semi-finished-products
POST                  /api/trace/semi-finished-products/fetch-usage
GET                   /api/trace/rework
```

### Goods In
```
GET|POST              /api/suppliers
GET|PUT|DELETE        /api/suppliers/{id}

GET|POST              /api/article-names
GET|PUT|DELETE        /api/article-names/{id}

GET|POST              /api/articles
GET|PUT|DELETE        /api/articles/{id}
POST                  /api/articles/{id}/nutrition
POST                  /api/articles/{id}/allergenics
POST                  /api/articles/{id}/upload-specification

GET|POST              /api/goods-in
GET|PUT|DELETE        /api/goods-in/{id}
POST                  /api/goods-in/{id}/status
POST                  /api/goods-in/{id}/receive
GET                   /api/goods-in/{id}/trace-article

GET|POST              /api/goods-in-articles
GET|PUT|DELETE        /api/goods-in-articles/{id}
POST                  /api/goods-in-articles/{id}/reset
POST                  /api/goods-in-articles/{id}/update-price

GET                   /api/goods-in-haccps/{goodsInId}
POST                  /api/goods-in-haccps
PUT                   /api/goods-in-haccps/{id}
DELETE                /api/goods-in-haccps/{id}

GET|POST              /api/gas-deliveries
GET|PUT|DELETE        /api/gas-deliveries/{id}
```

### Goods Out
```
GET|POST              /api/customers
GET|PUT|DELETE        /api/customers/{id}
POST                  /api/customers/{id}/addresses
PUT|DELETE            /api/customers/{id}/addresses/{addressId}
POST                  /api/customers/{id}/sender-names
PUT|DELETE            /api/customers/{id}/sender-names/{senderNameId}

GET|POST              /api/goods-out
GET|PUT|DELETE        /api/goods-out/{id}
POST                  /api/goods-out/{id}/products
PUT|DELETE            /api/goods-out/{id}/products/{productId}
POST                  /api/goods-out/{id}/products/{productId}/allocate
DELETE                /api/goods-out/{id}/products/{productId}/unallocate
POST                  /api/goods-out/{id}/packed
POST                  /api/goods-out/{id}/completed
POST                  /api/goods-out/{id}/reopen

GET                   /api/goods-out-haccps/{goodsOutId}
POST                  /api/goods-out-haccps
PUT                   /api/goods-out-haccps/{id}
DELETE                /api/goods-out-haccps/{id}

GET|POST              /api/collective-pickups
GET|PUT               /api/collective-pickups/{id}
POST                  /api/collective-pickups/{id}/items
DELETE                /api/collective-pickups/{id}/items/{itemId}
POST                  /api/collective-pickups/{id}/complete
GET                   /api/collective-pickups/{id}/haccp
POST                  /api/collective-pickups/{id}/haccp
```

### Warehouse
```
GET                   /api/warehouse/overview
GET                   /api/warehouse/overview/warehouses/{id}
GET                   /api/warehouse/overview/slots/{slotId}
GET                   /api/warehouse/overview/items/{itemId}
POST                  /api/warehouse/overview/items/{itemId}/move
POST                  /api/warehouse/overview/items/{itemId}/block
POST                  /api/warehouse/overview/items/{itemId}/unblock

GET                   /api/warehouse/stock
GET                   /api/warehouse/stock/external
GET                   /api/warehouse/mhd
GET                   /api/warehouse/mhd/expired

GET                   /api/warehouse/stock-control
PUT                   /api/warehouse/stock-control/{itemId}

GET                   /api/warehouse/valuation
GET                   /api/warehouse/history

GET|DELETE            /api/warehouse/allocations/{id}
```

### Evaluation _(manager+ only)_
```
GET                   /api/evaluation/products
GET                   /api/evaluation/products/{id}/shift-items
POST                  /api/evaluation/fixed-costs
GET|PUT|DELETE        /api/evaluation/fixed-costs/{id}
POST                  /api/evaluation/set-fix-costs
```

### Settings _(manager+ only)_
```
GET|POST              /api/settings/users
GET|PUT|DELETE        /api/settings/users/{id}

GET|POST              /api/settings/employees
GET|PUT|DELETE        /api/settings/employees/{id}

GET|POST              /api/settings/employee-positions
GET|PUT|DELETE        /api/settings/employee-positions/{id}

GET|POST              /api/settings/article-base-types
GET|PUT|DELETE        /api/settings/article-base-types/{id}
GET|POST              /api/settings/article-types
GET|PUT|DELETE        /api/settings/article-types/{id}
GET|POST              /api/settings/article-sub-types
GET|PUT|DELETE        /api/settings/article-sub-types/{id}

GET|POST              /api/settings/work-steps
GET|PUT|DELETE        /api/settings/work-steps/{id}
GET|POST              /api/settings/work-step-types
GET|PUT|DELETE        /api/settings/work-step-types/{id}

GET|POST              /api/settings/forwarders
GET|PUT|DELETE        /api/settings/forwarders/{id}

GET|POST              /api/settings/pallet-types
GET|PUT|DELETE        /api/settings/pallet-types/{id}

POST                  /api/settings/warehouses/update
```

---

## 8. Data Model

### 8.1 Central Database

Managed by `stancl/tenancy`. Contains only `tenants` and `domains` tables plus any super-admin tables.

### 8.2 Tenant Database

A direct port of v1's ~80-table schema with three targeted changes:

1. **No `tenant_id` columns** — isolation is at the database level
2. **`ShiftEmployee.work_time` JSON → discrete columns** — `start_time`, `end_time`, `break_minutes`
3. **`ProductHaccp` stays flat** — 47+ fields is intentional; no benefit normalising it

Sanctum's `personal_access_tokens` table lives in the tenant database.

### 8.3 Seeded Lookup Data (per tenant, on provisioning)

- Roles: `admin`, `manager`, `pro`, `worker`
- Shift types: `early`, `late`, `night`
- Shift states: `scheduled`, `production`, `prove`, `completed`
- Goods-in statuses: `open`, `warehoused`, `completed`
- Goods-out statuses: `open`, `packed`, `completed`

### 8.4 No v1 Data Migration

v2 is a clean start. Migration of existing v1 data is out of scope for this project.

---

## 9. Key Business Logic (unchanged from v1)

The following patterns from v1 are preserved exactly:

- **Shift completion** — `CompleteShiftHelper`: creates `OrderProduct` records per pallet, warehouses them, updates order state, recalculates costs
- **Shipment completion** — `CompleteGoodsOutHelper`: calls `takeOutOfWarehouse()` on all allocations
- **Warehouse allocation flow** — select item → create allocation (reserve) → consume on completion
- **Cost calculation** — `ShiftItemCostsHelper`: mixture + fruit + brine + semi-finished + packaging + labor costs stored as JSON snapshot on `ShiftItem.total_costs`
- **HACCP cycle** — template (`ProductHaccp`) → measurements (`ShiftItemProductHaccp`) → review (`ShiftItemProductHaccpReview`)
- **Traceability** — full forward/backward chain via delivery slip and charge number
- **FIFO allocation** — `WarehouseItemAllocation.old_amount` tracks original quantity for FIFO rotation and PDF display
