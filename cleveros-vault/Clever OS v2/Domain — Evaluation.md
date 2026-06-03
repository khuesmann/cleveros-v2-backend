# Domain — Evaluation

[[00 — Module Overview]]

## Controllers

### EvaluationController
- `GET /evaluation/shifts` — per-shift cost breakdown
- `GET /evaluation/products` — cost aggregated by product
- Uses: [[Model — ShiftItem]], [[Service — EvaluationCostService]]

## Service

→ [[Service — EvaluationCostService]]

## Dependencies

- [[Domain — Shifts]] → reads ShiftItem data
- [[Domain — Settings]] → [[Model — Article]], [[Model — ArticlePrice]] for ingredient costs

## Access

Requires `role:manager,admin,pro`
