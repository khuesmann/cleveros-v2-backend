# Employee User Account Management

**Date:** 2026-06-10
**Scope:** `settings/employees` page — show linked user email and allow creating/editing login accounts inline.

## Problem

Employees can optionally be linked to a `User` account (`employee.user_id`), but the employees settings page shows no user information and provides no way to create or update a login account. Admins need to be able to set up a login for an employee so they can share credentials with that person.

## Approach

Extend the existing `EmployeeController` store/update endpoints to accept optional user fields. The frontend handles creation and editing of the linked user account within the employee edit panel — no separate page needed.

## Backend

### EmployeeResource

Add `user_email` to the resource output. Null when no user is linked.

```php
'user_email' => $this->whenLoaded('user', fn() => $this->user->email),
```

### EmployeeController

**`index()` and `show()`** — eager-load `user` alongside `position`.

**`store()` and `update()`** — accept two new optional fields:

| Field | Validation |
|---|---|
| `user_email` | `nullable\|email\|unique:users,email` (unique ignoring current user on update) |
| `user_password` | `nullable\|string\|min:8` |

Logic:
- No `user_email` sent → no user changes (existing behaviour preserved)
- Employee has no linked user + `user_email` sent → create `User` (requires `user_password`), link via `employee.user_id`
- Employee already has linked user + `user_email` sent → update email if changed; update password only if `user_password` is non-empty
- Attempting to create without `user_password` → validation error: `user_password is required when creating a login account`

## Frontend

### Table

Add an **Email** column between Position and the delete button. Employees with no linked account show `—`. The column is included in the existing search (filter by email).

### Employee interface

```ts
interface Employee {
  id: number
  name: string
  employee_position_id: number | null
  user_id: number | null
  user_email: string | null
  position?: EmployeePosition
}
```

### Edit panel — "Login account" section

Rendered below the Position field, separated by a divider.

**State: no account linked (`user_id === null`)**
- Heading: "Login account" with a "Create account" label or collapsed state
- Fields: Email (required to create) + Password (required to create)
- If either field is filled but the other is empty → `canSave` returns false with inline hint

**State: account exists (`user_id !== null`)**
- Email field — pre-filled, editable
- New password field — optional; placeholder "Leave blank to keep current"
- Small muted note: "Leave password blank to keep current."

### Form state

```ts
const form = reactive({
  name: '',
  employee_position_id: null as number | null,
  user_email: '' as string,
  user_password: '' as string,
})
```

`openEdit` populates `user_email` from `item.user_email ?? ''` and clears `user_password`.

`canSave` extended: if `user_id` is null and either `user_email` or `user_password` is non-empty, both must be present and valid.

`save()` includes `user_email` and `user_password` in the request body only when non-empty (avoids sending nulls that would clear the account on update).

After a successful save, the returned `Employee` resource (with `user_email`) is used to update the local list, so the table reflects the new email immediately.

## Error handling

- Duplicate email → backend returns 422 with `user_email` key; frontend shows it in `saveError`
- Password too short → same path
- All other save errors → existing `saveError` display

## Out of scope

- Deleting / unlinking a user account from this page
- Role assignment (handled elsewhere)
- Sending the credentials by email automatically
