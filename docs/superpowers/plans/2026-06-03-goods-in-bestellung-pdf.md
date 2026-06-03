# Goods-In Bestellung PDF Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a templated purchase-order PDF (Bestellung) to goods-in records, reusing the existing `DeliveryNoteTemplate` model, with a template dropdown in the UI and a download button on the detail page.

**Architecture:** A nullable FK `delivery_note_template_id` is added to `goods_ins`, mirroring `goods_outs`. A new `GoodsInBestellungController` resolves the assigned template (or falls back to the default), builds article rows, and streams a DomPDF response from a dedicated Blade view. The frontend adds a template dropdown to the goods-in form and a download button on the detail page.

**Tech Stack:** Laravel 12, DomPDF (`barryvdh/laravel-dompdf`), Blade, PHPUnit, Nuxt 4 / Vue 3

---

## File Map

| Action | Path |
|--------|------|
| Create | `database/migrations/tenant/2026_06_03_000001_add_delivery_note_template_id_to_goods_ins_table.php` |
| Modify | `app/Models/GoodsIn.php` |
| Modify | `app/Http/Resources/GoodsIn/GoodsInResource.php` |
| Modify | `app/Http/Controllers/GoodsIn/GoodsInController.php` |
| Create | `app/Http/Controllers/GoodsIn/GoodsInBestellungController.php` |
| Modify | `routes/goods-in.php` |
| Create | `resources/views/print/goods-in-bestellung/index.blade.php` |
| Create | `tests/Feature/GoodsIn/GoodsInBestellungTest.php` |

---

## Task 1: Migration — add `delivery_note_template_id` to `goods_ins`

**Files:**
- Create: `database/migrations/tenant/2026_06_03_000001_add_delivery_note_template_id_to_goods_ins_table.php`

- [ ] **Step 1: Create the migration file**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('goods_ins', function (Blueprint $table) {
            $table->foreignId('delivery_note_template_id')
                ->nullable()
                ->after('order_id')
                ->constrained('delivery_note_templates')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('goods_ins', function (Blueprint $table) {
            $table->dropForeign(['delivery_note_template_id']);
            $table->dropColumn('delivery_note_template_id');
        });
    }
};
```

- [ ] **Step 2: Run the migration**

```bash
php artisan tenants:artisan "migrate --path=database/migrations/tenant/2026_06_03_000001_add_delivery_note_template_id_to_goods_ins_table.php"
```

Expected: `Migrating: 2026_06_03_000001_add_delivery_note_template_id_to_goods_ins_table` / `Migrated: ...`

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_06_03_000001_add_delivery_note_template_id_to_goods_ins_table.php
git commit -m "feat: add delivery_note_template_id FK to goods_ins"
```

---

## Task 2: Update GoodsIn model, resource, and controller

**Files:**
- Modify: `app/Models/GoodsIn.php`
- Modify: `app/Http/Resources/GoodsIn/GoodsInResource.php`
- Modify: `app/Http/Controllers/GoodsIn/GoodsInController.php`
- Test: `tests/Feature/GoodsIn/GoodsInTest.php`

- [ ] **Step 1: Write the failing tests**

Add these two test methods to `tests/Feature/GoodsIn/GoodsInTest.php`, inside the `GoodsInTest` class, after the existing `test_can_update_goods_in_metadata` test. Also add `use App\Models\DeliveryNoteTemplate;` to the imports at the top.

```php
public function test_store_accepts_delivery_note_template_id(): void
{
    $templateId = null;
    $this->tenant->run(function () use (&$templateId) {
        $templateId = DeliveryNoteTemplate::create(['name' => 'Main', 'is_default' => false])->id;
    });

    $response = $this->asManager()->postJson('/api/goods-in', [
        'supplier_id'                => $this->supplierId,
        'delivery_note_template_id'  => $templateId,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('data.delivery_note_template_id', $templateId);
}

public function test_update_accepts_delivery_note_template_id(): void
{
    $id = null;
    $templateId = null;
    $this->tenant->run(function () use (&$id, &$templateId) {
        $id = GoodsIn::create([
            'supplier_id' => $this->supplierId,
            'status_id'   => $this->openStatusId,
        ])->id;
        $templateId = DeliveryNoteTemplate::create(['name' => 'Main', 'is_default' => false])->id;
    });

    $this->asManager()->patchJson("/api/goods-in/{$id}", [
        'delivery_note_template_id' => $templateId,
    ])->assertStatus(200)
      ->assertJsonPath('data.delivery_note_template_id', $templateId);
}
```

