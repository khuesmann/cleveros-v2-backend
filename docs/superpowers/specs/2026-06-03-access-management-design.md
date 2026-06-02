# Access Management Design

**Date:** 2026-06-03  
**Status:** Spec — not yet planned or implemented

## Problem

The current auth system uses coarse role-based middleware at the route group level (`role:manager,admin`). All users in a group get full access to everything in that group. There is no way to:

- Control access at a finer granularity (e.g., hide labor costs from certain workers)
- Let tenant admins configure what each role can do
- Signal to the frontend which UI elements to show or hide per user

## Approach: Flat Permission Codes

A `permissions` table holds named capability codes (e.g. `shifts.labor_costs`). Roles are assigned a subset of permissions via a pivot table. Tenant admins can adjust these assignments at runtime via a settings UI.

The backend checks permissions via Laravel Gate (`$user->can('shifts.labor_costs')`). The frontend fetches the user's permission list on login and uses a `usePermissions()` composable to conditionally render UI.

**Rejected alternatives:**
- Spatie Laravel Permission — heavy dependency, conflicts with existing custom role setup
- JSON blob on role — hard to query and hard to build admin UI around

## Data Layer

### `permissions` table

| column | type | notes |
|---|---|---|
| `id` | bigint PK | |
| `code` | string unique | e.g. `shifts.labor_costs` |
| `name` | string | human-readable, shown in settings UI |
| `module` | string | groups permissions in UI (`shifts`, `goods-in`, etc.) |
| `description` | string nullable | |
| timestamps | | |

### `role_permission` pivot

| column | type |
|---|---|
| `role_id` | bigint FK → roles.id (cascade delete) |
| `permission_id` | bigint FK → permissions.id (cascade delete) |

Composite PK on `(role_id, permission_id)`. No timestamps.

### Permission codes (seeded on tenant creation)

| code | module | name |
|---|---|---|
| `dashboard.access` | dashboard | View Dashboard |
| `settings.access` | settings | Access Settings |
| `goods-in.access` | goods-in | Access Goods In |
| `goods-out.access` | goods-out | Access Goods Out |
| `orders.access` | orders | Access Orders |
| `shifts.access` | shifts | Access Shifts |
| `shifts.labor_costs` | shifts | View Labor Costs |
| `evaluation.access` | evaluation | Access Evaluation |

New feature flags are added here as new modules are built.

### Default role assignments (seeded)

| permission | admin | manager | pro | worker |
|---|---|---|---|---|
| dashboard.access | ✓ | ✓ | ✓ | ✓ |
| settings.access | ✓ | ✓ | | |
| goods-in.access | ✓ | ✓ | ✓ | |
| goods-out.access | ✓ | ✓ | ✓ | |
| orders.access | ✓ | ✓ | ✓ | |
| shifts.access | ✓ | ✓ | ✓ | ✓ |
| shifts.labor_costs | ✓ | ✓ | | |
| evaluation.access | ✓ | ✓ | | |

These are defaults only — tenant admins can override them at runtime.

## Backend (to be detailed at implementation time)

- Register permissions with Laravel Gate in `AuthServiceProvider` (admin always passes via `Gate::before`)
- Load user permissions eagerly to avoid N+1 on every request
- `GET /api/auth/me` (or a dedicated `/api/auth/permissions`) returns the user's flat permission code array
- The existing `CheckRole` middleware stays for coarse route group access; feature-level checks use `$user->can()` inside controllers or resources
- `Permission` model with `belongsToMany(Role::class)` relationship
- `Role` model gets `belongsToMany(Permission::class)` relationship

## Frontend (to be detailed at implementation time)

- `usePermissions()` composable reads the permission list from the auth store (populated on login)
- `can('shifts.labor_costs')` helper returns boolean
- Components conditionally render sections/fields using `v-if="can('shifts.labor_costs')"`
- Navigation sidebar uses module-level access codes to show/hide nav items

## Settings UI (to be detailed at implementation time)

- New page accessible only to `admin` role: role-permission matrix
- Shows all modules and their permissions grouped, with toggles per role column
- Updates via a dedicated API endpoint (e.g. `PUT /api/settings/roles/{role}/permissions`)
