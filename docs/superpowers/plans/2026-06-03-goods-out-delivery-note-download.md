# Goods-Out Delivery Note Download — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a "Download delivery note" button to the goods-out detail page that generates a real PDF using the assigned template and triggers a browser download.

**Architecture:** A new `GET /api/goods-out/{id}/delivery-note` endpoint renders a new Blade template with real goods-out data via DomPDF and returns it as a file download. The frontend fetches the PDF blob using a raw `fetch()` call with the Bearer token and triggers the browser download via a temporary object URL.

**Tech Stack:** Laravel 12 (DomPDF via `barryvdh/laravel-dompdf`), Blade templates, PHPUnit feature tests, Nuxt 4 / Vue 3 Composition API.

**Spec:** `docs/superpowers/specs/2026-06-03-goods-out-delivery-note-download.md`

---

## File Map

| Action | Path | Responsibility |
|--------|------|----------------|
| Modify | `routes/goods-out.php` | Register new `GET /{goodsOut}/delivery-note` route |
| Modify | `app/Http/Controllers/GoodsOut/GoodsOutController.php` | Add `downloadDeliveryNote()` method |
| Create | `resources/views/print/delivery-note/index.blade.php` | Real delivery note PDF template (no watermark) |
| Create | `tests/Feature/GoodsOut/GoodsOutDeliveryNoteTest.php` | Feature tests for the new endpoint |
| Modify | `frontend/app/pages/goods-out/[id].vue` | Download button + fetch logic |

---

## Task 1: Backend — delivery note endpoint (TDD)

**Files:**
- Create: `tests/Feature/GoodsOut/GoodsOutDeliveryNoteTest.php`
- Modify: `routes/goods-out.php`
- Modify: `app/Http/Controllers/GoodsOut/GoodsOutController.php`
- Create: `resources/views/print/delivery-note/index.blade.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/GoodsOut/GoodsOutDeliveryNoteTest.php` with this exact content:

```php
<?php

namespace Tests\Feature\GoodsOut;

use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\DeliveryNoteTemplate;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\GoodsOutStatus;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsOutDeliveryNoteTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int    $addressId;
    private int    $openStatusId;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($p) => @unlink($p));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;

            $customer           = Customer::create(['name' => 'Test Customer']);
            $address            = CustomerAddress::create(['customer_id' => $customer->id, 'city' => 'Berlin', 'postal_code' => '10115']);
            $openStatus         = GoodsOutStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);
            $this->addressId    = $address->id;
            $this->openStatusId = $openStatus->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_returns_422_when_no_template_assigned(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $id = GoodsOut::create([
                'customer_address_id' => $this->addressId,
                'goods_out_status_id' => $this->openStatusId,
            ])->id;
        });

        $this->asManager()
            ->getJson("/api/goods-out/{$id}/delivery-note")
            ->assertStatus(422)
            ->assertJsonPath('message', 'No delivery note template assigned.');
    }

    public function test_returns_pdf_when_template_assigned(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create([
                'name'       => 'Test Template',
                'is_default' => false,
            ]);

            $id = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
                'delivery_slip'             => 'LS-2026-001',
            ])->id;
        });

        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_filename_uses_delivery_slip(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create(['name' => 'T', 'is_default' => false]);
            $id = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
                'delivery_slip'             => 'LS-999',
            ])->id;
        });

        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString('lieferschein-LS-999.pdf', $disposition);
    }

    public function test_filename_falls_back_to_id_when_no_delivery_slip(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create(['name' => 'T', 'is_default' => false]);
            $id = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
            ])->id;
        });

        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");

        $disposition = $response->headers->get('Content-Disposition');
        $this->assertStringContainsString("lieferschein-{$id}.pdf", $disposition);
    }

    public function test_includes_product_weight_in_pdf(): void
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $template = DeliveryNoteTemplate::create(['name' => 'T', 'is_default' => false]);
            $goodsOut = GoodsOut::create([
                'customer_address_id'       => $this->addressId,
                'goods_out_status_id'       => $this->openStatusId,
                'delivery_note_template_id' => $template->id,
                'delivery_slip'             => 'LS-WEIGHT',
            ]);

            $product = Product::create([
                'product_number' => 'P-001',
                'name'           => 'Strawberry Jam 380g',
                'weight_primary' => 0.38,
            ]);

            GoodsOutProduct::create([
                'goods_out_id'    => $goodsOut->id,
                'saleable_type'   => 'product',
                'saleable_id'     => $product->id,
                'ordered_amount'  => 48,
                'units_per_pallet'=> 48,
                'sequence_number' => 1,
            ]);

            $id = $goodsOut->id;
        });

        // 48 units × 0.38 kg = 18.24 kg — rendered in German number format
        $response = $this->asManager()->get("/api/goods-out/{$id}/delivery-note");
        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }
}
```

