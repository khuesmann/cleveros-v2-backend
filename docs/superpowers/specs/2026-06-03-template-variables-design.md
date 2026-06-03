# Template Variables — Design Spec

**Date:** 2026-06-03
**Status:** Approved

## Overview

A settings page for managing global tenant-level template variables — key/value pairs that are substituted into delivery note template fields (and future document templates) when generating PDFs. Variables are written as `{{key}}` in template text fields and resolved at generation time.

## Scope

- Global variables (shared across all templates for the tenant, not per-template)
- Full CRUD UI under Settings → Documents → Template Variables
- Variable resolution wired into `DeliveryNoteTemplateController::preview()` and `GoodsOutController` PDF generation
- UI follows the same slide-over panel pattern as `delivery-note-templates.vue`

## Data Model

**Table:** `template_variables` (tenant-scoped)

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | primary key |
| `key` | string(100) | unique, validated `[a-z0-9_]+` |
| `value` | text | the substitution text |
| `created_at` | timestamp | |
| `updated_at` | timestamp | |

Unique constraint on `key`. No soft deletes.

## Backend

### Migration
`database/migrations/tenant/2026_06_03_000001_create_template_variables_table.php`

### Model
`app/Models/TemplateVariable.php`
- `fillable = ['key', 'value']`

### Resource
`app/Http/Resources/Settings/TemplateVariableResource.php`
- Returns `id`, `key`, `value`

### Controller
`app/Http/Controllers/Settings/TemplateVariableController.php`
- `index` — paginated list (`per_page` up to 2000)
- `store` — validate key (`required|regex:/^[a-z0-9_]+$/|max:100|unique:template_variables`), value (`required|string`)
- `update` — same validation, ignore own record for uniqueness
- `destroy` — delete

### Variable Resolution Helper
A static method `TemplateVariable::resolve(string $text): string` on the model replaces all `{{key}}` occurrences using `str_replace` against a cached `pluck('value', 'key')` map. Placing it on the model avoids duplicating the logic across controllers.

Applied in:
- `DeliveryNoteTemplateController::preview()` — resolves `sender_address_line`, `right_column_content`, `info_text` before passing to the Blade view
- `GoodsOutController` PDF generation — same resolution applied when building real delivery notes

### Routes
`routes/settings.php` — add `Route::apiResource('template-variables', TemplateVariableController::class)` (no extra routes needed).

## Frontend

### New Page
`frontend/app/pages/settings/template-variables.vue`

Follows the exact pattern of `delivery-note-templates.vue`:
- `fetchVariables()` calls `GET /api/settings/template-variables?per_page=2000`
- List table: two columns — `{{key}}` (monospace, indigo) and value — plus Edit / Delete actions
- Slide-over panel for create and edit
- Form fields: `key` (text input, monospace, placeholder `e.g. company_name`) and `value` (textarea)
- Key field hint: "Lowercase letters, numbers and underscores only. Used as `{{key}}` in templates."
- Hint below the table: "Use `{{variable_name}}` in delivery note template fields — values are substituted when generating PDFs."
- `saving` / `deleting` state flags, same as existing pages

### Sidebar
`frontend/app/components/SettingsSidebar.vue` — add entry under "Documents":
```js
{ label: 'Template Variables', to: '/settings/template-variables' }
```
Placed after "Delivery Note Templates".

## UX Notes

- Variable keys are displayed as `{{key}}` in the list for clarity, but stored without braces
- Delete uses `confirm()` dialog consistent with `delivery-note-templates.vue`
- No pagination needed — variable counts will be small; load all with `per_page=2000`
- No variable picker / autocomplete in the template editor — out of scope for this iteration
