# Domain — Shifts

[[00 — Module Overview]]

## Controllers

### ShiftItemController
- `GET/POST /shifts`
- `GET/PATCH/DELETE /shifts/{shiftItem}`
- `POST /shifts/{shiftItem}/advance` — state machine
- Uses: [[Model — ShiftItem]], [[Model — Order]], [[Model — ShiftState]]

### ShiftItemMixtureController
- `POST/PATCH/DELETE /shifts/{shiftItem}/mixtures`
- Uses: [[Model — ShiftItemMixture]], [[Model — ShiftItemMixtureEntry]]

### ShiftItemFruitController
- `POST/PATCH/DELETE /shifts/{shiftItem}/fruits`
- Uses: [[Model — ShiftItemFruit]], [[Model — ShiftItemFruitEntry]]

### ShiftItemBrineController
- `POST/PATCH/DELETE /shifts/{shiftItem}/brines`
- Uses: [[Model — ShiftItemBrine]]

### ShiftItemPackagingController
- `POST/PATCH/DELETE /shifts/{shiftItem}/packagings`
- Uses: [[Model — ShiftItemPackaging]]

### ShiftItemEmployeeController
- `POST/PATCH/DELETE /shifts/{shiftItem}/employees`
- Uses: [[Model — ShiftEmployee]], [[Model — Employee]], [[Model — WorkStep]]

### ShiftItemSemiFinishedProductMixtureController
- `POST/PATCH/DELETE /shifts/{shiftItem}/semi-finished-mixtures`
- Uses: [[Model — ShiftItemSemiFinishedProductMixture]], [[Model — ShiftItemSemiFinishedProductMixtureEntry]]

### ShiftItemStoredProductController
- `GET /shifts/stored-products/{storedProduct}`
- `POST/PATCH/DELETE /shifts/{shiftItem}/stored-products`
- `POST /shifts/{shiftItem}/stored-products/{storedProduct}/assign-slots`
- Uses: [[Model — ShiftItemStoredProduct]], [[Model — WarehouseItem]]

### ShiftItemWeightControlController
- `POST/PATCH/DELETE /shifts/{shiftItem}/weight-controls`
- Uses: [[Model — ShiftItemWeightControl]]

### ShiftTypeController
- `GET /shifts/types`
- Uses: [[Model — ShiftType]]

## Models

### [[Model — ShiftItem]]
- `belongsTo` → [[Model — Order]], [[Model — ShiftType]], [[Model — ShiftState]]
- `hasMany` → [[Model — ShiftItemMixture]], [[Model — ShiftItemFruit]], [[Model — ShiftItemBrine]], [[Model — ShiftItemPackaging]], [[Model — ShiftEmployee]], [[Model — ShiftItemSemiFinishedProductMixture]], [[Model — ShiftItemStoredProduct]], [[Model — ShiftItemWeightControl]]

### [[Model — ShiftItemMixture]]
- `belongsTo` → [[Model — ShiftItem]], [[Model — User]]
- `hasMany` → [[Model — ShiftItemMixtureEntry]]

### [[Model — ShiftItemMixtureEntry]]
- `belongsTo` → [[Model — ShiftItemMixture]], [[Model — ArticleName]], [[Model — Supplier]]

### [[Model — ShiftItemFruit]]
- `belongsTo` → [[Model — ShiftItem]], [[Model — User]]
- `hasMany` → [[Model — ShiftItemFruitEntry]]

### [[Model — ShiftItemFruitEntry]]
- `belongsTo` → [[Model — ShiftItemFruit]], [[Model — ArticleName]], [[Model — Supplier]]

### [[Model — ShiftItemBrine]]
- `belongsTo` → [[Model — ShiftItem]], [[Model — ArticleName]], [[Model — Supplier]]

### [[Model — ShiftItemPackaging]]
- `belongsTo` → [[Model — ShiftItem]], [[Model — ArticleName]], [[Model — Supplier]], [[Model — Article]]

### [[Model — ShiftEmployee]]
- `belongsTo` → [[Model — ShiftItem]], [[Model — Employee]], [[Model — WorkStep]]

### [[Model — ShiftItemSemiFinishedProductMixture]]
- `belongsTo` → [[Model — ShiftItem]], [[Model — User]]
- `hasMany` → [[Model — ShiftItemSemiFinishedProductMixtureEntry]]

### [[Model — ShiftItemSemiFinishedProductMixtureEntry]]
- `belongsTo` → [[Model — ShiftItemSemiFinishedProductMixture]], [[Model — Product]]

### [[Model — ShiftItemStoredProduct]]
- `belongsTo` → [[Model — ShiftItem]], [[Model — PalletType]]
- `morphMany` → [[Model — WarehouseItem]]

### [[Model — ShiftItemWeightControl]]
- `belongsTo` → [[Model — ShiftItem]]

### [[Model — ShiftType]]
- `hasMany` → [[Model — ShiftItem]]

### [[Model — ShiftState]]
- `hasMany` → [[Model — ShiftItem]]

## Dependencies

- [[Domain — Orders]] → [[Model — Order]] (parent)
- [[Domain — Settings]] → [[Model — Employee]], [[Model — WorkStep]], [[Model — ArticleName]], [[Model — Supplier]], [[Model — Article]], [[Model — Product]], [[Model — PalletType]]
- [[Domain — Warehouse]] → slot assignment for stored products
- [[Service — EvaluationCostService]] → reads ShiftItem for cost analysis
