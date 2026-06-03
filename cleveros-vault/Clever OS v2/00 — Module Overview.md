# Clever OS v2 — Module Overview

ERP system for food manufacturing. Laravel 12 backend with multi-tenancy (Stancl Tenancy).

## Domains

- [[Domain — Auth & Access]]
- [[Domain — Admin & Multi-Tenancy]]
- [[Domain — Settings]]
- [[Domain — Goods In]]
- [[Domain — Goods Out]]
- [[Domain — Orders]]
- [[Domain — Shifts]]
- [[Domain — Evaluation]]
- [[Domain — Warehouse]]

## Services

- [[Service — EvaluationCostService]]

## Architecture

- Multi-tenant: central DB holds [[Model — Tenant]] + [[Model — Domain]]; all other models live in tenant DBs
- Auth: Sanctum tokens + role middleware (manager, admin, pro)
- API surface split into route files per domain
- Warehouse uses a hierarchical slot system: Warehouse > Row > Column > Slot > Item