- [ ] **Step 2: Run tests to confirm failure**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInTest.php --filter="test_store_accepts_delivery_note_template_id|test_update_accepts_delivery_note_template_id"
```

Expected: 2 failures — `delivery_note_template_id` not in fillable / not returned in response.

- [ ] **Step 3: Update `GoodsIn` model**

In `app/Models/GoodsIn.php`, add `'delivery_note_template_id'` to `$fillable` and add the relationship + import:

```php
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
```

Replace the existing `$fillable`:

```php
protected $fillable = [
    'supplier_id', 'status_id', 'delivery_date',
    'planned_delivery_date', 'delivery_slip', 'comment', 'order_id',
    'delivery_note_template_id',
];
```

Add the relationship after the `logs()` method:

```php
public function deliveryNoteTemplate(): BelongsTo
{
    return $this->belongsTo(DeliveryNoteTemplate::class, 'delivery_note_template_id');
}
```

Also add the import at the top of the model:

```php
use App\Models\DeliveryNoteTemplate;
```

- [ ] **Step 4: Update `GoodsInResource`**

In `app/Http/Resources/GoodsIn/GoodsInResource.php`, add `delivery_note_template_id` to the returned array:

```php
public function toArray($request): array
{
    return [
        'id'                         => $this->id,
        'supplier_id'                => $this->supplier_id,
        'delivery_note_template_id'  => $this->delivery_note_template_id,
        'delivery_date'              => $this->delivery_date?->toDateString(),
        'planned_delivery_date'      => $this->planned_delivery_date?->toDateString(),
        'delivery_slip'              => $this->delivery_slip,
        'comment'                    => $this->comment,
        'supplier'                   => SupplierResource::make($this->whenLoaded('supplier')),
        'status'                     => GoodsInStatusResource::make($this->whenLoaded('status')),
        'articles'                   => GoodsInArticleResource::collection($this->whenLoaded('articles')),
        'logs'                       => GoodsInLogResource::collection($this->whenLoaded('logs')),
    ];
}
```

- [ ] **Step 5: Update `GoodsInController`**

In `app/Http/Controllers/GoodsIn/GoodsInController.php`:

1. Add `use App\Models\DeliveryNoteTemplate;` to the imports (not actually needed since it's accessed via the model, but add for completeness if referenced directly).

2. In `loadedGoodsIn()`, add `deliveryNoteTemplate` to the load call:

```php
private function loadedGoodsIn(GoodsIn $goodsIn): GoodsIn
{
    return $goodsIn->load(['supplier', 'status', 'articles.article.articleName', 'logs', 'deliveryNoteTemplate']);
}
```

3. In `store()`, add the validation rule inside `$request->validate([...])`:

```php
'delivery_note_template_id' => 'nullable|integer|exists:delivery_note_templates,id',
```

And pass it in `GoodsIn::create([...])`:

```php
'delivery_note_template_id' => $validated['delivery_note_template_id'] ?? null,
```

4. In `update()`, add the same validation rule:

```php
'delivery_note_template_id' => 'nullable|integer|exists:delivery_note_templates,id',
```

The `$goodsIn->update($validated)` call already passes all validated keys, so no further change is needed there.

- [ ] **Step 6: Run tests to confirm pass**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInTest.php --filter="test_store_accepts_delivery_note_template_id|test_update_accepts_delivery_note_template_id"
```

Expected: 2 passed.

- [ ] **Step 7: Run full GoodsIn test suite to check for regressions**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInTest.php
```

Expected: All existing tests still pass.

- [ ] **Step 8: Commit**

```bash
git add app/Models/GoodsIn.php \
        app/Http/Resources/GoodsIn/GoodsInResource.php \
        app/Http/Controllers/GoodsIn/GoodsInController.php \
        tests/Feature/GoodsIn/GoodsInTest.php
