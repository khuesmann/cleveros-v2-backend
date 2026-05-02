# Goods-Out Customers CRUD — Design Spec

**Date:** 2026-05-02
**Context:** Customers need to be manageable from the goods-out section, not just buried in settings. Users creating or reviewing shipments need quick access to customer master data and delivery addresses.

---

## Overview

Add a two-page Customer CRUD accessible from the goods-out sidebar: a list page and a detail page. The backend API already exists at `/api/settings/customers` and `/api/settings/customer-addresses`. Only frontend pages and navigation changes are required.

---

## Navigation

### `GoodsOutSidebar.vue`

Add a "Customers" entry to the existing "Master Data" section:

```js
{ label: 'Customers', to: '/goods-out/customers' }
```

The existing `isActive` helper handles sub-path matching correctly — `/goods-out/customers/[id]` will also highlight the sidebar link.

### `AppTopNav.vue`

Add the same entry to the goods-out section of the top nav under "Master Data":

```js
{ label: 'Customers', to: '/goods-out/customers' }
```

---

## List Page — `/goods-out/customers`

**File:** `frontend/app/pages/goods-out/customers/index.vue`

### Data loading

- `GET /api/settings/customers?per_page=500` — returns customers with `legalForm` loaded
- `GET /api/settings/legal-forms?per_page=500` — for the add/edit legal form dropdown

Both fetched in parallel via `useAsyncData`.

### Table columns

| Column | Source |
|--------|--------|
| Name | `customer.name` |
| Legal form | `customer.legal_form?.name ?? '—'` |
| Contact name | `customer.contact_name ?? '—'` |
| Addresses | Omitted — not loaded on the list; visible on the detail page |

Each row has a chevron/arrow icon on the right that navigates to `/goods-out/customers/${customer.id}`.

### Add form

Inline form above or at the bottom of the table (consistent with existing pages — use top). Fields: **Name** (required text), **Contact name** (optional text), **Legal form** (optional searchable select). Save calls `POST /api/settings/customers`. On success, prepend to the list.

### Edit

Clicking the edit icon on a row opens an inline row-replacement form with the same fields. Save calls `PATCH /api/settings/customers/{id}`. On success, replace the row in-place.

### Delete

A delete icon on each row. Shows an inline confirm prompt ("Delete this customer?"). Calls `DELETE /api/settings/customers/{id}`. On success, remove the row. No delete if the customer has addresses (the API will reject it — surface the error message).

---

## Detail Page — `/goods-out/customers/[id]`

**File:** `frontend/app/pages/goods-out/customers/[id].vue`

### Data loading

`GET /api/settings/customers/{id}` — loads `legalForm`, `addresses`, `htSenderNames`.

Throws a 404 error page if the customer is not found.

### Header

Back link to `/goods-out/customers`. Customer name as page title. Edit and Delete buttons.

### Details card

Read-only view showing **Name**, **Contact name**, **Legal form**. "Edit" button switches to an inline edit form with the same three fields. "Save" calls `PATCH /api/settings/customers/{id}` and updates local state. "Cancel" reverts. Delete button shows a confirm prompt then calls `DELETE /api/settings/customers/{id}` and redirects to `/goods-out/customers` on success.

### Addresses section

Table with columns: **Name**, **Street**, **Postal code**, **City**, **Country**, and an actions column (edit, delete).

**Add address:** inline form below the table. Fields: name, street, postal code, city, country (all optional strings). Calls `POST /api/settings/customer-addresses` with `customer_id`. On success, append to the local addresses list.

**Edit address:** inline row replacement form with the same fields. Calls `PATCH /api/settings/customer-addresses/{id}`. On success, replace the row in-place.

**Delete address:** inline confirm prompt. Calls `DELETE /api/settings/customer-addresses/{id}`. On success, remove from list.

---

## API Endpoints Used

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/api/settings/customers?per_page=500` | List page load |
| POST | `/api/settings/customers` | Create customer |
| GET | `/api/settings/customers/{id}` | Detail page load |
| PATCH | `/api/settings/customers/{id}` | Update customer |
| DELETE | `/api/settings/customers/{id}` | Delete customer |
| POST | `/api/settings/customer-addresses` | Create address |
| PATCH | `/api/settings/customer-addresses/{id}` | Update address |
| DELETE | `/api/settings/customer-addresses/{id}` | Delete address |
| GET | `/api/settings/legal-forms?per_page=500` | Legal form dropdown |

All routes are behind `auth:sanctum` + `role:manager,admin` middleware (existing).

---

## No Backend Changes Required

The existing `CustomerController` and `CustomerAddressController` in `App\Http\Controllers\Settings\` are complete and cover all required operations. No new routes, controllers, models, or resources needed.

---

## Out of Scope

- `ht_sender_names` linked to customers — not shown or managed here
- Customer search / filtering on the list page — dataset is small enough for client-side
- Pagination — `per_page=500` is sufficient given existing data volumes
