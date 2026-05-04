# Clever OS v2

> Multi-tenant ERP for food manufacturing — from raw material intake to shipment, with HACCP compliance built in.

Clever OS v2 is a ground-up rewrite of a legacy Laravel 5 / Vue 2 system. It handles the full production lifecycle across isolated tenant environments, giving food manufacturers a single platform to manage warehousing, production, and logistics.

---

## What it does

- **Goods In** — receive raw materials, assign warehouse slots, trace batches through the facility
- **Production Shifts** — plan and record shift work: mixtures, brines, fruits, packagings, semi-finished products, and employee assignments
- **Goods Out** — pick products, advance through dispatch states, attach forwarder and pallet data
- **Orders** — manage customer orders and confirmations
- **Settings** — articles, suppliers, customers, warehouses, employees, work steps, recipes, and more
- **HACCP compliance** — trace data captured at every step

Each company gets its own isolated database. Tenants self-register; the platform provisions their database and seeds their first admin automatically.

---

## Stack

| Layer | Technology |
|---|---|
| Backend | Laravel 13, PHP 8.3+ |
| Multi-tenancy | stancl/tenancy v3 (separate DB per tenant) |
| Auth | Laravel Sanctum (Bearer tokens) |
| Frontend | Nuxt 4, Vue 3, Tailwind CSS |
| PDF export | barryvdh/laravel-dompdf |
| Excel export | Maatwebsite Excel |
| API docs | L5-Swagger |

---

## Getting started

### Prerequisites

- PHP 8.3+
- Composer
- Node 20+
- MySQL

### Backend

```bash
composer install
cp .env.example .env
php artisan key:generate

# Configure your database in .env, then:
php artisan migrate

# Create a central super-admin
php artisan admin:create admin@example.com secret
```

Or run the full setup in one command:

```bash
composer run setup
```

Start the dev server (API + queue + logs + Vite together):

```bash
composer run dev
```

### Frontend

```bash
cd frontend
npm install
npm run dev
```

The frontend runs at `http://localhost:3000` by default.

---

## Multi-tenancy

Tenants are resolved by subdomain. In local development, configure your `/etc/hosts` or a DNS wildcard so that `<tenant>.test` points to `127.0.0.1`, then set `APP_DOMAIN=test` in `.env`.

Register a new tenant via the public API:

```http
POST /api/register
Content-Type: application/json

{
  "company_name": "Acme Foods",
  "subdomain": "acme",
  "admin_email": "admin@acme.com",
  "admin_password": "secret"
}
```

This creates the tenant, provisions a fresh database (`tenantacme`), runs all ~80 migrations, and seeds the admin user — in one synchronous request. Deleting a tenant tears down its database automatically.

---

## Authentication

All tenant API routes require a Sanctum Bearer token. Obtain one via:

```http
POST /api/auth/login
X-Tenant: acme          # or use subdomain routing

{ "email": "...", "password": "..." }
```

Pass the token as `Authorization: Bearer <token>` on subsequent requests.

### Roles

| Role | Access |
|---|---|
| `admin` | Full access including settings |
| `manager` | Settings + all operational modules |
| `pro` | Operational modules (goods in/out, shifts, orders) |
| `worker` | Shift-level operations |

---

## API overview

```
POST   /api/register                  — tenant self-registration (public)
POST   /api/auth/login
POST   /api/auth/logout
GET    /api/auth/me

GET|POST|PUT|DELETE  /api/settings/*  — users, employees, articles, warehouses, products, recipes, ...
GET|POST|PUT|DELETE  /api/goods-in/*  — intake, advance state, trace
GET|POST|PUT|DELETE  /api/goods-out/* — dispatch, products, advance state
GET|POST|PUT|DELETE  /api/orders/*    — orders, confirm
GET|POST|PUT|DELETE  /api/shifts/*    — shift items, mixtures, fruits, brines, packagings, employees
```

Full interactive docs available at `/api/documentation` (Swagger UI) when running locally.

---

## Testing

```bash
composer run test
```

---

## License

Proprietary. All rights reserved.
