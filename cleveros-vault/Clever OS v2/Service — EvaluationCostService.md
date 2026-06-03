# Service — EvaluationCostService

[[00 — Module Overview]]

**File:** `app/Services/EvaluationCostService.php`

## Responsibility

Calculates production costs per shift and aggregates by product. Used by [[Domain — Evaluation]].

## Methods

### `computeShiftCosts(Collection $shifts): Collection`
- Input: collection of [[Model — ShiftItem]] records
- Output: per-shift cost breakdown with ingredient, labor, and packaging sub-totals
- Bulk-loads articles and prices to avoid N+1 queries

### `aggregateByProduct(Collection $shiftCosts): Collection`
- Input: output of `computeShiftCosts`
- Output: costs grouped by product

## Dependencies

- [[Model — Article]] — ingredient lookups
- [[Model — ArticlePrice]] — price lookups (bulk-loaded)
- [[Model — ShiftItem]] — shift data source

## Design Notes

- Uses bulk lookup optimisation: loads all relevant articles/prices upfront before iterating shifts
- Private helpers for ingredient, labor, and packaging cost sub-calculations
