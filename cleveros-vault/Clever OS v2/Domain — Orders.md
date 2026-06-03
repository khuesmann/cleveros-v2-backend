# Domain — Orders

[[00 — Module Overview]]

## Controllers

### OrderController
- `GET/POST /orders`
- `GET/PATCH/DELETE /orders/{order}`
- `POST /orders/{order}/confirm`
- Uses: [[Model — Order]], [[Model — Product]], [[Model — ProductionLine]], [[Model — PalletType]], [[Model — ShiftItem]]

## Models

### [[Model — Order]]
- `belongsTo` → [[Model — Product]], [[Model — ProductionLine]], [[Model — PalletType]]
- `hasMany` → [[Model — ShiftItem]]

## Dependencies

- [[Domain — Settings]] → [[Model — Product]], [[Model — ProductionLine]], [[Model — PalletType]]
- [[Domain — Shifts]] → [[Model — ShiftItem]] (Order is the parent of shift work)

## Flow

Order confirmed → ShiftItems created against it → production tracked via Shifts domain
