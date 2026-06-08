# Goods-In HACCP — Design Spec

**Date:** 2026-06-08
**Status:** Approved

---

## Overview

Port v1's goods-in HACCP feature to v2. Each goods-in record can have one HACCP check attached to it. The check captures a visual inspection (6 yes/no questions), two temperature readings, and an optional bio-goods sub-section. The result can be downloaded as a PDF.

---

## Data Model

Table `goods_in_haccps` already exists in the v2 migration (`2026_04_26_200069_create_goods_in_haccps_table.php`). No schema changes needed.

Columns:
- `goods_in_id` — FK to `goods_ins`, cascade delete
- `supplier_id` — nullable FK to `suppliers`, null on delete (pre-filled from goods-in, overridable)
- `user_id` — nullable FK to `users`, null on delete (set to the authenticated user on every save)
- `delivery_slip` — string, nullable (pre-filled from `goods_in.delivery_slip`, overridable)
- `view_control` — JSON: `{ is_truck_clean, is_packaging_clean, is_damaged, is_labeled_correctly, is_mhd_correct, is_looking_typically }` — each value is `true` (yes) or `false` (no)
- `bio` — JSON or null: `{ bio_labeling_correct, bio_amounts_correct }` — null means no bio section
- `temperature_cargo` — decimal(5,2), nullable
- `temperature_between_goods` — decimal(5,2), nullable

---

## Backend

### Model: `App\Models\GoodsInHaccp`

- `$fillable`: all columns listed above
- `$casts`: `view_control => 'array'`, `bio => 'array'`
- Relationships: `belongsTo(GoodsIn)`, `belongsTo(Supplier)`, `belongsTo(User)`

### Relationship on `GoodsIn`

Add `haccp(): HasOne` to `App\Models\GoodsIn`. Load it in `GoodsInController::loadedGoodsIn()` alongside existing relations.

### Resource: `App\Http\Resources\GoodsIn\GoodsInHaccpResource`

Flat resource returning all HACCP fields including nested `supplier` (id + name).

### Update `GoodsInResource`

Add `'haccp' => GoodsInHaccpResource::make($this->whenLoaded('haccp'))`.

### Controller: `App\Http\Controllers\GoodsIn\GoodsInHaccpController`

Three actions:

**`upsert(Request $request, GoodsIn $goodsIn)`** — `PUT /api/goods-in/{goodsIn}/haccp`

Validation:
- `supplier_id` — nullable, integer, exists:suppliers,id
- `delivery_slip` — nullable, string, max:255
- `view_control` — required, array
- `view_control.is_truck_clean` — required, boolean
- `view_control.is_packaging_clean` — required, boolean
- `view_control.is_damaged` — required, boolean
- `view_control.is_labeled_correctly` — required, boolean
- `view_control.is_mhd_correct` — required, boolean
- `view_control.is_looking_typically` — required, boolean
- `temperature_cargo` — nullable, numeric
- `temperature_between_goods` — nullable, numeric
- `bio` — nullable, array
- `bio.bio_labeling_correct` — required_with:bio, boolean
- `bio.bio_amounts_correct` — required_with:bio, boolean

Logic:
- `updateOrCreate(['goods_in_id' => $goodsIn->id], [...validated + user_id])` 
- If `supplier_id` not provided, default to `$goodsIn->supplier_id`
- If `delivery_slip` not provided, default to `$goodsIn->delivery_slip`
- Returns the full `GoodsInResource` (with `haccp` loaded) so the frontend can update in one round-trip

**`destroy(GoodsIn $goodsIn)`** — `DELETE /api/goods-in/{goodsIn}/haccp`

- Finds `$goodsIn->haccp`, aborts 404 if none, deletes and returns 204

**`pdf(GoodsIn $goodsIn)`** — `GET /api/goods-in/{goodsIn}/haccp/pdf`

- Aborts 404 if no HACCP record exists
- Loads: `goodsIn.supplier`, `goodsIn.articles.article.articleName`, `goodsIn.articles.article.packagingName`, `haccp.supplier`, `haccp.user`
- Renders `resources/views/print/goods-in-haccp/index.blade.php` via DomPDF
- Downloads as `haccp-{goodsIn->id}.pdf`

### Routes (`routes/goods-in.php`)

