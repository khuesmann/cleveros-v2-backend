# Goods-Out Delivery Note Download

**Date:** 2026-06-03
**Status:** Approved

## Goal

Add a "Download delivery note" button below the products list on the goods-out detail page. Clicking it generates a PDF delivery note (Lieferschein) using the template assigned to the goods-out and downloads it to the user's machine.

## Scope

- New backend endpoint that generates a real (non-preview) PDF for a specific goods-out
- New Blade template for the real delivery note (no watermark, real data)
- A download button on the goods-out detail page, disabled when no template is assigned

## Architecture

### Backend

**New route** (in `routes/goods-out.php`, inside the existing auth middleware group):

```
GET /api/goods-out/{goodsOut}/delivery-note
```

**New method** `downloadDeliveryNote(GoodsOut $goodsOut)` on `GoodsOutController`:

1. Load relations: `deliveryNoteTemplate`, `customerAddress`, `forwarder`, `products.saleable`, `products.palletType`.
2. If `delivery_note_template_id` is null → return 422 `{ message: 'No delivery note template assigned.' }`.
3. Compute per-product rows:
   - `name` — product number + name (Product) or article number + article name (Article)
   - `units` — `ordered_amount`
   - `weight` — `ordered_amount × saleable.weight_primary × (saleable.weight_conversion ?? 1)`, rounded to 2 decimal places
4. Compute totals: `total_units`, `total_weight`, `total_pallets` (sum of `ceil(ordered_amount / units_per_pallet)` where `units_per_pallet > 0`).
5. Resolve logo absolute path from `Storage::disk('public')->path($template->logo_path)`.
6. Load view `print.delivery-note.index` with all data, render via `Pdf::loadView(...)` and return `$pdf->download("lieferschein-{$goodsOut->delivery_slip}.pdf")`. If `delivery_slip` is null, fall back to `"lieferschein-{$goodsOut->id}.pdf"`.

**New Blade template**: `resources/views/print/delivery-note/index.blade.php`

- Same CSS and layout as the existing preview template
- No watermark div
- Variables: `$goodsOut`, `$template`, `$logoPath`, `$rows` (array of `[pos, name, units, weight]`), `$totals` (array of `[units, weight, pallets]`)
- Recipient from `$goodsOut->customerAddress`
- Delivery slip from `$goodsOut->delivery_slip ?? "GO-{$goodsOut->id}"`
- Collection / delivery dates formatted `d.m.Y`

### Frontend

**Button placement**: Below the Products card, above the Activity log card — a standalone row at the same horizontal indentation as the cards.

**Disabled state**: Button is disabled (gray, `cursor-not-allowed`) when `goodsOut.delivery_note_template_id` is null. Show a short tooltip: "No delivery note template assigned."

**Download flow**:

```ts
async function downloadDeliveryNote() {
  downloading.value = true
  try {
    const res = await fetch(`${apiBase}/api/goods-out/${id}/delivery-note`, {
      headers: { Authorization: `Bearer ${token.value}` },
    })
    if (!res.ok) throw new Error((await res.json()).message ?? 'Failed')
    const blob = await res.blob()
    const url  = URL.createObjectURL(blob)
    const a    = document.createElement('a')
    a.href     = url
    a.download = `lieferschein-${goodsOut.value!.delivery_slip ?? id}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e: any) {
    downloadError.value = e.message ?? 'Could not download delivery note.'
  } finally {
    downloading.value = false
  }
}
```

Uses raw `fetch` (not `$fetch`) because `$fetch` does not support `responseType: 'blob'` in this codebase. Auth token and API base are sourced from `useAuth()` and `useApiBase()` (same composables already used in `useApi`).

**Button UI**: Matches the existing secondary action style — white background, slate border, download icon, text "Download delivery note". Loading spinner replaces icon while `downloading` is true. Inline error message beneath the button if download fails.

## Error Handling

| Scenario | Backend | Frontend |
|----------|---------|----------|
| No template assigned | 422 `{ message: 'No delivery note template assigned.' }` | Button disabled; tooltip shown |
| Template logo missing from disk | Continue without logo (same as preview) | — |
| PDF generation failure | 500 | Error message shown below button |

## What Is Not in Scope

- Packing list (Packliste) — separate document, separate feature
- Emailing the delivery note
- Storing the generated PDF
- Weight unit conversion beyond `weight_primary × weight_conversion`