git commit -m "feat: add delivery_note_template support to GoodsIn"
```

---

## Task 3: Bestellung PDF endpoint

**Files:**
- Create: `app/Http/Controllers/GoodsIn/GoodsInBestellungController.php`
- Modify: `routes/goods-in.php`
- Create: `resources/views/print/goods-in-bestellung/index.blade.php`
- Create: `tests/Feature/GoodsIn/GoodsInBestellungTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/GoodsIn/GoodsInBestellungTest.php`:

```php
<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticlePackagingName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\DeliveryNoteTemplate;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsInBestellungTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $supplierId;
    private int $articleId;
    private int $openStatusId;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'manager'], ['name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;

            $base        = ArticleBaseType::create(['name' => 'Fruit']);
            $type        = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType     = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $supplier    = Supplier::create(['name' => 'Test Supplier GmbH']);
            $packaging   = ArticlePackagingName::create(['name' => 'Karton']);
            $artName     = ArticleName::create(['name' => 'Erdbeerpüree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article     = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'packaging_name_id' => $packaging->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);

            $openStatus = GoodsInStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);

            $this->supplierId   = $supplier->id;
            $this->articleId    = $article->id;
            $this->openStatusId = $openStatus->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_downloads_pdf_when_template_assigned(): void
    {
        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            $template = DeliveryNoteTemplate::create(['name' => 'Main', 'is_default' => false]);
            $goodsIn  = GoodsIn::create([
                'supplier_id'               => $this->supplierId,
                'status_id'                 => $this->openStatusId,
                'planned_delivery_date'     => '2026-06-10',
                'delivery_note_template_id' => $template->id,
            ]);
            GoodsInArticle::create([
                'goods_in_id'            => $goodsIn->id,
                'article_id'             => $this->articleId,
                'amount_of_units'        => 20,
                'delivered_quantity'     => 500,
                'units_per_storage_area' => 1,
            ]);
            $goodsInId = $goodsIn->id;
        });

        $response = $this->asManager()->get("/api/goods-in/{$goodsInId}/bestellung");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_uses_default_template_when_none_assigned(): void
    {
        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            DeliveryNoteTemplate::create(['name' => 'Default', 'is_default' => true]);
            $goodsIn = GoodsIn::create([
                'supplier_id'           => $this->supplierId,
                'status_id'             => $this->openStatusId,
                'planned_delivery_date' => '2026-06-10',
            ]);
            GoodsInArticle::create([
                'goods_in_id'            => $goodsIn->id,
                'article_id'             => $this->articleId,
                'amount_of_units'        => 10,
                'delivered_quantity'     => 250,
                'units_per_storage_area' => 1,
            ]);
            $goodsInId = $goodsIn->id;
        });

        $response = $this->asManager()->get("/api/goods-in/{$goodsInId}/bestellung");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', $response->headers->get('Content-Type'));
    }

    public function test_returns_422_when_no_template_and_no_default(): void
    {
        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            $goodsIn   = GoodsIn::create([
                'supplier_id' => $this->supplierId,
                'status_id'   => $this->openStatusId,
            ]);
            $goodsInId = $goodsIn->id;
        });

        $this->asManager()->get("/api/goods-in/{$goodsInId}/bestellung")
            ->assertStatus(422)
            ->assertJsonPath('message', 'No delivery note template assigned.');
    }
}
```

- [ ] **Step 2: Run tests to confirm failure**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInBestellungTest.php
```

Expected: All 3 tests fail with 404 (route not registered yet).

- [ ] **Step 3: Create `GoodsInBestellungController`**

Create `app/Http/Controllers/GoodsIn/GoodsInBestellungController.php`:

