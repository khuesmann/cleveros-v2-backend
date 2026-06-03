# Domain — Goods In

[[00 — Module Overview]]

## Controllers

### GoodsInController
- `GET/POST /goods-in`
- `GET/PATCH/DELETE /goods-in/{goodsIn}`
- `POST /goods-in/{goodsIn}/articles`
- `PATCH/DELETE /goods-in/{goodsIn}/articles/{article}`
- `POST /goods-in/{goodsIn}/assign-slots` → assigns [[Model — WarehouseSlot]]
- `POST /goods-in/{goodsIn}/advance` → status state machine
- Uses: [[Model — GoodsIn]], [[Model — GoodsInArticle]], [[Model — GoodsInLog]], [[Model — GoodsInStatus]], [[Model — ArticlePrice]], [[Model — WarehouseItem]]

### GoodsInTraceController
- `GET /goods-in/{goodsIn}/trace`
- Traceability from delivery to production use

### GoodsInArticleTraceController
- `GET /goods-in/{goodsIn}/articles/{goodsInArticle}/trace`
- Per-article traceability

## Models

### [[Model — GoodsIn]]
- `belongsTo` → [[Model — Supplier]], [[Model — GoodsInStatus]]
- `hasMany` → [[Model — GoodsInArticle]], [[Model — GoodsInLog]]

### [[Model — GoodsInArticle]]
- `belongsTo` → [[Model — GoodsIn]], [[Model — Article]]

### [[Model — GoodsInStatus]]
- `hasMany` → [[Model — GoodsIn]]
- State machine: drives `advance` endpoint

### [[Model — GoodsInLog]]
- `belongsTo` → [[Model — GoodsIn]], [[Model — User]]

## Dependencies

- [[Domain — Settings]] → [[Model — Supplier]], [[Model — Article]], [[Model — ArticlePrice]]
- [[Domain — Warehouse]] → slot assignment on receive
