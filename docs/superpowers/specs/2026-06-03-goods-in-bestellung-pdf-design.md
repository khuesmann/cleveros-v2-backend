# Goods-In Bestellung PDF with Template Support

**Date:** 2026-06-03
**Status:** Approved

## Goal

Allow users to download a purchase order PDF (Bestellung) for a goods-in record. The PDF uses a delivery note template (same `DeliveryNoteTemplate` model used by goods-out) to define the letterhead — logo, sender address, right-column info, footer text. Users can assign a template per goods-in from a dropdown in the UI.

## Scope

- `delivery_note_template_id` FK added to `goods_ins` table
- `GoodsIn` model + `GoodsInController` store/update validation updated
- New `GET /goods-in/{goodsIn}/bestellung` endpoint
- New Blade template for the order PDF (no watermark, real data, no prices)
- Template dropdown on the goods-in form (same UX as goods-out)
- Download button on the goods-in detail page

## Architecture

### Backend

**Migration**: Add nullable FK `delivery_note_template_id` to `goods_ins`.

```php
$table->foreignId('delivery_note_template_id')->nullable()->constrained('delivery_note_templates')->nullOnDelete();
```

**`GoodsIn` model**: Add `delivery_note_template_id` to `$fillable`. Add relationship:

```php
public function deliveryNoteTemplate(): BelongsTo
{
    return $this->belongsTo(DeliveryNoteTemplate::class, 'delivery_note_template_id');
}
```

**`GoodsInController@store` and `@update`**: Add validation rule:

```php
'delivery_note_template_id' => 'nullable|integer|exists:delivery_note_templates,id',
```

**`GoodsInResource`**: Expose `delivery_note_template_id`.

**New route** (in `routes/goods-in.php`, inside existing auth middleware group):

```
GET /api/goods-in/{goodsIn}/bestellung
```

**New controller** `GoodsInBestellungController@print`:

1. Load relations: `deliveryNoteTemplate`, `supplier`, `articles.article.packagingName`, `articles.article.articleName`.
2. Resolve template: use `goodsIn->deliveryNoteTemplate` if set, otherwise fall back to `DeliveryNoteTemplate::where('is_default', true)->first()`. If neither exists → return 422 `{ message: 'No delivery note template assigned.' }`.
3. Resolve logo absolute path from `Storage::disk('public')->path($template->logo_path)` (null if no logo).
4. Build article rows:
   - `pos` — loop index + 1
   - `article_number` — `article->article_number`
   - `name` — `article->articleName->name`
   - `amount` — `"{$goodsInArticle->amount_of_units} {$article->packagingName->name}"`
5. Load view `print.goods-in-bestellung.index`, render via `Pdf::loadView(...)`, return `$pdf->download("bestellung-{$goodsIn->id}.pdf")`.

**New Blade template**: `resources/views/print/goods-in-bestellung/index.blade.php`

Same two-column letterhead layout and CSS as `print.delivery-note-preview.index`:
- Left column: `sender_address_line` (small, above recipient), supplier name + street + zip + city as recipient block
- Right column: logo (top-right), `right_column_content` (free text block)
- Doc header row: "Bestellung Nr. {{ $goodsIn->id }}", right side: "Datum: {today}", "Gewünschtes Lieferdatum: {planned_delivery_date}"
- Articles table: Pos | Artikel-Nr. | Artikel | Menge — no price columns
- No total row (no prices)
- Footer: `info_text` from template (if set)

Variables passed to view: `$goodsIn`, `$template`, `$logoPath`, `$rows` (array of `[pos, article_number, name, amount]`).

### Frontend

**Template dropdown** on the goods-in create/edit form: a select populated from `GET /api/settings/delivery-note-templates` (same endpoint the goods-out form uses). Nullable — shows a "Kein Template" / "No template" placeholder option. Saves `delivery_note_template_id` alongside the other goods-in fields.

**Download button** on the goods-in detail page: placed below the articles card, same secondary-button style as goods-out delivery note button.

- Disabled (with tooltip "No delivery note template assigned") when `goodsIn.delivery_note_template_id` is null and no default template exists on the backend (backend enforces; frontend disables when `delivery_note_template_id` is null as a hint only — backend may still succeed via default template fallback).
- Download flow uses raw `fetch` with `Authorization` header, creates object URL, triggers `<a>.click()`, filename: `bestellung-{goodsIn.id}.pdf`.
- Loading spinner replaces icon while request is in-flight. Inline error message beneath button on failure.

## Error Handling

| Scenario | Backend | Frontend |
|----------|---------|----------|
| No template assigned and no default | 422 `{ message: 'No delivery note template assigned.' }` | Error shown below button |
| Template logo missing from disk | Continue without logo | — |
| PDF generation failure | 500 | Error shown below button |

## What Is Not in Scope

- Showing prices (confirmed out of scope)
- Emailing the bestellung
- Storing the generated PDF
- HACCP, etikett, or other goods-in PDFs
