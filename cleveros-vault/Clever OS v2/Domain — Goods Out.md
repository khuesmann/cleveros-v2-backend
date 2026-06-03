# Domain — Goods Out

[[00 — Module Overview]]

## Controllers

### GoodsOutController
- `GET/POST /goods-out`
- `GET/PATCH/DELETE /goods-out/{goodsOut}`
- `POST /goods-out/{goodsOut}/advance` — status state machine
- Uses: [[Model — GoodsOut]], [[Model — GoodsOutLog]], [[Model — GoodsOutStatus]]

### GoodsOutProductController
- `POST /goods-out/{goodsOut}/products`
- `PATCH/DELETE /goods-out/{goodsOut}/products/{goodsOutProduct}`
- Uses: [[Model — GoodsOut]], [[Model — GoodsOutProduct]], [[Model — Article]], [[Model — Product]]

### CollectivePickupController
- `GET /collective-pickups` — active pickups
- `GET /collective-pickups/completed`
- `POST /collective-pickups`
- `GET/DELETE /collective-pickups/{collectivePickup}`
- `POST /collective-pickups/{collectivePickup}/complete`
- `GET /collective-pickups/{collectivePickup}/available-goods-outs`
- `POST/DELETE /collective-pickups/{collectivePickup}/items/{collectivePickupItem}`
- Uses: [[Model — CollectivePickup]], [[Model — CollectivePickupItem]], [[Model — GoodsOut]], [[Model — Forwarder]]

## Models

### [[Model — GoodsOut]]
- `belongsTo` → [[Model — CustomerAddress]], [[Model — Forwarder]], [[Model — GoodsOutStatus]], [[Model — HtSenderName]]
- `hasMany` → [[Model — GoodsOutLog]], [[Model — GoodsOutProduct]]
- `hasOne` → [[Model — CollectivePickupItem]]

### [[Model — GoodsOutProduct]]
- `belongsTo` → [[Model — GoodsOut]], [[Model — PalletType]]

### [[Model — GoodsOutStatus]]
- `hasMany` → [[Model — GoodsOut]]
- State machine: drives `advance` endpoint

### [[Model — GoodsOutLog]]
- `belongsTo` → [[Model — GoodsOut]], [[Model — User]]

### [[Model — CollectivePickup]]
- `belongsTo` → [[Model — Forwarder]]
- `hasMany` → [[Model — CollectivePickupItem]]

### [[Model — CollectivePickupItem]]
- `belongsTo` → [[Model — CollectivePickup]], [[Model — GoodsOut]]

## Dependencies

- [[Domain — Settings]] → [[Model — Customer]], [[Model — CustomerAddress]], [[Model — Forwarder]], [[Model — HtSenderName]], [[Model — PalletType]]
- [[Domain — Orders]] → [[Model — Product]] (via GoodsOutProduct)
