# Goods-In HACCP Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a HACCP check record to each goods-in, with a modal UI for data entry and a downloadable PDF.

**Architecture:** One `GoodsInHaccp` model (hasOne from GoodsIn) with JSON columns for inspection checks and optional bio fields. Three new API endpoints (PUT upsert, DELETE, GET pdf) handled by `GoodsInHaccpController`. Frontend adds a modal triggered from the goods-in detail page header.

**Tech Stack:** Laravel 12 (Eloquent, DomPDF via `Barryvdh\DomPDF\Facade\Pdf`), PHP feature tests with RefreshDatabase, Nuxt 4 / Vue 3, Tailwind CSS.

---

## File Map

### New files
| File | Purpose |
|------|---------|
| `app/Models/GoodsInHaccp.php` | Eloquent model, JSON casts, relationships |
| `app/Http/Resources/GoodsIn/GoodsInHaccpResource.php` | API resource |
| `app/Http/Controllers/GoodsIn/GoodsInHaccpController.php` | upsert, destroy, pdf |
| `resources/views/print/goods-in-haccp/index.blade.php` | PDF blade |
| `tests/Feature/GoodsIn/GoodsInHaccpTest.php` | Feature tests |

### Modified files
| File | Change |
|------|--------|
| `app/Models/GoodsIn.php` | Add `haccp(): HasOne` |
| `app/Http/Controllers/GoodsIn/GoodsInController.php` | Add `haccp.supplier` to load chain |
| `app/Http/Resources/GoodsIn/GoodsInResource.php` | Add `haccp` key |
| `routes/goods-in.php` | Register 3 new routes |
| `frontend/app/pages/goods-in/[id].vue` | Types, state, button, modal |

---

## Task 1: Model, resource, and relationship wiring

**Files:**
- Create: `app/Models/GoodsInHaccp.php`
- Create: `app/Http/Resources/GoodsIn/GoodsInHaccpResource.php`
- Modify: `app/Models/GoodsIn.php`
- Modify: `app/Http/Controllers/GoodsIn/GoodsInController.php`
- Modify: `app/Http/Resources/GoodsIn/GoodsInResource.php`
- Create: `tests/Feature/GoodsIn/GoodsInHaccpTest.php` (first test only)

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/GoodsIn/GoodsInHaccpTest.php`:

```php
<?php