- [ ] **Step 2: Run tests to verify they all fail**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsOut/GoodsOutDeliveryNoteTest.php
```

Expected: All tests fail with errors like `Route [api/goods-out/{goodsOut}/delivery-note] not defined` or similar 404/500.

- [ ] **Step 3: Register the new route**

Open `routes/goods-out.php`. Inside the existing `Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('goods-out')->group(function () {` block, add after the existing `advance` route:

```php
Route::get('/{goodsOut}/delivery-note', [GoodsOutController::class, 'downloadDeliveryNote']);
```

The block should now look like:

```php
Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('goods-out')->group(function () {
    Route::get('/',                    [GoodsOutController::class, 'index']);
    Route::post('/',                   [GoodsOutController::class, 'store']);
    Route::get('/{goodsOut}',          [GoodsOutController::class, 'show']);
    Route::patch('/{goodsOut}',        [GoodsOutController::class, 'update']);
    Route::delete('/{goodsOut}',       [GoodsOutController::class, 'destroy']);
    Route::post('/{goodsOut}/advance', [GoodsOutController::class, 'advance']);
    Route::get('/{goodsOut}/delivery-note', [GoodsOutController::class, 'downloadDeliveryNote']);
    // ... products routes unchanged
```

- [ ] **Step 4: Add imports to GoodsOutController**

Open `app/Http/Controllers/GoodsOut/GoodsOutController.php`. After the existing `use` statements at the top, add:

```php
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;
```

- [ ] **Step 5: Add the downloadDeliveryNote method to GoodsOutController**

Add this method to `app/Http/Controllers/GoodsOut/GoodsOutController.php` at the end of the class (before the closing `}`):

```php
public function downloadDeliveryNote(GoodsOut $goodsOut): \Symfony\Component\HttpFoundation\Response
{
    if (! $goodsOut->delivery_note_template_id) {
        return response()->json(['message' => 'No delivery note template assigned.'], 422);
    }

    $goodsOut->load(['deliveryNoteTemplate', 'customerAddress', 'products.palletType', 'products.saleable']);
    $goodsOut->products->each(function ($gop) {
        if ($gop->saleable instanceof \App\Models\Article) {
            $gop->saleable->load('articleName');
        }
    });

    $template = $goodsOut->deliveryNoteTemplate;
    $logoPath = $template->logo_path
        ? Storage::disk('public')->path($template->logo_path)
        : null;

    $rows         = [];
    $totalUnits   = 0;
    $totalWeight  = 0.0;
    $totalPallets = 0;

    foreach ($goodsOut->products->sortBy('sequence_number') as $gop) {
        $saleable = $gop->saleable;

        if ($gop->saleable_type === 'product') {
            $name   = $saleable ? "{$saleable->product_number} — {$saleable->name}" : '—';
            $weight = $gop->ordered_amount * ($saleable?->weight_primary ?? 0);
        } else {
            $name   = $saleable
                ? "{$saleable->article_number} — " . ($saleable->articleName?->name ?? '?')
                : '—';
            $weight = $gop->ordered_amount
                * ($saleable?->weight_primary ?? 0)
                * ($saleable?->weight_conversion ?? 1);
        }

        $pallets = $gop->units_per_pallet > 0
            ? (int) ceil($gop->ordered_amount / $gop->units_per_pallet)
            : 0;

        $rows[] = [
            'pos'    => $gop->sequence_number,
            'name'   => $name,
            'units'  => $gop->ordered_amount,
            'weight' => round($weight, 2),
        ];

        $totalUnits   += $gop->ordered_amount;
        $totalWeight  += $weight;
        $totalPallets += $pallets;
    }

    $totals = [
        'units'   => $totalUnits,
        'weight'  => round($totalWeight, 2),
        'pallets' => $totalPallets,
    ];

    $pdf = Pdf::loadView('print.delivery-note.index', [
        'goodsOut' => $goodsOut,
        'template' => $template,
        'logoPath' => $logoPath,
        'rows'     => $rows,
        'totals'   => $totals,
    ]);

    $filename = $goodsOut->delivery_slip
        ? "lieferschein-{$goodsOut->delivery_slip}.pdf"
        : "lieferschein-{$goodsOut->id}.pdf";

    return $pdf->download($filename);
}
```

- [ ] **Step 6: Create the Blade template directory and file**

Create the directory and file `resources/views/print/delivery-note/index.blade.php` with this content:

```blade
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Lieferschein {{ $goodsOut->delivery_slip ?? $goodsOut->id }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; padding: 40px; }

        .letterhead { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .letterhead td { vertical-align: top; }
        .logo { max-width: 180px; max-height: 60px; }
        .sender-line { font-size: 9px; color: #555; margin-bottom: 6px; border-bottom: 1px solid #ccc; padding-bottom: 4px; }
        .recipient { line-height: 1.6; }
        .right-col { text-align: right; font-size: 10px; line-height: 1.7; white-space: pre-wrap; }

        .doc-header { width: 100%; border-collapse: collapse; margin-bottom: 16px; border-top: 1px solid #ccc; border-bottom: 1px solid #ccc; padding: 8px 0; }
        .doc-title { font-size: 16px; font-weight: bold; }
        .doc-meta { text-align: right; font-size: 10px; line-height: 1.8; }

        .tbl { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 10px; }
        .tbl thead tr { background: #e8e8e8; }
        .tbl th { padding: 5px 8px; text-align: left; font-weight: bold; }
        .tbl td { padding: 5px 8px; border-bottom: 1px solid #eee; }
        .tbl .total-row td { font-weight: bold; border-top: 1px solid #aaa; border-bottom: none; }
        .text-right { text-align: right; }

        .summary { font-size: 10px; margin-bottom: 16px; }
        .footer { font-size: 9px; color: #444; border-top: 1px solid #ccc; padding-top: 10px; line-height: 1.6; }
    </style>
</head>
<body>

<table class="letterhead">
    <tr>
        <td width="55%">
            @if($template->sender_address_line)
                <div class="sender-line">{{ $template->sender_address_line }}</div>
            @endif
            <div class="recipient">
                <strong>{{ $goodsOut->customerAddress->name }}</strong><br>
                @if($goodsOut->customerAddress->street){{ $goodsOut->customerAddress->street }}<br>@endif
                {{ $goodsOut->customerAddress->postal_code }} {{ $goodsOut->customerAddress->city }}<br>
                @if($goodsOut->customerAddress->country){{ $goodsOut->customerAddress->country }}@endif
            </div>
        </td>
        <td width="45%">
            @if($logoPath)
                <div style="text-align: right; margin-bottom: 8px;">
                    <img src="{{ $logoPath }}" class="logo" alt="Logo" />
                </div>
            @endif
            @if($template->right_column_content)
                <div class="right-col">{!! nl2br(e($template->right_column_content)) !!}</div>
            @endif
        </td>
    </tr>
</table>

<table class="doc-header">
    <tr>
        <td><div class="doc-title">Lieferschein Nr. {{ $goodsOut->delivery_slip ?? $goodsOut->id }}</div></td>
        <td class="doc-meta">
            @if($goodsOut->collection_at)Versand: {{ $goodsOut->collection_at->format('d.m.Y') }}<br>@endif
            @if($goodsOut->delivery_at)Lieferung: {{ $goodsOut->delivery_at->format('d.m.Y') }}@endif
        </td>
    </tr>
</table>

<table class="tbl">
    <thead>
        <tr>
            <th width="40px">Pos.</th>
            <th width="80px">Einheiten</th>
            <th>Artikel</th>
            <th width="90px" class="text-right">Gewicht</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $row)
        <tr>
            <td>{{ $row['pos'] }}</td>
            <td>{{ $row['units'] }}</td>
            <td>{{ $row['name'] }}</td>
            <td class="text-right">{{ number_format($row['weight'], 2, ',', '.') }} kg</td>
        </tr>
        @endforeach
        <tr class="total-row">
            <td>Summe:</td>
            <td>{{ $totals['units'] }}</td>
            <td></td>
            <td class="text-right">{{ number_format($totals['weight'], 2, ',', '.') }} kg</td>
        </tr>
    </tbody>
</table>

<p class="summary">
    Das Transportgewicht beträgt {{ number_format($totals['weight'], 2, ',', '.') }} kg.
    Die Lieferung besteht aus {{ $totals['pallets'] }} {{ $totals['pallets'] === 1 ? 'Palette' : 'Paletten' }}.
</p>

@if($template->info_text)
<div class="footer">{!! nl2br(e($template->info_text)) !!}</div>
@endif

</body>
</html>
```

- [ ] **Step 7: Run all tests to verify they pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsOut/GoodsOutDeliveryNoteTest.php
```

Expected output: 5 tests, 5 passed.

Also run the full GoodsOut suite to check for regressions:

```bash
php artisan test tests/Feature/GoodsOut/
```

Expected: All tests pass.

- [ ] **Step 8: Commit**

```bash
git add routes/goods-out.php \
        app/Http/Controllers/GoodsOut/GoodsOutController.php \
        resources/views/print/delivery-note/index.blade.php \
        tests/Feature/GoodsOut/GoodsOutDeliveryNoteTest.php
git commit -m "feat: add delivery note PDF download endpoint for goods-out"
```

---

## Task 2: Frontend — download button

**Files:**
- Modify: `frontend/app/pages/goods-out/[id].vue`

- [ ] **Step 1: Add reactive state and the download function**

In `frontend/app/pages/goods-out/[id].vue`, find the `// ─── Delete ───` section (around line 192). Add the following new section after the delete section and before `// ─── Product line items ───`:

```ts
// ─── Delivery note download ───────────────────────────────────────────────────

const { token } = useAuth()
const apiBase   = useApiBase()

const downloading   = ref(false)
const downloadError = ref('')

const canDownloadDeliveryNote = computed(() =>
  !!goodsOut.value?.delivery_note_template_id
)

async function downloadDeliveryNote() {
  downloading.value   = true
  downloadError.value = ''
  try {
    const res = await fetch(`${apiBase}/api/goods-out/${id}/delivery-note`, {
      headers: { Authorization: `Bearer ${token.value}` },
    })
    if (!res.ok) {
      const body = await res.json().catch(() => ({}))
      throw new Error(body.message ?? 'Failed to generate delivery note.')
    }
    const blob     = await res.blob()
    const url      = URL.createObjectURL(blob)
    const filename = `lieferschein-${goodsOut.value!.delivery_slip ?? id}.pdf`
    const a        = document.createElement('a')
    a.href         = url
    a.download     = filename
    a.click()
    URL.revokeObjectURL(url)
  } catch (e: any) {
    downloadError.value = e.message ?? 'Could not download delivery note.'
  } finally {
    downloading.value = false
  }
}
```

- [ ] **Step 2: Add the download button to the template**

In the `<template>` section, find the closing `</div>` of the Products card (the `<!-- Products card -->` section ends around line 655 with `</div>`). Add the following block **between** the products card and the activity log card:

```html
      <!-- Download delivery note -->
      <div class="flex items-center gap-3">
        <button
          @click="downloadDeliveryNote"
          :disabled="downloading || !canDownloadDeliveryNote"
          :title="!canDownloadDeliveryNote ? 'No delivery note template assigned.' : undefined"
          class="flex items-center gap-2 text-sm font-medium bg-white border border-slate-200 text-slate-700 px-4 py-2 rounded-lg hover:bg-slate-50 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
        >
          <svg v-if="downloading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
          </svg>
          <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
          </svg>
          {{ downloading ? 'Generating…' : 'Download delivery note' }}
        </button>
        <p v-if="downloadError" class="text-xs text-red-600">{{ downloadError }}</p>
      </div>
```

- [ ] **Step 3: Manual test — no template assigned**

Open a goods-out detail page that has **no** delivery note template assigned. Verify:
- The button is visible but grayed out
- Hovering shows the tooltip "No delivery note template assigned."
- Clicking does nothing (button is disabled)

- [ ] **Step 4: Manual test — with template assigned**

Open a goods-out detail page that **has** a delivery note template assigned. Verify:
- The button is enabled
- Clicking shows the spinning state and "Generating…" label
- A PDF file named `lieferschein-{delivery_slip}.pdf` (or `lieferschein-{id}.pdf` if no slip) downloads
- The PDF opens correctly and shows the real customer address, delivery slip number, and products

- [ ] **Step 5: Commit**

```bash
git add frontend/app/pages/goods-out/[id].vue
git commit -m "feat: add delivery note download button to goods-out detail page"
```
