# Domain — Settings

[[00 — Module Overview]]

All settings routes require `role:manager,admin`.

## Article Hierarchy

```
ArticleBaseType
  └── ArticleType
        └── ArticleSubType
              └── ArticleName
                    └── Article (with Supplier, ArticlePackagingName)
                          ├── ArticlePrice
                          └── ArticleNutrition
```

### Controllers & Routes
- `GET/POST /settings/article-base-types` → [[Model — ArticleBaseType]]
- `GET/POST /settings/article-types` → [[Model — ArticleType]]
- `GET/POST /settings/article-sub-types` → [[Model — ArticleSubType]]
- `GET/POST /settings/article-names` → [[Model — ArticleName]]
- `GET/POST /settings/articles` → [[Model — Article]]
- `GET/POST /settings/article-packaging-names` → [[Model — ArticlePackagingName]]
- `GET /settings/article-prices` + `POST/DELETE` → [[Model — ArticlePrice]]
- `GET/POST /settings/article-nutritions` → [[Model — ArticleNutrition]]

## Recipe & Product

```
Recipe
  ├── RecipeArticle (ingredient list by ArticleName + Supplier)
  ├── RecipeProduct (output products)
  └── Product
        ├── ProductWorkStep (WorkStep per product)
        └── used by Order → ShiftItem
```

### Controllers & Routes
- `GET/POST /settings/recipes` → [[Model — Recipe]]
- `POST/DELETE /settings/recipes/{recipe}/articles` → [[Model — RecipeArticle]]
- `POST/DELETE /settings/recipes/{recipe}/products` → [[Model — RecipeProduct]]
- `GET/POST /settings/products` → [[Model — Product]]
- `POST/DELETE /settings/products/{product}/work-steps` → [[Model — ProductWorkStep]]
- `GET/POST /settings/production-lines` → [[Model — ProductionLine]]
- `GET/POST /settings/work-steps` → [[Model — WorkStep]]
- `GET/POST /settings/work-step-types` → [[Model — WorkStepType]]

## Suppliers & Logistics

- `GET/POST /settings/suppliers` → [[Model — Supplier]]
- `GET/POST /settings/forwarders` → [[Model — Forwarder]]
- `GET/POST /settings/pallet-types` → [[Model — PalletType]]

## Customers

```
LegalForm
  ├── Supplier
  └── Customer
        ├── CustomerAddress (used by GoodsOut)
        └── HtSenderName (used by GoodsOut)
```

### Controllers & Routes
- `GET/POST /settings/legal-forms` → [[Model — LegalForm]]
- `GET/POST /settings/customers` → [[Model — Customer]]
- `GET/POST /settings/customer-addresses` → [[Model — CustomerAddress]]
- `GET/POST /settings/ht-sender-names` → [[Model — HtSenderName]]

## HR

- `GET/POST /settings/employee-positions` → [[Model — EmployeePosition]]
- `GET/POST /settings/employees` → [[Model — Employee]]

## Warehouse Configuration

- `GET /settings/warehouses` + `POST /settings/warehouses/update` → [[Model — Warehouse]]

## Models

### [[Model — Article]]
- `belongsTo` → [[Model — Supplier]], [[Model — ArticleName]], [[Model — ArticlePackagingName]], [[Model — ArticleSubType]]
- `hasMany` → [[Model — GoodsInArticle]], [[Model — ArticlePrice]]

### [[Model — ArticleName]]
- `belongsTo` → [[Model — ArticleSubType]]
- `hasMany` → [[Model — Article]]

### [[Model — ArticleSubType]]
- `belongsTo` → [[Model — ArticleType]]

### [[Model — ArticleType]]
- `belongsTo` → [[Model — ArticleBaseType]]
- `hasMany` → [[Model — ArticleSubType]]

### [[Model — ArticleBaseType]]
- `hasMany` → [[Model — ArticleType]]

### [[Model — ArticlePrice]]
- `belongsTo` → [[Model — Article]]

### [[Model — ArticleNutrition]]
- `belongsTo` → [[Model — Article]]

### [[Model — Recipe]]
- `hasMany` → [[Model — RecipeArticle]], [[Model — RecipeProduct]], [[Model — Product]]

### [[Model — RecipeArticle]]
- `belongsTo` → [[Model — Recipe]], [[Model — ArticleName]], [[Model — Supplier]]

### [[Model — RecipeProduct]]
- `belongsTo` → [[Model — Recipe]], [[Model — Product]]

### [[Model — Product]]
- `belongsTo` → [[Model — Recipe]], [[Model — ProductionLine]], [[Model — PalletType]], [[Model — ArticleSubType]]
- `hasMany` → [[Model — ProductWorkStep]], [[Model — Order]]

### [[Model — ProductWorkStep]]
- `belongsTo` → [[Model — Product]], [[Model — WorkStep]]

### [[Model — Supplier]]
- `belongsTo` → [[Model — LegalForm]]
- `hasMany` → [[Model — Article]], [[Model — GoodsIn]]

### [[Model — Customer]]
- `belongsTo` → [[Model — LegalForm]]
- `hasMany` → [[Model — CustomerAddress]], [[Model — HtSenderName]]

### [[Model — CustomerAddress]]
- `belongsTo` → [[Model — Customer]]
- `hasMany` → [[Model — GoodsOut]]

### [[Model — Employee]]
- `belongsTo` → [[Model — EmployeePosition]], [[Model — User]]

### [[Model — WorkStep]]
- `belongsTo` → [[Model — WorkStepType]]