```php
<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Models\DeliveryNoteTemplate;
use App\Models\GoodsIn;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class GoodsInBestellungController extends Controller
{
    public function print(GoodsIn $goodsIn): Response|JsonResponse
    {
        $goodsIn->load([
            'deliveryNoteTemplate',
            'supplier',
            'articles.article.packagingName',
            'articles.article.articleName',
        ]);

        $template = $goodsIn->deliveryNoteTemplate
            ?? DeliveryNoteTemplate::where('is_default', true)->first();

        if (! $template) {
            return response()->json(['message' => 'No delivery note template assigned.'], 422);
        }

        $logoPath = $template->logo_path
            ? Storage::disk('public')->path($template->logo_path)
            : null;

        $rows = $goodsIn->articles->values()->map(function ($item, $index) {
            return [
                'pos'            => $index + 1,
                'article_number' => $item->article->article_number,
                'name'           => $item->article->articleName->name,
                'amount'         => $item->amount_of_units
                    . ($item->article->packagingName ? ' ' . $item->article->packagingName->name : ''),
            ];
        })->all();

        $pdf = Pdf::loadView('print.goods-in-bestellung.index', [
            'goodsIn'  => $goodsIn,
            'template' => $template,
            'logoPath' => $logoPath,
            'rows'     => $rows,
            'today'    => Carbon::today()->format('d.m.Y'),
        ]);

        return $pdf->download("bestellung-{$goodsIn->id}.pdf");
    }
}
```

- [ ] **Step 4: Register the route**

In `routes/goods-in.php`, add the import at the top:

```php
use App\Http\Controllers\GoodsIn\GoodsInBestellungController;
```

And add the route inside the existing auth middleware group, after the existing `/{goodsIn}/articles/{article}` routes:

```php
Route::get('/{goodsIn}/bestellung', [GoodsInBestellungController::class, 'print']);
```

- [ ] **Step 5: Create the Blade view**

Create `resources/views/print/goods-in-bestellung/index.blade.php`:

```blade
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Bestellung</title>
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

        .footer { font-size: 9px; color: #444; border-top: 1px solid #ccc; padding-top: 10px; line-height: 1.6; margin-top: 16px; }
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
                <strong>{{ $goodsIn->supplier->name }}</strong>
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
        <td><div class="doc-title">Bestellung Nr. {{ $goodsIn->id }}</div></td>
        <td class="doc-meta">
            Datum: {{ $today }}<br>
            @if($goodsIn->planned_delivery_date)
                Gewünschtes Lieferdatum: {{ $goodsIn->planned_delivery_date->format('d.m.Y') }}
            @endif
        </td>
    </tr>
</table>

<table class="tbl">
    <thead>
        <tr>
            <th width="40px">Pos.</th>
            <th width="90px">Artikel-Nr.</th>
            <th>Artikel</th>
            <th width="100px">Menge</th>
        </tr>
    </thead>
    <tbody>
        @foreach($rows as $row)
        <tr>
            <td>{{ $row['pos'] }}</td>
            <td>{{ $row['article_number'] }}</td>
            <td>{{ $row['name'] }}</td>
            <td>{{ $row['amount'] }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

@if($template->info_text)
<div class="footer">{!! nl2br(e($template->info_text)) !!}</div>
@endif

</body>
</html>
```

- [ ] **Step 6: Run tests to confirm pass**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInBestellungTest.php
```

Expected: 3 passed.

- [ ] **Step 7: Run full test suite to check for regressions**

```bash
php artisan test
```

Expected: All tests pass.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/GoodsIn/GoodsInBestellungController.php \
        routes/goods-in.php \
        resources/views/print/goods-in-bestellung/index.blade.php \
        tests/Feature/GoodsIn/GoodsInBestellungTest.php
git commit -m "feat: add goods-in bestellung PDF endpoint"
```

---

## Task 4: Frontend — template dropdown on goods-in form

> The frontend lives in a separate Nuxt 4 repository. Locate the goods-in create/edit form and the goods-out form to understand the exact component paths and data-fetch patterns before making changes.

**Files (locate these first by searching the frontend repo):**
- Modify: the goods-in create/edit form component (search for `planned_delivery_date` or `supplier_id` in the frontend)
- Reference: the goods-out form component (search for `delivery_note_template_id` there) to copy the dropdown pattern exactly

- [ ] **Step 1: Locate the goods-out form component**

