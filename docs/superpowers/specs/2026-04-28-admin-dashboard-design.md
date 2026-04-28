# Admin Dashboard Design

## Overview

A Blade-based super-admin web panel served by Laravel at `/admin`. Replaces the default Laravel welcome page. Provides a single-page overview of all tenants with management capabilities, protected by session authentication against a central `admins` table.

No build step. No separate SPA. Alpine.js (CDN) handles reactivity within Blade templates; Tailwind CSS (CDN) handles styling.

---

## Auth

### Central `admins` table

Stored in the central database (not any tenant DB). Schema:

| column       | type         | notes                        |
|--------------|--------------|------------------------------|
| id           | bigint PK    | auto-increment               |
| email        | varchar(255) | unique                       |
| password     | varchar(255) | bcrypt hash                  |
| created_at   | timestamp    |                              |
| updated_at   | timestamp    |                              |

A custom `admin` guard is registered in `config/auth.php`, pointing at `App\Models\Admin` and the `admins` table. This keeps super-admin session state entirely separate from tenant user sessions.

### Master admin seeder

`database/seeders/AdminSeeder.php` reads `ADMIN_EMAIL` and `ADMIN_PASSWORD` from `.env` and upserts the master admin record. Called from `DatabaseSeeder`.

Required `.env` keys:
```
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=secret
```

### `admin:create` Artisan command

`php artisan admin:create {email} {password}`

Hashes the password with `bcrypt` and inserts a new row into `admins`. Errors if email already exists. Usable after initial setup to add additional super-admins.

### Login / logout

| route              | method | controller                          |
|--------------------|--------|-------------------------------------|
| `/admin/login`     | GET    | `AdminLoginController@showLogin`    |
| `/admin/login`     | POST   | `AdminLoginController@login`        |
| `/admin/logout`    | POST   | `AdminLoginController@logout`       |

Login uses `Auth::guard('admin')->attempt()`. On success, redirects to `/admin`. On failure, returns back with a validation error. Logout invalidates the session and redirects to `/admin/login`.

All `/admin` routes (except login) are protected by Laravel's built-in `auth:admin` middleware (passes the `admin` guard name to the existing `Authenticate` middleware — no custom middleware needed).

---

## Routes

```
GET    /admin                           → AdminDashboardController@index
GET    /admin/api/stats                 → AdminApiController@stats
GET    /admin/api/tenants               → AdminApiController@tenants
POST   /admin/api/tenants               → AdminApiController@store
DELETE /admin/api/tenants/{id}          → AdminApiController@destroy
GET    /admin/api/tenants/{id}/token    → AdminApiController@token
GET    /admin/api/tenants/{id}/stats    → AdminApiController@tenantStats
```

All `/admin/api/*` routes return JSON and require the `auth:admin` middleware.

Routes are registered in a dedicated `routes/admin.php` file, loaded from `bootstrap/app.php` (or `RouteServiceProvider` if one exists).

---

## Controllers

### `AdminLoginController`

- `showLogin()` — returns `admin.login` Blade view (guest guard redirect if already authed)
- `login(Request $request)` — validates `email`/`password`, calls `Auth::guard('admin')->attempt()`, redirects
- `logout(Request $request)` — logs out, invalidates session, redirects to login

### `AdminDashboardController`

- `index()` — returns `admin.dashboard` Blade view; no data passed (Alpine fetches everything)

### `AdminApiController`

All methods return `response()->json(...)`.

**`stats()`**
```json
{
  "total_tenants": 12,
  "new_this_month": 3
}
```
Queries the central `tenants` table. "New this month" = `created_at >= start of current month`.

**`tenants()`**
```json
[
  {
    "id": "acme",
    "name": "Acme Corp",
    "domain": "acme.localhost",
    "created_at": "2026-01-15T10:00:00Z",
    "db_ok": true
  }
]
```
Lists all tenants with their primary domain. `db_ok` is determined by checking whether the tenant's SQLite file exists on disk (`file_exists(database_path('tenants/' . $tenant->id . '.sqlite'))` or equivalent path per `SQLiteDatabaseManager` config).

