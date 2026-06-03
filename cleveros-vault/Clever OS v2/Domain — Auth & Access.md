# Domain — Auth & Access

[[00 — Module Overview]]

## Controllers

### AuthController
- `POST /auth/login`
- `POST /auth/logout`
- `GET /auth/me`
- `PATCH /auth/profile`
- `PATCH /auth/password`
- Uses: [[Model — User]]

### Settings — UserController
- `GET/POST /settings/users`
- Uses: [[Model — User]], [[Model — Role]]

## Models

### [[Model — User]]
- `belongsToMany` → [[Model — Role]]
- Used by: [[Model — Employee]], [[Model — GoodsInLog]], [[Model — GoodsOutLog]], [[Model — ShiftItemMixture]], [[Model — ShiftItemFruit]]

### [[Model — Role]]
- `belongsToMany` → [[Model — User]]

## Authorization

Route middleware: `auth:sanctum` + `role:manager,admin,pro`
- manager, admin: full access including Settings
- pro: operational routes (Goods In/Out, Orders, Shifts, Evaluation)