In the frontend repo, search for `delivery_note_template_id` to find where the goods-out template dropdown is implemented. Note the pattern: how templates are fetched, how the select is rendered, and how the value is sent in the create/update payload.

- [ ] **Step 2: Locate the goods-in form component**

Search for `planned_delivery_date` or the goods-in create/edit page. Identify:
- Where to add the template select field
- What API composable is used (e.g., `useApi`, `$fetch`)
- The form's submit handler

- [ ] **Step 3: Add the template dropdown**

Copy the template dropdown from goods-out exactly. It should:
- Fetch templates from `GET /api/settings/delivery-note-templates` on mount (or use an existing composable if one exists)
- Render a `<select>` or equivalent UI component with a "Kein Template" / null option as the first choice
- Bind to `form.delivery_note_template_id` (nullable)
- Include it in the create (`POST /api/goods-in`) and update (`PATCH /api/goods-in/{id}`) payloads

- [ ] **Step 4: Test manually in the browser**

Start the dev server and open the goods-in create form. Verify:
1. The template dropdown populates with existing templates
2. Selecting a template and saving stores `delivery_note_template_id` (check Network tab → request payload and response)
3. Loading an existing goods-in that has a template pre-selects it in the dropdown

- [ ] **Step 5: Commit**

```bash
git add <form-component-file>
git commit -m "feat: add delivery note template dropdown to goods-in form"
```

---

## Task 5: Frontend — download button on goods-in detail page

> Locate the goods-out detail page and copy the download button + fetch pattern from it (it already implements `GET /api/goods-out/{id}/delivery-note`).

**Files (locate these first):**
- Modify: goods-in detail page component
- Reference: goods-out detail page component (search for `downloadDeliveryNote` or `delivery-note`)

- [ ] **Step 1: Locate the goods-out detail page**

Search for `downloadDeliveryNote` or `delivery-note` in the frontend repo. Note:
- Where the button is placed (below which card)
- The `fetch` call pattern (raw `fetch` with `Authorization` header, object URL download)
- Loading + error state handling

- [ ] **Step 2: Add the download button to the goods-in detail page**

Add a download button below the articles card. The button should:
- Call `GET /api/goods-in/{id}/bestellung` using raw `fetch` with the `Authorization` header
- On success: create an object URL from the blob, trigger a link click with `download="bestellung-{id}.pdf"`, then revoke the URL
- Show a loading spinner while the request is in-flight
- Show an inline error message below the button if the request fails
- The button is never disabled (because the backend falls back to the default template and returns 422 with a clear message if neither is available — show that message as the inline error)

Full fetch pattern to use:

```ts
const downloading = ref(false)
const downloadError = ref<string | null>(null)

async function downloadBestellung() {
  downloading.value = true
  downloadError.value = null
  try {
    const { token, apiBase } = useAuth()   // adjust to match existing composables
    const res = await fetch(`${apiBase}/api/goods-in/${route.params.id}/bestellung`, {
      headers: { Authorization: `Bearer ${token.value}` },
    })
    if (!res.ok) {
      const body = await res.json().catch(() => ({}))
      throw new Error(body.message ?? 'Download fehlgeschlagen.')
    }
    const blob = await res.blob()
    const url  = URL.createObjectURL(blob)
    const a    = document.createElement('a')
    a.href     = url
    a.download = `bestellung-${route.params.id}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e: any) {
    downloadError.value = e.message ?? 'Download fehlgeschlagen.'
  } finally {
    downloading.value = false
  }
}
```

> Note: Replace `useAuth()` / `apiBase` / `token` with the actual composable names used in this project (check the goods-out detail page for the exact imports).

- [ ] **Step 3: Test manually in the browser**

1. Open a goods-in detail page that has a template assigned
2. Click the download button — a PDF should download named `bestellung-{id}.pdf`
3. Open the PDF — verify it shows the correct supplier name, articles, and template letterhead
4. Test with a goods-in that has no template assigned and no default template — verify the error message appears below the button

- [ ] **Step 4: Commit**

```bash
git add <detail-page-component-file>
git commit -m "feat: add bestellung download button to goods-in detail page"
```
