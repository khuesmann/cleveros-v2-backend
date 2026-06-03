# Domain — Warehouse

[[00 — Module Overview]]

## Structure

```
Warehouse
  └── WarehouseRow
        └── WarehouseColumn
              └── WarehouseSlot
                    └── WarehouseItem (polymorphic)
```

## Models

### [[Model — Warehouse]]
- `hasMany` → [[Model — WarehouseRow]]

### [[Model — WarehouseRow]]
- `belongsTo` → [[Model — Warehouse]]
- `hasMany` → [[Model — WarehouseColumn]]

### [[Model — WarehouseColumn]]
- `belongsTo` → [[Model — WarehouseRow]]
- `hasMany` → [[Model — WarehouseSlot]]

### [[Model — WarehouseSlot]]
- `belongsTo` → [[Model — WarehouseColumn]]
- `hasMany` → [[Model — WarehouseItem]]

### [[Model — WarehouseItem]]
- `belongsTo` → [[Model — WarehouseSlot]]
- Polymorphic: morph target for [[Model — ShiftItemStoredProduct]]

## Used By

- [[Domain — Goods In]] → `assign-slots` assigns incoming articles to warehouse slots
- [[Domain — Shifts]] → [[Model — ShiftItemStoredProduct]] stores produced goods with slot assignment

## Configuration

- `GET /settings/warehouses` + `POST /settings/warehouses/update`
- Managed via [[Domain — Settings]]
