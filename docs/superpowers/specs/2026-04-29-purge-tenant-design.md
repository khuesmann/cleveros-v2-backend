# Purge Tenant Artisan Command — Design Spec

**Date:** 2026-04-29
**Status:** Approved

## Problem

When a tenant self-registers via `POST /api/register`, three things happen in sequence:

1. Tenant + Domain records created in the central DB
2. `TenantCreated` fires → CreateDatabase → MigrateDatabase → SeedDatabase

If step 2 fails partway through (e.g. DB creation succeeds but seeding throws), the tenant is left in a broken partial state. The subdomain is claimed, the database may or may not exist, and there is no built-in way to free it up. This command provides the manual recovery path.

## Command Interface

```
php artisan tenant:purge {tenant : Tenant ID (subdomain slug)}
                         [--force : Skip confirmation prompt]
```

**File:** `app/Console/Commands/TenantPurge.php`

Example interaction:

```
$ php artisan tenant:purge acme

 WARNING! This will permanently delete tenant 'acme' (acme.clever.test)
 and drop its database. This cannot be undone.

 Do you want to continue? (yes/no) [no]: yes

Deleting tenant database...
Deleting tenant record...
Tenant 'acme' purged successfully.
```

`--force` skips the confirmation prompt (useful in scripts).

## Deletion Logic

1. **Look up** — `Tenant::find($id)`. If `null`, print error and return `FAILURE`.
2. **Confirm** — display tenant name + primary domain, require explicit `yes` unless `--force`.
3. **Delete** — call `$tenant->delete()`, which fires `TenantDeleted → DeleteDatabase` via the pipeline already wired in `TenancyServiceProvider`.
   - The `domains` row cascades automatically via the `onDelete('cascade')` FK.
4. **Partial-state fallback** — wrap step 3 in try/catch. If the tenant database does not exist (registration failed before `CreateDatabase`), catch the exception, warn the operator, then manually clean up central records: `$tenant->domains()->delete()` + `$tenant->forceDelete()`.
5. Return `SUCCESS`.

## Error Handling

| Situation | Output | Return code |
|---|---|---|
| Tenant ID not found | `error("Tenant '{$id}' not found.")` | `FAILURE` |
| Operator declines confirmation | `info('Purge cancelled.')` | `SUCCESS` |
| Database does not exist | `warn('Database did not exist — skipping drop.')` then delete central records | `SUCCESS` |
| Unexpected DB error | re-throw | (exception) |

All output goes to the console. No Laravel log file writes — this is a manual recovery tool.

## Out of Scope

- Listing all broken tenants automatically
- Scheduled/automated purge
- Purging by domain name (tenant ID is the canonical identifier)