**`store(Request $request)`**
Validates `name` (required, string) and `domain` (required, string, unique in `domains`). Creates tenant via `Tenant::create(['id' => Str::slug($validated['name']), 'name' => $validated['name']])` then `$tenant->domains()->create(['domain' => $validated['domain']])`. Runs tenant DB migrations via `$tenant->run(fn () => Artisan::call('migrate', ['--force' => true]))`. Returns the created tenant object (same shape as list item).

**`destroy($id)`**
Finds tenant, deletes domain records, deletes tenant record, deletes SQLite DB file. Returns `204`.

**`token($id)`**
Finds tenant, switches to tenant DB context, creates a Sanctum token for the first `admin`-role user (or any admin user), returns `{ "token": "..." }`. If no admin user exists in the tenant, returns `422` with a message.

**`tenantStats($id)`**
Switches to tenant DB context, queries counts:
```json
{
  "users": 12,
  "orders": 40,
  "shifts": 5
}
```

---

## Blade + Alpine.js Structure

```
resources/views/admin/
  login.blade.php        — standalone login form, no nav shell
  layout.blade.php       — top nav: logo, "Tenants" link, admin email, logout button
  dashboard.blade.php    — extends layout; single Alpine component
```

### Top nav (layout.blade.php)

Dark background (`#1e293b`), white logo text, nav links in muted color, admin email + logout on the right. Matches mockup option A.

### Dashboard Alpine component

Mounted on the `<div x-data="dashboard()">` wrapper in `dashboard.blade.php`.

**State:**
```js
{
  stats: null,          // { total_tenants, new_this_month }
  tenants: [],          // array of tenant objects
  loading: true,
  showAddModal: false,
  newTenant: { name: '', domain: '' },
  addError: null,
  deleteConfirm: null,  // tenant id pending delete
  copiedToken: null,    // tenant id whose token was just copied
}
```

**On mount:** fetches `/admin/api/stats` and `/admin/api/tenants` in parallel, sets `loading = false`.

**Add tenant:** Opens modal → POST to `/admin/api/tenants` → on success closes modal and re-fetches tenant list. On error, shows validation message inline.

**Delete tenant:** Clicking Delete sets `deleteConfirm = tenant.id` and shows an inline confirm prompt in the row. Confirming sends DELETE to `/admin/api/tenants/{id}` → re-fetches list.

**Copy token:** Clicking "Token" calls GET `/admin/api/tenants/{id}/token`, copies to clipboard, briefly sets `copiedToken = id` to show a "Copied!" label.

**Per-tenant stats:** Each row has an expand chevron. Clicking it fetches `/admin/api/tenants/{id}/stats` and shows user/order/shift counts inline below the row.

**DB status indicator:** Green dot + "DB OK" if `db_ok === true`, red dot + "DB Error" otherwise.

---

## Summary stats bar

Three cards below the nav (before the tenant table):

| Card | Value |
|------|-------|
| Total Tenants | `stats.total_tenants` |
| New This Month | `stats.new_this_month` |
| Active DBs | count of tenants where `db_ok === true` |

---

## Migration

`database/migrations/YYYY_MM_DD_000000_create_admins_table.php`

The `admins` table is a central table (same DB as `tenants` and `domains`). It lives in the standard `database/migrations/` directory alongside the existing tenants/domains migrations. The migration creates the `admins` table with the schema above.

---

## File List

| file | action |
|------|--------|
| `database/migrations/central/..._create_admins_table.php` | create |
| `database/seeders/AdminSeeder.php` | create |
| `database/seeders/DatabaseSeeder.php` | modify — call AdminSeeder |
| `app/Models/Admin.php` | create — extends Authenticatable, uses central DB |
| `config/auth.php` | modify — add `admin` guard + provider |
| `app/Console/Commands/AdminCreate.php` | create |
| `app/Http/Controllers/Admin/AdminLoginController.php` | create |
| `app/Http/Controllers/Admin/AdminDashboardController.php` | create |
| `app/Http/Controllers/Admin/AdminApiController.php` | create |
| `routes/admin.php` | create |
| `bootstrap/app.php` | modify — load admin routes |
| `resources/views/admin/login.blade.php` | create |
| `resources/views/admin/layout.blade.php` | create |
| `resources/views/admin/dashboard.blade.php` | create |
| `.env.example` | modify — add ADMIN_EMAIL, ADMIN_PASSWORD |