namespace Tests\Feature\GoodsIn;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\GoodsIn;
use App\Models\GoodsInArticle;
use App\Models\GoodsInHaccp;
use App\Models\GoodsInStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsInHaccpTest extends TestCase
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

            $supplier = Supplier::create(['name' => 'Test Supplier']);
            $base     = ArticleBaseType::create(['name' => 'Fruit']);
            $type     = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType  = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $artName  = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $article  = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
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

    private function makeGoodsIn(): int
    {
        $id = null;
        $this->tenant->run(function () use (&$id) {
            $goodsIn = GoodsIn::create([
                'supplier_id'   => $this->supplierId,
                'status_id'     => $this->openStatusId,
                'delivery_slip' => 'LS-001',
            ]);
            $id = $goodsIn->id;
        });
        return $id;
    }

    private function haccpPayload(): array
    {
        return [
            'view_control' => [
                'is_truck_clean'       => true,
                'is_packaging_clean'   => true,
                'is_damaged'           => false,
                'is_labeled_correctly' => true,
                'is_mhd_correct'       => true,
                'is_looking_typically' => true,
            ],
            'temperature_cargo'         => 4.5,
            'temperature_between_goods' => 5.2,
        ];
    }

    public function test_goods_in_show_includes_haccp_key(): void
    {
        $goodsInId = $this->makeGoodsIn();

        $this->asManager()->getJson("/api/goods-in/{$goodsInId}")
            ->assertStatus(200)
            ->assertJsonPath('data.haccp', null);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php --filter=test_goods_in_show_includes_haccp_key
```

Expected: FAIL — `data.haccp` key is absent from the response.

- [ ] **Step 3: Create the GoodsInHaccp model**

Create `app/Models/GoodsInHaccp.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsInHaccp extends Model
{
    protected $fillable = [
        'goods_in_id', 'supplier_id', 'user_id', 'delivery_slip',
        'view_control', 'temperature_cargo', 'temperature_between_goods', 'bio',
    ];

    protected $casts = [
        'view_control'             => 'array',
        'bio'                      => 'array',
        'temperature_cargo'        => 'decimal:2',
        'temperature_between_goods'=> 'decimal:2',
    ];

    public function goodsIn(): BelongsTo
    {
        return $this->belongsTo(GoodsIn::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
```

- [ ] **Step 4: Create GoodsInHaccpResource**

Create `app/Http/Resources/GoodsIn/GoodsInHaccpResource.php`:

```php
<?php

namespace App\Http\Resources\GoodsIn;

use App\Http\Resources\Settings\SupplierResource;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodsInHaccpResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                        => $this->id,
            'supplier_id'               => $this->supplier_id,
            'delivery_slip'             => $this->delivery_slip,
            'view_control'              => $this->view_control,
            'temperature_cargo'         => $this->temperature_cargo,
            'temperature_between_goods' => $this->temperature_between_goods,
            'bio'                       => $this->bio,
            'supplier'                  => SupplierResource::make($this->whenLoaded('supplier')),
        ];
    }
}
```

- [ ] **Step 5: Add haccp() relationship to GoodsIn model**

In `app/Models/GoodsIn.php`, add the import and relationship. The file currently ends after the `deliveryNoteTemplate()` method. Add:

```php
use Illuminate\Database\Eloquent\Relations\HasOne;
```

to the existing imports block (alongside the existing `BelongsTo` and `HasMany` imports), then add this method after `deliveryNoteTemplate()`:

```php
    public function haccp(): HasOne
    {
        return $this->hasOne(GoodsInHaccp::class, 'goods_in_id');
    }
```

- [ ] **Step 6: Add haccp to the load chain**

In `app/Http/Controllers/GoodsIn/GoodsInController.php`, update `loadedGoodsIn()`:

```php
    private function loadedGoodsIn(GoodsIn $goodsIn): GoodsIn
    {
        return $goodsIn->load(['supplier', 'status', 'articles.article.articleName', 'logs', 'deliveryNoteTemplate', 'haccp.supplier']);
    }
```

- [ ] **Step 7: Add haccp key to GoodsInResource**

In `app/Http/Resources/GoodsIn/GoodsInResource.php`, add the import and the `haccp` key.

Add to the imports:
```php
use App\Http\Resources\GoodsIn\GoodsInHaccpResource;
```

(It is in the same namespace directory, but the explicit import is cleaner.)

Add to the `toArray` return array after the `'logs'` key:

```php
            'haccp'                      => $this->whenLoaded('haccp', fn () => $this->haccp ? new GoodsInHaccpResource($this->haccp) : null),
```

The full `toArray` now reads:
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
            'haccp'                      => $this->whenLoaded('haccp', fn () => $this->haccp ? new GoodsInHaccpResource($this->haccp) : null),
        ];
    }
```

- [ ] **Step 8: Run the test — it should pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php --filter=test_goods_in_show_includes_haccp_key
```

Expected: PASS

- [ ] **Step 9: Commit**

```bash
git add app/Models/GoodsInHaccp.php \
        app/Http/Resources/GoodsIn/GoodsInHaccpResource.php \
        app/Models/GoodsIn.php \
        app/Http/Controllers/GoodsIn/GoodsInController.php \
        app/Http/Resources/GoodsIn/GoodsInResource.php \
        tests/Feature/GoodsIn/GoodsInHaccpTest.php
git commit -m "feat: add GoodsInHaccp model, resource, and relationship wiring"
```

---

## Task 2: Upsert and delete endpoints

**Files:**
- Create: `app/Http/Controllers/GoodsIn/GoodsInHaccpController.php`
- Modify: `routes/goods-in.php`
- Modify: `tests/Feature/GoodsIn/GoodsInHaccpTest.php`

- [ ] **Step 1: Add the remaining tests to the test file**

Append these test methods to `tests/Feature/GoodsIn/GoodsInHaccpTest.php` (inside the class, after `test_goods_in_show_includes_haccp_key`):

```php
    public function test_can_create_haccp(): void
    {
        $goodsInId = $this->makeGoodsIn();

        $response = $this->asManager()->putJson(
            "/api/goods-in/{$goodsInId}/haccp",
            $this->haccpPayload()
        );

        $response->assertStatus(200)
            ->assertJsonPath('data.haccp.temperature_cargo', '4.50')
            ->assertJsonPath('data.haccp.view_control.is_truck_clean', true);
    }

    public function test_can_update_haccp(): void
    {
        $goodsInId = $this->makeGoodsIn();
        $this->asManager()->putJson("/api/goods-in/{$goodsInId}/haccp", $this->haccpPayload());

        $response = $this->asManager()->putJson(
            "/api/goods-in/{$goodsInId}/haccp",
            array_merge($this->haccpPayload(), ['temperature_cargo' => 6.1])
        );

        $response->assertStatus(200)
            ->assertJsonPath('data.haccp.temperature_cargo', '6.10');
    }

    public function test_upsert_defaults_supplier_from_goods_in(): void
    {
        $goodsInId = $this->makeGoodsIn();

        $response = $this->asManager()->putJson(
            "/api/goods-in/{$goodsInId}/haccp",
            $this->haccpPayload()
        );

        $response->assertStatus(200)
            ->assertJsonPath('data.haccp.supplier_id', $this->supplierId);
    }

    public function test_can_delete_haccp(): void
    {
        $goodsInId = $this->makeGoodsIn();
        $this->asManager()->putJson("/api/goods-in/{$goodsInId}/haccp", $this->haccpPayload());

        $this->asManager()->deleteJson("/api/goods-in/{$goodsInId}/haccp")
            ->assertStatus(204);

        $this->tenant->run(function () use ($goodsInId) {
            $this->assertDatabaseMissing('goods_in_haccps', ['goods_in_id' => $goodsInId]);
        });
    }

    public function test_delete_returns_404_when_no_haccp(): void
    {
        $goodsInId = $this->makeGoodsIn();

        $this->asManager()->deleteJson("/api/goods-in/{$goodsInId}/haccp")
            ->assertStatus(404);
    }
```

- [ ] **Step 2: Run the new tests to confirm they fail**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php \
  --filter="test_can_create_haccp|test_can_update_haccp|test_upsert_defaults_supplier_from_goods_in|test_can_delete_haccp|test_delete_returns_404_when_no_haccp"
```

Expected: all FAIL with 404 (route not found).

- [ ] **Step 3: Create the controller with upsert and destroy**

Create `app/Http/Controllers/GoodsIn/GoodsInHaccpController.php`:

```php
<?php

namespace App\Http\Controllers\GoodsIn;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsIn\GoodsInHaccpResource;
use App\Http\Resources\GoodsIn\GoodsInResource;
use App\Models\GoodsIn;
use App\Models\GoodsInHaccp;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GoodsInHaccpController extends Controller
{
    public function upsert(Request $request, GoodsIn $goodsIn): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id'                          => 'nullable|integer|exists:suppliers,id',
            'delivery_slip'                        => 'nullable|string|max:255',
            'view_control'                         => 'required|array',
            'view_control.is_truck_clean'          => 'required|boolean',
            'view_control.is_packaging_clean'      => 'required|boolean',
            'view_control.is_damaged'              => 'required|boolean',
            'view_control.is_labeled_correctly'    => 'required|boolean',
            'view_control.is_mhd_correct'          => 'required|boolean',
            'view_control.is_looking_typically'    => 'required|boolean',
            'temperature_cargo'                    => 'nullable|numeric',
            'temperature_between_goods'            => 'nullable|numeric',
            'bio'                                  => 'nullable|array',
            'bio.bio_labeling_correct'             => 'required_with:bio|boolean',
            'bio.bio_amounts_correct'              => 'required_with:bio|boolean',
        ]);

        GoodsInHaccp::updateOrCreate(
            ['goods_in_id' => $goodsIn->id],
            array_merge($validated, [
                'goods_in_id' => $goodsIn->id,
                'supplier_id' => $validated['supplier_id'] ?? $goodsIn->supplier_id,
                'delivery_slip' => $validated['delivery_slip'] ?? $goodsIn->delivery_slip,
                'user_id'     => $request->user()->id,
            ])
        );

        $goodsIn->load(['supplier', 'status', 'articles.article.articleName', 'logs', 'deliveryNoteTemplate', 'haccp.supplier']);

        return response()->json(['data' => new GoodsInResource($goodsIn)]);
    }

    public function destroy(GoodsIn $goodsIn): Response
    {
        $haccp = $goodsIn->haccp;
        abort_if($haccp === null, 404);
        $haccp->delete();

        return response()->noContent();
    }

    public function pdf(GoodsIn $goodsIn): Response
    {
        abort_if($goodsIn->haccp === null, 404, 'No HACCP record for this goods-in.');

        $goodsIn->load([
            'supplier',
            'articles.article.articleName',
            'articles.article.packagingName',
            'haccp.supplier',
            'haccp.user',
        ]);

        $pdf = Pdf::loadView('print.goods-in-haccp.index', [
            'goodsIn' => $goodsIn,
            'haccp'   => $goodsIn->haccp,
        ]);

        return $pdf->download("haccp-{$goodsIn->id}.pdf");
    }
}
```

- [ ] **Step 4: Register the routes**

In `routes/goods-in.php`, add after the existing `bestellung` route:

```php
use App\Http\Controllers\GoodsIn\GoodsInHaccpController;
```

(add to the imports at the top of the file)

Then add inside the group:

```php
    Route::put('/{goodsIn}/haccp',        [GoodsInHaccpController::class, 'upsert']);
    Route::delete('/{goodsIn}/haccp',     [GoodsInHaccpController::class, 'destroy']);
    Route::get('/{goodsIn}/haccp/pdf',    [GoodsInHaccpController::class, 'pdf']);
```

The full file should look like:

```php
<?php

use App\Http\Controllers\GoodsIn\GoodsInController;
use App\Http\Controllers\GoodsIn\GoodsInArticleTraceController;
use App\Http\Controllers\GoodsIn\GoodsInBestellungController;
use App\Http\Controllers\GoodsIn\GoodsInHaccpController;
use App\Http\Controllers\GoodsIn\GoodsInTraceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('goods-in')->group(function () {
    Route::get('/',                    [GoodsInController::class, 'index']);
    Route::post('/',                   [GoodsInController::class, 'store']);
    Route::get('/{goodsIn}',           [GoodsInController::class, 'show']);
    Route::patch('/{goodsIn}',         [GoodsInController::class, 'update']);
    Route::delete('/{goodsIn}',        [GoodsInController::class, 'destroy']);
    Route::post('/{goodsIn}/assign-slots',        [GoodsInController::class, 'assignSlots']);
    Route::post('/{goodsIn}/advance',             [GoodsInController::class, 'advance']);
    Route::post('/{goodsIn}/articles',            [GoodsInController::class, 'addArticle']);
    Route::patch('/{goodsIn}/articles/{article}', [GoodsInController::class, 'updateArticle']);
    Route::delete('/{goodsIn}/articles/{article}',[GoodsInController::class, 'removeArticle']);
    Route::get('/{goodsIn}/trace',                [GoodsInTraceController::class, 'show']);
    Route::get('/{goodsIn}/articles/{goodsInArticle}/trace', [GoodsInArticleTraceController::class, 'show']);
    Route::get('/{goodsIn}/bestellung',           [GoodsInBestellungController::class, 'print']);
    Route::put('/{goodsIn}/haccp',                [GoodsInHaccpController::class, 'upsert']);
    Route::delete('/{goodsIn}/haccp',             [GoodsInHaccpController::class, 'destroy']);
    Route::get('/{goodsIn}/haccp/pdf',            [GoodsInHaccpController::class, 'pdf']);
});
```

- [ ] **Step 5: Run the upsert and delete tests**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php \
  --filter="test_can_create_haccp|test_can_update_haccp|test_upsert_defaults_supplier_from_goods_in|test_can_delete_haccp|test_delete_returns_404_when_no_haccp"
```

Expected: all PASS.

- [ ] **Step 6: Run the full test file to confirm no regressions**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php
```

Expected: all 6 tests PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/GoodsIn/GoodsInHaccpController.php \
        routes/goods-in.php \
        tests/Feature/GoodsIn/GoodsInHaccpTest.php
git commit -m "feat: add HACCP upsert and delete endpoints"
```

---

## Task 3: PDF endpoint and blade view

**Files:**
- Modify: `tests/Feature/GoodsIn/GoodsInHaccpTest.php` — add pdf tests
- Create: `resources/views/print/goods-in-haccp/index.blade.php`

The controller `pdf` action was already added in Task 2. This task adds the blade and the tests.

- [ ] **Step 1: Add PDF tests**

Append these methods to the test class in `tests/Feature/GoodsIn/GoodsInHaccpTest.php`:

```php
    public function test_pdf_returns_404_when_no_haccp(): void
    {
        $goodsInId = $this->makeGoodsIn();

        $this->asManager()->get("/api/goods-in/{$goodsInId}/haccp/pdf")
            ->assertStatus(404);
    }

    public function test_pdf_returns_pdf_when_haccp_exists(): void
    {
        $goodsInId = null;
        $this->tenant->run(function () use (&$goodsInId) {
            $goodsIn = GoodsIn::create([
                'supplier_id'   => $this->supplierId,
                'status_id'     => $this->openStatusId,
                'delivery_date' => '2026-06-08',
                'delivery_slip' => 'LS-001',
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

        $this->asManager()->putJson(
            "/api/goods-in/{$goodsInId}/haccp",
            $this->haccpPayload()
        );

        $response = $this->asManager()->get("/api/goods-in/{$goodsInId}/haccp/pdf");

        $response->assertStatus(200);
        $this->assertStringContainsString(
            'application/pdf',
            $response->headers->get('Content-Type')
        );
    }
```

- [ ] **Step 2: Run the PDF tests to confirm they fail**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php \
  --filter="test_pdf_returns_404_when_no_haccp|test_pdf_returns_pdf_when_haccp_exists"
```

Expected: `test_pdf_returns_404_when_no_haccp` FAIL (no blade yet), `test_pdf_returns_pdf_when_haccp_exists` FAIL (no blade yet).

- [ ] **Step 3: Create the PDF blade view**

Create `resources/views/print/goods-in-haccp/index.blade.php`:

```html
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>HACCP Wareneingang</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; padding: 40px; }
        h2 { font-size: 15px; font-weight: bold; border-bottom: 2px solid #333; padding-bottom: 6px; margin-bottom: 16px; }
        h4 { font-size: 11px; font-weight: bold; margin: 14px 0 5px; }
        .tbl { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .tbl td, .tbl th { padding: 4px 8px; border: 1px solid #ddd; font-size: 10px; }
        .tbl th { text-align: left; background: #f0f0f0; font-weight: 600; width: 220px; }
        .warning { text-align: center; font-weight: bold; font-size: 10px; border: 1px solid #999; padding: 8px; margin-top: 16px; line-height: 1.6; }
        .footer-tbl { width: 100%; border-collapse: collapse; margin-top: 24px; }
        .footer-tbl td { padding: 3px 0; font-size: 10px; width: 33%; }
    </style>
</head>
<body>

<h2>HACCP Wareneingang — Goods In #{{ $goodsIn->id }}</h2>

@php
    $yn = fn($v) => $v === true ? 'Ja' : ($v === false ? 'Nein' : '—');
    $vc = $haccp->view_control ?? [];
@endphp

<table class="tbl">
    <tr><th>Lieferant</th><td>{{ $haccp->supplier?->name ?? $goodsIn->supplier?->name ?? '—' }}</td></tr>
    <tr><th>Lieferschein</th><td>{{ $haccp->delivery_slip ?? '—' }}</td></tr>
    <tr><th>Lieferdatum</th><td>{{ $goodsIn->delivery_date?->format('d.m.Y') ?? '—' }}</td></tr>
</table>

<h4>Gelieferte Artikel</h4>
<table class="tbl">
    <thead>
        <tr>
            <th style="width:30px">#</th>
            <th>Artikel</th>
            <th style="width:130px">Menge</th>
        </tr>
    </thead>
    <tbody>
        @foreach($goodsIn->articles as $i => $article)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $article->article->articleName->name }}</td>
            <td>
                {{ $article->delivered_quantity }} {{ $article->article->weight_unit }}
                @if($article->article->packagingName)
                    ({{ $article->amount_of_units }} {{ $article->article->packagingName->name }})
                @endif
            </td>
        </tr>
        @endforeach
    </tbody>
</table>

<h4>Sichtkontrolle</h4>
<table class="tbl">
    <tr><th>1. Ist der Fremd-LKW sauber?</th><td>{{ $yn($vc['is_truck_clean'] ?? null) }}</td></tr>
    <tr><th>2. Ware und Verpackungen frei von Verunreinigungen?</th><td>{{ $yn($vc['is_packaging_clean'] ?? null) }}</td></tr>
    <tr><th>3. Ware und Verpackung unbeschädigt?</th><td>{{ $yn($vc['is_damaged'] ?? null) }}</td></tr>
    <tr><th>4. Kennzeichnung der Ware richtig?</th><td>{{ $yn($vc['is_labeled_correctly'] ?? null) }}</td></tr>
    <tr><th>5. MHD stimmt mit Lieferschein überein?</th><td>{{ $yn($vc['is_mhd_correct'] ?? null) }}</td></tr>
    <tr><th>6. Ware sieht produkttypisch aus (Geruch, Farbe)?</th><td>{{ $yn($vc['is_looking_typically'] ?? null) }}</td></tr>
</table>

<h4>Temperaturkontrolle <span style="font-weight:400">(max. +7 °C kühlpflichtig / max. -18 °C tiefkühlpflichtig)</span></h4>
<table class="tbl">
    <tr><th>Temperatur Laderaum (°C)</th><td>{{ $haccp->temperature_cargo ?? '—' }}</td></tr>
    <tr><th>Temperatur zwischen der Ware (°C)</th><td>{{ $haccp->temperature_between_goods ?? '—' }}</td></tr>
</table>

@if($haccp->bio !== null)
@php $bio = $haccp->bio; @endphp
<h4>BIO-Kontrolle</h4>
<table class="tbl">
    <tr><th>1. Kennzeichnung BIO/Organic am Produkt vorhanden?</th><td>{{ $yn($bio['bio_labeling_correct'] ?? null) }}</td></tr>
    <tr><th>2. Mengenabgleich richtig?</th><td>{{ $yn($bio['bio_amounts_correct'] ?? null) }}</td></tr>
</table>
@endif

<div class="warning">
    Bei Abweichungen z.B. Verpackungen offen, Temperaturabweichungen, Verschmutzte Verpackungen, unvollständig etc.<br>
    WARE SPERREN, DOKUMENTIEREN UND INFO AN PL/QS
</div>

<table class="footer-tbl">
    <tr>
        <td>Datum: <u>{{ $haccp->updated_at->format('d.m.Y') }}</u></td>
        <td>Uhrzeit: <u>{{ $haccp->updated_at->format('H:i') }}</u></td>
        <td>Mitarbeiter: <u>{{ $haccp->user?->name ?? '—' }}</u></td>
    </tr>
</table>

</body>
</html>
```

- [ ] **Step 4: Run the PDF tests**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php \
  --filter="test_pdf_returns_404_when_no_haccp|test_pdf_returns_pdf_when_haccp_exists"
```

Expected: both PASS.

- [ ] **Step 5: Run the entire test file**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/GoodsInHaccpTest.php
```

Expected: all 8 tests PASS.

- [ ] **Step 6: Commit**

```bash
git add resources/views/print/goods-in-haccp/index.blade.php \
        tests/Feature/GoodsIn/GoodsInHaccpTest.php
git commit -m "feat: add HACCP PDF endpoint and blade view"
```

---

## Task 4: Frontend — HACCP modal on goods-in detail page

**Files:**
- Modify: `frontend/app/pages/goods-in/[id].vue`

All changes are additions to the existing file. The file has four logical sections: Types, Load, script sections (computed/state/handlers), and Template. Changes are in each.

- [ ] **Step 1: Add GoodsInHaccp interface and update GoodsIn interface**

In the `// ─── Types ────` section, after the existing `GoodsIn` interface, add:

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

In the existing `GoodsIn` interface, add one field after `logs?`:

```ts
  haccp?: GoodsInHaccp | null
```

- [ ] **Step 2: Add suppliers ref and update loadLookups**

After the `deliveryNoteTemplates` ref declaration (around line 91), add:

```ts
const suppliers = ref<{ id: number; name: string }[]>([])
```

Replace the `loadLookups` function body to also fetch suppliers:

```ts
async function loadLookups() {
  if (lookupsLoaded.value || lookupsLoading.value) return
  lookupsLoading.value = true
  try {
    const [tpl, sup] = await Promise.all([
      api.get<{ data: DeliveryNoteTemplate[] }>('/api/settings/delivery-note-templates?per_page=500'),
      api.get<{ data: { id: number; name: string }[] }>('/api/settings/suppliers?per_page=500'),
    ])
    deliveryNoteTemplates.value = tpl.data ?? []
    suppliers.value             = sup.data ?? []
    lookupsLoaded.value = true
  } finally {
    lookupsLoading.value = false
  }
}
```

- [ ] **Step 3: Add HACCP state and form**

After the `downloadError` ref (around line 250), add the HACCP state block:

```ts
// ─── HACCP modal ──────────────────────────────────────────────────────────────

const haccpModalOpen     = ref(false)
const haccpSaving        = ref(false)
const haccpDeleting      = ref(false)
const haccpDownloading   = ref(false)
const haccpError         = ref('')

const haccpChecks = [
  { key: 'is_truck_clean'        as const, label: 'Ist der Fremd-LKW sauber?' },
  { key: 'is_packaging_clean'    as const, label: 'Ware und Verpackungen frei von Verunreinigungen?' },
  { key: 'is_damaged'            as const, label: 'Ware und Verpackung unbeschädigt?' },
  { key: 'is_labeled_correctly'  as const, label: 'Kennzeichnung der Ware richtig?' },
  { key: 'is_mhd_correct'        as const, label: 'MHD stimmt mit Lieferschein überein?' },
  { key: 'is_looking_typically'  as const, label: 'Ware sieht produkttypisch aus (Geruch, Farbe)?' },
]

const haccpBioChecks = [
  { key: 'bio_labeling_correct' as const, label: 'BIO/Organic labeling present on product?' },
  { key: 'bio_amounts_correct'  as const, label: 'Quantities match?' },
]

const haccpForm = reactive({
  supplier_id:               null as number | null,
  delivery_slip:             '',
  view_control: {
    is_truck_clean:        null as boolean | null,
    is_packaging_clean:    null as boolean | null,
    is_damaged:            null as boolean | null,
    is_labeled_correctly:  null as boolean | null,
    is_mhd_correct:        null as boolean | null,
    is_looking_typically:  null as boolean | null,
  },
  temperature_cargo:         '',
  temperature_between_goods: '',
  has_bio:                   false,
  bio: {
    bio_labeling_correct: null as boolean | null,
    bio_amounts_correct:  null as boolean | null,
  },
})

function openHaccpModal() {
  const h = goodsIn.value!.haccp
  haccpForm.supplier_id             = h?.supplier_id ?? goodsIn.value!.supplier_id
  haccpForm.delivery_slip           = h?.delivery_slip ?? goodsIn.value!.delivery_slip ?? ''
  haccpForm.temperature_cargo       = h?.temperature_cargo ?? ''
  haccpForm.temperature_between_goods = h?.temperature_between_goods ?? ''
  haccpForm.has_bio                 = h?.bio !== null && h?.bio !== undefined

  Object.assign(haccpForm.view_control, h?.view_control ?? {
    is_truck_clean: null, is_packaging_clean: null, is_damaged: null,
    is_labeled_correctly: null, is_mhd_correct: null, is_looking_typically: null,
  })
  Object.assign(haccpForm.bio, h?.bio ?? {
    bio_labeling_correct: null, bio_amounts_correct: null,
  })

  haccpError.value     = ''
  haccpModalOpen.value = true
  loadLookups()
}

function closeHaccpModal() {
  haccpModalOpen.value = false
}

async function saveHaccp() {
  haccpSaving.value = true
  haccpError.value  = ''
  try {
    const body: Record<string, unknown> = {
      supplier_id:               haccpForm.supplier_id,
      delivery_slip:             haccpForm.delivery_slip.trim() || null,
      view_control:              { ...haccpForm.view_control },
      temperature_cargo:         haccpForm.temperature_cargo !== '' ? haccpForm.temperature_cargo : null,
      temperature_between_goods: haccpForm.temperature_between_goods !== '' ? haccpForm.temperature_between_goods : null,
    }
    if (haccpForm.has_bio) {
      body.bio = { ...haccpForm.bio }
    }
    const res = await api.put<{ data: GoodsIn }>(`/api/goods-in/${id}/haccp`, body)
    Object.assign(goodsIn.value!, res.data)
    haccpModalOpen.value = false
  } catch (e: any) {
    haccpError.value = e.data?.message ?? 'Failed to save HACCP.'
  } finally {
    haccpSaving.value = false
  }
}

async function deleteHaccp() {
  haccpDeleting.value = true
  haccpError.value    = ''
  try {
    await api.delete(`/api/goods-in/${id}/haccp`)
    goodsIn.value!.haccp = null
    haccpModalOpen.value = false
  } catch (e: any) {
    haccpError.value = e.data?.message ?? 'Failed to delete HACCP.'
  } finally {
    haccpDeleting.value = false
  }
}

async function downloadHaccpPdf() {
  haccpDownloading.value = true
  haccpError.value       = ''
  try {
    const res = await fetch(`${apiBase}/api/goods-in/${id}/haccp/pdf`, {
      headers: { Authorization: `Bearer ${token.value}` },
    })
    if (!res.ok) {
      const body = await res.json().catch(() => ({}))
      throw new Error(body.message ?? 'Failed to generate HACCP PDF.')
    }
    const blob = await res.blob()
    const url  = URL.createObjectURL(blob)
    const a    = document.createElement('a')
    a.href     = url
    a.download = `haccp-${id}.pdf`
    a.click()
    URL.revokeObjectURL(url)
  } catch (e: any) {
    haccpError.value = e.message ?? 'Could not download HACCP PDF.'
  } finally {
    haccpDownloading.value = false
  }
}
```

- [ ] **Step 4: Add HACCP button to the page header**

In the `<template>` section, find the header `<div class="flex items-center gap-2">` that contains the advance button and delete button. Add the HACCP button as the first item in that div:

```vue
        <button
          @click="openHaccpModal"
          class="flex items-center gap-2 text-sm font-medium px-3 py-2 rounded-lg border transition-colors"
          :class="goodsIn!.haccp
            ? 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100'
            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'"
        >
          HACCP
          <span v-if="goodsIn!.haccp" class="w-2 h-2 rounded-full bg-emerald-500" />
        </button>
```

The buttons div becomes:
```vue
      <div class="flex items-center gap-2">
        <p v-if="advanceError" class="text-xs text-red-600">{{ advanceError }}</p>
        <button
          @click="openHaccpModal"
          class="flex items-center gap-2 text-sm font-medium px-3 py-2 rounded-lg border transition-colors"
          :class="goodsIn!.haccp
            ? 'bg-emerald-50 border-emerald-200 text-emerald-700 hover:bg-emerald-100'
            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'"
        >
          HACCP
          <span v-if="goodsIn!.haccp" class="w-2 h-2 rounded-full bg-emerald-500" />
        </button>
        <button
          v-if="canAdvance"
          ...
```

- [ ] **Step 5: Add the HACCP modal to the template**

At the end of the `<template>` section, after the closing `</div>` of the trace modal and before the final `</template>`, add:

```vue
    <!-- HACCP MODAL -->
    <div
      v-if="haccpModalOpen"
      class="fixed inset-0 bg-black/50 z-50 overflow-y-auto flex items-start justify-center p-8"
      @click.self="closeHaccpModal"
    >
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-2xl">

        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
          <div>
            <h2 class="font-semibold text-slate-800">HACCP Check</h2>
            <p class="text-xs text-slate-400 mt-0.5">{{ goodsIn!.supplier?.name }} · Goods In #{{ id }}</p>
          </div>
          <div class="flex items-center gap-4">
            <button
              v-if="goodsIn!.haccp"
              @click="deleteHaccp"
              :disabled="haccpDeleting"
              class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50"
            >{{ haccpDeleting ? 'Deleting…' : 'Delete' }}</button>
            <button @click="closeHaccpModal" class="text-slate-400 hover:text-slate-700">
              <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </div>

        <div class="p-6 space-y-6">

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-medium text-slate-600 mb-1">Supplier</label>
              <div v-if="lookupsLoading" class="h-9 bg-slate-100 rounded-lg animate-pulse" />
              <SearchableSelect v-else v-model="haccpForm.supplier_id" :options="suppliers" placeholder="Select supplier…" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-600 mb-1">Delivery slip</label>
              <input v-model="haccpForm.delivery_slip" type="text" placeholder="e.g. LS-20240512"
                class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
            </div>
          </div>

          <div>
            <h3 class="text-sm font-semibold text-slate-700 mb-3">Visual Inspection</h3>
            <div class="space-y-2">
              <div v-for="check in haccpChecks" :key="check.key" class="flex items-center justify-between gap-4">
                <span class="text-sm text-slate-600">{{ check.label }}</span>
                <div class="flex gap-1.5 shrink-0">
                  <button
                    type="button"
                    @click="haccpForm.view_control[check.key] = true"
                    class="px-3 py-1 text-xs rounded-md border transition-colors"
                    :class="haccpForm.view_control[check.key] === true
                      ? 'bg-emerald-100 border-emerald-300 text-emerald-700 font-medium'
                      : 'border-slate-200 text-slate-500 hover:border-slate-300'"
                  >Yes</button>
                  <button
                    type="button"
                    @click="haccpForm.view_control[check.key] = false"
                    class="px-3 py-1 text-xs rounded-md border transition-colors"
                    :class="haccpForm.view_control[check.key] === false
                      ? 'bg-red-100 border-red-300 text-red-700 font-medium'
                      : 'border-slate-200 text-slate-500 hover:border-slate-300'"
                  >No</button>
                </div>
              </div>
            </div>
          </div>

          <div>
            <h3 class="text-sm font-semibold text-slate-700 mb-1">Temperature Control</h3>
            <p class="text-xs text-slate-400 mb-3">Max. +7 °C chilled / Max. -18 °C frozen</p>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-xs text-slate-500 mb-1">Cargo hold (°C)</label>
                <input v-model="haccpForm.temperature_cargo" type="number" step="0.1" placeholder="e.g. 4.5"
                  class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
              </div>
              <div>
                <label class="block text-xs text-slate-500 mb-1">Between goods (°C)</label>
                <input v-model="haccpForm.temperature_between_goods" type="number" step="0.1" placeholder="e.g. 5.0"
                  class="w-full px-2 py-1.5 text-sm border border-slate-300 rounded-md outline-none focus:border-blue-500" />
              </div>
            </div>
          </div>

          <div>
            <label class="flex items-center gap-2 cursor-pointer mb-3">
              <input v-model="haccpForm.has_bio" type="checkbox"
                class="w-4 h-4 rounded border-slate-300 text-blue-600 focus:ring-blue-500" />
              <span class="text-sm font-semibold text-slate-700">This delivery contains bio goods</span>
            </label>
            <div v-if="haccpForm.has_bio" class="pl-6 space-y-2">
              <div v-for="check in haccpBioChecks" :key="check.key" class="flex items-center justify-between gap-4">
                <span class="text-sm text-slate-600">{{ check.label }}</span>
                <div class="flex gap-1.5 shrink-0">
                  <button
                    type="button"
                    @click="haccpForm.bio[check.key] = true"
                    class="px-3 py-1 text-xs rounded-md border transition-colors"
                    :class="haccpForm.bio[check.key] === true
                      ? 'bg-emerald-100 border-emerald-300 text-emerald-700 font-medium'
                      : 'border-slate-200 text-slate-500 hover:border-slate-300'"
                  >Yes</button>
                  <button
                    type="button"
                    @click="haccpForm.bio[check.key] = false"
                    class="px-3 py-1 text-xs rounded-md border transition-colors"
                    :class="haccpForm.bio[check.key] === false
                      ? 'bg-red-100 border-red-300 text-red-700 font-medium'
                      : 'border-slate-200 text-slate-500 hover:border-slate-300'"
                  >No</button>
                </div>
              </div>
            </div>
          </div>

        </div>

        <div class="flex items-center justify-between px-6 py-4 border-t border-slate-200">
          <button @click="closeHaccpModal" class="text-sm text-slate-500 hover:text-slate-700">Cancel</button>
          <div class="flex items-center gap-3">
            <p v-if="haccpError" class="text-xs text-red-600">{{ haccpError }}</p>
            <button
              v-if="goodsIn!.haccp"
              @click="downloadHaccpPdf"
              :disabled="haccpDownloading"
              class="flex items-center gap-2 text-sm text-slate-600 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 px-3 py-2 rounded-lg transition-colors"
            >
              <svg v-if="haccpDownloading" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
              </svg>
              <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
              </svg>
              {{ haccpDownloading ? 'Generating…' : 'Download PDF' }}
            </button>
            <button
              @click="saveHaccp"
              :disabled="haccpSaving"
              class="flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 disabled:opacity-50 transition-colors"
            >
              <svg v-if="haccpSaving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
              </svg>
              {{ haccpSaving ? 'Saving…' : 'Save HACCP' }}
            </button>
          </div>
        </div>

      </div>
    </div>
```

- [ ] **Step 6: Verify TypeScript compiles without errors**

```bash
cd /projects/clever-os-v2/frontend && npx nuxi typecheck 2>&1 | tail -20
```

Expected: no errors, or only pre-existing errors unrelated to HACCP.

- [ ] **Step 7: Run backend tests one final time**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/GoodsIn/
```

Expected: all goods-in tests pass.

- [ ] **Step 8: Commit**

```bash
git add frontend/app/pages/goods-in/[id].vue
git commit -m "feat: add HACCP modal to goods-in detail page"
```
