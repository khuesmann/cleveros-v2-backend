# Company Settings — Design Spec

**Date:** 2026-06-08
**Status:** Approved

## Overview

A new "Company" settings page where the tenant can enter general company information and upload a logo. The company logo is used in all non-delivery-note PDFs (e.g., GoodsIn Bestellung, and future document types). Delivery note templates retain their own per-template logos unchanged.

## Scope

- Singleton `company_settings` record per tenant
- Fields: company name, street, city, zip, country, phone, email, VAT number, website, logo
- New settings page `/settings/company` — top of the settings sidebar
- `GoodsInBestellungController` updated to use the company logo
- All future PDF controllers use the company logo via the same pattern

## Data Model

**Table:** `company_settings` (tenant-scoped, always one row)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | primary key |
| `company_name` | string(255) | nullable |
| `street` | string(255) | nullable |
| `city` | string(255) | nullable |
| `zip` | string(20) | nullable |
| `country` | string(255) | nullable |
| `phone` | string(100) | nullable |
| `email` | string(255) | nullable |
| `vat_number` | string(100) | nullable |
| `website` | string(255) | nullable |
| `logo_path` | string | nullable |
| `created_at` | timestamp | |
| `updated_at` | timestamp | |

All fields nullable — the row can exist with only partial data. No soft deletes.

## Backend

### Migration
`database/migrations/tenant/2026_06_08_000001_create_company_settings_table.php`

### Model
`app/Models/CompanySetting.php`
- `fillable`: all text columns (not `logo_path` — set explicitly after upload)
- `static getInstance(): static` — `firstOrCreate([])`, always returns the single row

### Resource
`app/Http/Resources/Settings/CompanySettingResource.php`
- Returns all text fields + `logo_url` (full public URL built from `logo_path`, or `null`)

### Controller
`app/Http/Controllers/Settings/CompanySettingController.php`

**`show()`** — returns `CompanySettingResource` for `CompanySetting::getInstance()`.

**`update(Request $request)`** — validates:
- All text fields: `nullable|string|max:255` (zip: `max:20`, phone: `max:100`)
- `logo`: `nullable|file|mimes:jpg,jpeg,png,svg|max:2048`

Saves text fields, then handles logo upload:
- Old logo deleted from `Storage::disk('public')` if a new one is provided
- Logo stored at `tenants/{tenant_id}/company/logo.{ext}`
- `logo_path` updated on the model

Returns `CompanySettingResource`.

### Routes
`routes/settings.php`:
```php
Route::get('company', [CompanySettingController::class, 'show']);
Route::post('company', [CompanySettingController::class, 'update']);
```

### PDF Integration
`GoodsInBestellungController::print()` replaces the template-logo lookup with:
```php
$logoPath = CompanySetting::getInstance()->logo_path
    ? Storage::disk('public')->path(CompanySetting::getInstance()->logo_path)
    : null;
```

Future PDF controllers follow the same pattern.

## Frontend

### New Page
`frontend/app/pages/settings/company.vue`

Single-form page (no slide-over — one record only). On mount: `GET /api/settings/company`. Save: `POST /api/settings/company` as `multipart/form-data` when a logo file is selected, `application/json` otherwise.

**Field layout:**
- Logo — image upload with preview of current logo (or placeholder if none). File picker on click.
- Company name (full width)
- Street (full width)
- City + ZIP (two fields side by side)
- Country
- Phone
- Email
- VAT number
- Website
- Save button with `saving` state flag

Logo URL constructed from `logo_url` returned by the API.

### Sidebar
`frontend/app/components/SettingsSidebar.vue` — add "Company" entry at the **top** of the sidebar, above the Documents section.

## Notes

- Delivery note template logos are unchanged — they remain per-template and are used only for delivery note PDFs
- Company logo and company text fields are not connected to the `template_variables` system
- `CompanySetting::getInstance()` is safe to call at any time — creates the row on first access