```php
Route::put('/{goodsIn}/haccp',        [GoodsInHaccpController::class, 'upsert']);
Route::delete('/{goodsIn}/haccp',     [GoodsInHaccpController::class, 'destroy']);
Route::get('/{goodsIn}/haccp/pdf',    [GoodsInHaccpController::class, 'pdf']);
```

Middleware: same `auth:sanctum, role:manager,admin,pro` group as the rest.

---

## PDF

**Blade:** `resources/views/print/goods-in-haccp/index.blade.php`

Standalone HTML (no Blade layout inheritance), same CSS style as `goods-in-bestellung`. Always renders all three sections — no version logic.

Sections:
1. **Header** — "HACCP Wareneingang", goods-in ID, delivery date
2. **Delivery info** — supplier name, delivery slip, article list (name + quantity)
3. **Visual inspection** — 6 labelled rows with Yes/No value
4. **Temperature control** — cargo hold temp, between-goods temp, with the limit note (+7°C / -18°C)
5. **Bio section** — only rendered if `haccp.bio` is not null; shows both bio check results
6. **Footer** — employee name (from `haccp.user.name`), updated_at date and time

---

## Frontend

**File:** `frontend/app/pages/goods-in/[id].vue`

### Types

Add `GoodsInHaccp` interface:
```ts
interface GoodsInHaccp {
  id: number
  supplier_id: number | null
  delivery_slip: string | null
  view_control: {
    is_truck_clean: boolean | null
    is_packaging_clean: boolean | null
    is_damaged: boolean | null
    is_labeled_correctly: boolean | null
    is_mhd_correct: boolean | null
    is_looking_typically: boolean | null
  } | null
  temperature_cargo: string | null
  temperature_between_goods: string | null
  bio: {
    bio_labeling_correct: boolean | null
    bio_amounts_correct: boolean | null
  } | null
  supplier?: Supplier
}
```

Add `haccp?: GoodsInHaccp | null` to the `GoodsIn` interface.

### HACCP button

Add a "HACCP" button to the page header (next to the advance/delete buttons). Badge it green if a HACCP record exists, grey if not.

### Modal state

```ts
const haccpModalOpen = ref(false)
const haccpSaving    = ref(false)
const haccpDeleting  = ref(false)
const haccpError     = ref('')
```

HACCP form reactive object mirrors the validation shape:
- `supplier_id`, `delivery_slip`
- `view_control`: 6 boolean|null fields
- `temperature_cargo`, `temperature_between_goods` (string inputs)
- `has_bio` (local checkbox, not sent to API)
- `bio`: 2 boolean|null fields (only included in request payload when `has_bio` is true)

When the modal opens, pre-populate from `goodsIn.value.haccp` if it exists, otherwise seed `supplier_id` from goods-in supplier and `delivery_slip` from goods-in delivery_slip.

### Visual inspection row component (inline)

Six rows, each with the question label and Yes/No toggle buttons (same pill-button style as the rest of the UI).

### Actions

- **Save:** `PUT /api/goods-in/{id}/haccp` — merges response back into `goodsIn.value`, closes modal
- **Delete:** `DELETE /api/goods-in/{id}/haccp` — clears `goodsIn.value.haccp`, closes modal
- **Download PDF:** `GET /api/goods-in/{id}/haccp/pdf` — same fetch+blob pattern as `downloadBestellung()`; disabled if no HACCP record saved yet

---

## Testing

File: `tests/Feature/GoodsIn/GoodsInHaccpTest.php`

Test cases:
1. `test_can_create_haccp` — PUT with full payload returns 200 with haccp in response
2. `test_can_update_haccp` — second PUT overwrites the first
3. `test_upsert_defaults_supplier_from_goods_in` — PUT without `supplier_id` fills it from the goods-in
4. `test_can_delete_haccp` — DELETE returns 204 and record is gone
5. `test_delete_404_when_no_haccp` — DELETE on goods-in with no HACCP returns 404
6. `test_pdf_404_when_no_haccp` — GET pdf returns 404
7. `test_pdf_returns_pdf_when_haccp_exists` — GET pdf returns 200 with `application/pdf`

Same `RefreshDatabase` + tenant setup pattern as `GoodsInTest.php`.
