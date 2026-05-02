# Batch Auto-Populate from Recipe

**Date:** 2026-05-02

## Background

In v1, when creating a mixture, fruit, or semi-finished-product mixture batch, users only entered the batch amount. The per-article entries were derived from the product's recipe — not manually selected.

The current v2 implementation requires users to manually pick articles and amounts for each entry, which is incorrect. This spec restores the v1 behaviour.

## Scope

Three batch types are affected identically:

| Batch type | Controller | Recipe source | Entry model |
|---|---|---|---|
| Mixture | `ShiftItemMixtureController` | `recipeArticles` where `usage_type = 'mixture'` | `ShiftItemMixtureEntry` |
| Fruit | `ShiftItemFruitController` | `recipeArticles` where `usage_type = 'fruit'` | `ShiftItemFruitEntry` |
| SF Mixture | `ShiftItemSemiFinishedProductMixtureController` | `recipeProducts` | `ShiftItemSemiFinishedProductMixtureEntry` |

## Backend

### `store()` — all three controllers

- Remove `entries` from request validation entirely.
- After creating the batch record, load `$shiftItem->order->product->recipe` with the relevant relation eager-loaded.
- Auto-create entry records from the recipe:
  - Mixture / Fruit: iterate `recipeArticles` filtered by `usage_type`; set `article_name_id`, `supplier_id`, `planned_amount_per_mixture` from `planned_amount_units`, `is_auto_generated = true`.
  - SF Mixture: iterate `recipeProducts`; set `product_id`, `amount` from `planned_amount_units`.
- If the product has no recipe, or the recipe has no matching articles/products, the batch is created with no entries. This is not an error.
- Return the batch with entries loaded (no change to response shape).

### `update()` — all three controllers

- Remove `entries` from validation.
- Remove the `syncEntries` call.
- Only `amount` and `user_id` are updated.
- Entries are a snapshot taken at creation time and are never modified after.

### Private `syncEntries()` helper

- Remove from all three controllers (no longer used).

## Frontend (`frontend/app/pages/shifts/[id].vue`)

### `makeBatchState` factory

- Remove `entries` from the reactive `form`.
- Remove `addEntry` and `removeEntry` functions.
- `save()` sends only `{ amount }` — drop the `entries` mapping.
- Return value no longer exposes `addEntry` / `removeEntry`.

### Modal templates (mixtures, sf_mixtures, fruits sections)

- Remove the "Add entry" button.
- Remove the `v-for` entry rows with article/supplier selects and amount inputs.
- Keep the existing batch-list display of entries (auto-generated entries are shown as before).
- The save button disable condition drops the `!mixtureState.form.entries.length` check — only `!form.amount` gates the button.

## Edge cases

- **No recipe:** batch is saved with no entries. Display shows empty entry list.
- **Recipe changes after batch creation:** entries are not updated retroactively; they remain a snapshot from the time the batch was created.
