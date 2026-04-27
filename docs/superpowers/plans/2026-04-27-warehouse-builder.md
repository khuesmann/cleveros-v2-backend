# Warehouse Builder Implementation Plan

> **COMPLETED — do not re-execute.** All tasks in this plan have been implemented and committed. This document is a historical record only. Re-running any step will overwrite working code or create duplicate migrations.

**Goal:** Extend the warehouse structure with `location` (physical address) on warehouses and `code` (traceability identifier, e.g. "A1-03") on slots/areas, plus a GET endpoint to read the full warehouse tree.

**Architecture:** Two additive migrations extend existing tables. The existing `POST /api/settings/warehouses/update` recursive-upsert endpoint is updated to accept and persist the new fields. A new `GET /api/settings/warehouses` endpoint returns the full nested tree. Slots are the atomic storage unit already referenced by `warehouse_items.warehouse_slot_id` — their `code` is the key field for goods traceability and recall.

**Tech Stack:** Laravel 12, PHP 8.4, stancl/tenancy v3, Laravel Sanctum, PHPUnit/SQLite in-memory

> **This is a Phase 2 extension.** The base warehouse upsert endpoint (`POST /api/settings/warehouses/update`) and all four warehouse models/resources already exist and must not be recreated.

---

## Existing files to modify

```
database/migrations/tenant/
  2026_04_27_000001_add_location_to_warehouses_table.php   ← new migration
  2026_04_27_000002_add_code_to_warehouse_slots_table.php  ← new migration
app/Models/Warehouse.php                                   ← add location to fillable
app/Models/WarehouseSlot.php                               ← add code to fillable
app/Http/Resources/Settings/WarehouseResource.php          ← add location field
app/Http/Resources/Settings/WarehouseSlotResource.php      ← add code field
app/Http/Controllers/Settings/WarehouseController.php      ← add index(), extend update() validation
routes/settings.php                                        ← add GET warehouses route
tests/Feature/Settings/WarehouseTest.php                   ← extend with new tests
```

---

## Task 1: Migrations — add `location` and `code` columns

**Files:**
- Create: `database/migrations/tenant/2026_04_27_000001_add_location_to_warehouses_table.php`
- Create: `database/migrations/tenant/2026_04_27_000002_add_code_to_warehouse_slots_table.php`

- [ ] **Step 1: Create the warehouses migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('location')->nullable()->after('is_external');
        });
    }

    public function down(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn('location');
        });
    }
};
```

- [ ] **Step 2: Create the warehouse_slots migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_slots', function (Blueprint $table) {
            $table->string('code')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_slots', function (Blueprint $table) {
            $table->dropColumn('code');
        });
    }
};
```

- [ ] **Step 3: Run tests to confirm nothing broke (migrations run fresh in tests)**

```bash
cd /projects/clever-os-v2 && php artisan test
```

Expected: 62 passed.

- [ ] **Step 4: Commit**

```bash
git add database/migrations/tenant/2026_04_27_000001_add_location_to_warehouses_table.php \
        database/migrations/tenant/2026_04_27_000002_add_code_to_warehouse_slots_table.php
git commit -m "feat: warehouse builder migrations — location on warehouses, code on slots"
```

---

## Task 2: Update models and resources

**Files:**
- Modify: `app/Models/Warehouse.php`
- Modify: `app/Models/WarehouseSlot.php`
- Modify: `app/Http/Resources/Settings/WarehouseResource.php`
- Modify: `app/Http/Resources/Settings/WarehouseSlotResource.php`

- [ ] **Step 1: Update `app/Models/Warehouse.php`**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $fillable = ['slug', 'name', 'sort_number', 'is_external', 'location'];

    protected $casts = ['is_external' => 'boolean'];

    public function rows(): HasMany
    {
        return $this->hasMany(WarehouseRow::class)->orderBy('sort_number');
    }
}
```

- [ ] **Step 2: Update `app/Models/WarehouseSlot.php`**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseSlot extends Model
{
    protected $fillable = ['warehouse_column_id', 'name', 'code'];

    public function column(): BelongsTo
    {
        return $this->belongsTo(WarehouseColumn::class, 'warehouse_column_id');
    }
}
```

- [ ] **Step 3: Update `app/Http/Resources/Settings/WarehouseResource.php`**

```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WarehouseResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'          => $this->id,
            'slug'        => $this->slug,
            'name'        => $this->name,
            'sort_number' => $this->sort_number,
            'is_external' => $this->is_external,
            'location'    => $this->location,
            'rows'        => WarehouseRowResource::collection($this->whenLoaded('rows')),
        ];
    }
}
```

- [ ] **Step 4: Update `app/Http/Resources/Settings/WarehouseSlotResource.php`**

```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class WarehouseSlotResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'   => $this->id,
            'name' => $this->name,
            'code' => $this->code,
        ];
    }
}
```

- [ ] **Step 5: Run tests**

```bash
cd /projects/clever-os-v2 && php artisan test
```

Expected: 62 passed.

- [ ] **Step 6: Commit**

```bash
git add app/Models/Warehouse.php app/Models/WarehouseSlot.php \
        app/Http/Resources/Settings/WarehouseResource.php \
        app/Http/Resources/Settings/WarehouseSlotResource.php
git commit -m "feat: warehouse builder — location and slot code in models and resources"
```

---

## Task 3: Extend controller + routes — GET index + updated update()

**Files:**
- Modify: `app/Http/Controllers/Settings/WarehouseController.php`
- Modify: `routes/settings.php`
- Modify: `tests/Feature/Settings/WarehouseTest.php`

- [ ] **Step 1: Add new tests to `tests/Feature/Settings/WarehouseTest.php`**

Append these methods inside the existing `WarehouseTest` class (before the closing `}`):

```php
    public function test_can_read_warehouse_list(): void
    {
        $this->tenant->run(function () {
            Warehouse::create([
                'slug'        => 'wh-a',
                'name'        => 'Main Store',
                'sort_number' => 1,
                'is_external' => false,
                'location'    => '12 Industrial Rd, Berlin',
            ]);
        });

        $response = $this->asManager()->getJson('/api/settings/warehouses');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Main Store')
            ->assertJsonPath('data.0.location', '12 Industrial Rd, Berlin');
    }

    public function test_can_create_warehouse_with_location_and_slot_code(): void
    {
        $response = $this->asManager()->postJson('/api/settings/warehouses/update', [
            'warehouses' => [
                [
                    'id'          => null,
                    'slug'        => 'wh-b',
                    'name'        => 'Cold Store',
                    'sort_number' => 1,
                    'is_external' => false,
                    'location'    => 'Unit 5, Fridge Lane',
                    'rows'        => [
                        [
                            'id'          => null,
                            'name'        => 'Row A',
                            'sort_number' => 1,
                            'columns'     => [
                                [
                                    'id'          => null,
                                    'name'        => 'Col 1',
                                    'sort_number' => 1,
                                    'slots'       => [
                                        ['id' => null, 'name' => 'Slot 1', 'code' => 'A1-01'],
                                        ['id' => null, 'name' => 'Slot 2', 'code' => 'A1-02'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.0.location', 'Unit 5, Fridge Lane')
            ->assertJsonPath('data.0.rows.0.columns.0.slots.0.code', 'A1-01')
            ->assertJsonPath('data.0.rows.0.columns.0.slots.1.code', 'A1-02');
    }
```

- [ ] **Step 2: Run tests to confirm new tests fail**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Settings/WarehouseTest.php
```

Expected: 3 pass (existing), 2 fail (new tests — 404 on GET, missing `location`/`code` in response).

- [ ] **Step 3: Replace `app/Http/Controllers/Settings/WarehouseController.php`**

```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\WarehouseResource;
use App\Models\Warehouse;
use App\Models\WarehouseColumn;
use App\Models\WarehouseRow;
use App\Models\WarehouseSlot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarehouseController extends Controller
{
    public function index(): JsonResponse
    {
        $warehouses = Warehouse::with('rows.columns.slots')
            ->orderBy('sort_number')
            ->get();

        return response()->json([
            'data' => WarehouseResource::collection($warehouses),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'warehouses'                                          => 'present|array',
            'warehouses.*.id'                                     => 'nullable|integer',
            'warehouses.*.slug'                                   => 'required|string|max:255',
            'warehouses.*.name'                                   => 'required|string|max:255',
            'warehouses.*.sort_number'                            => 'required|integer',
            'warehouses.*.is_external'                            => 'required|boolean',
            'warehouses.*.location'                               => 'nullable|string|max:500',
            'warehouses.*.rows'                                   => 'array',
            'warehouses.*.rows.*.id'                              => 'nullable|integer',
            'warehouses.*.rows.*.name'                            => 'required|string|max:255',
            'warehouses.*.rows.*.sort_number'                     => 'required|integer',
            'warehouses.*.rows.*.columns'                         => 'array',
            'warehouses.*.rows.*.columns.*.id'                    => 'nullable|integer',
            'warehouses.*.rows.*.columns.*.name'                  => 'required|string|max:255',
            'warehouses.*.rows.*.columns.*.sort_number'           => 'required|integer',
            'warehouses.*.rows.*.columns.*.slots'                 => 'array',
            'warehouses.*.rows.*.columns.*.slots.*.id'            => 'nullable|integer',
            'warehouses.*.rows.*.columns.*.slots.*.name'          => 'required|string|max:255',
            'warehouses.*.rows.*.columns.*.slots.*.code'          => 'nullable|string|max:50',
        ]);

        $keptWarehouseIds = collect($validated['warehouses'])->pluck('id')->filter()->values()->all();
        Warehouse::whereNotIn('id', $keptWarehouseIds)->delete();

        foreach ($validated['warehouses'] as $wData) {
            $warehouse = $wData['id']
                ? Warehouse::findOrFail($wData['id'])
                : new Warehouse();

            $warehouse->fill([
                'slug'        => $wData['slug'],
                'name'        => $wData['name'],
                'sort_number' => $wData['sort_number'],
                'is_external' => $wData['is_external'],
                'location'    => $wData['location'] ?? null,
            ])->save();

            $keptRowIds = collect($wData['rows'] ?? [])->pluck('id')->filter()->values()->all();
            $warehouse->rows()->whereNotIn('id', $keptRowIds)->delete();

            foreach ($wData['rows'] ?? [] as $rData) {
                $row = $rData['id']
                    ? WarehouseRow::findOrFail($rData['id'])
                    : new WarehouseRow();

                $row->fill([
                    'warehouse_id' => $warehouse->id,
                    'name'         => $rData['name'],
                    'sort_number'  => $rData['sort_number'],
                ])->save();

                $keptColIds = collect($rData['columns'] ?? [])->pluck('id')->filter()->values()->all();
                $row->columns()->whereNotIn('id', $keptColIds)->delete();

                foreach ($rData['columns'] ?? [] as $cData) {
                    $col = $cData['id']
                        ? WarehouseColumn::findOrFail($cData['id'])
                        : new WarehouseColumn();

                    $col->fill([
                        'warehouse_row_id' => $row->id,
                        'name'             => $cData['name'],
                        'sort_number'      => $cData['sort_number'],
                    ])->save();

                    $keptSlotIds = collect($cData['slots'] ?? [])->pluck('id')->filter()->values()->all();
                    $col->slots()->whereNotIn('id', $keptSlotIds)->delete();

                    foreach ($cData['slots'] ?? [] as $sData) {
                        $slot = $sData['id']
                            ? WarehouseSlot::findOrFail($sData['id'])
                            : new WarehouseSlot();

                        $slot->fill([
                            'warehouse_column_id' => $col->id,
                            'name'                => $sData['name'],
                            'code'                => $sData['code'] ?? null,
                        ])->save();
                    }
                }
            }
        }

        $warehouses = Warehouse::with('rows.columns.slots')
            ->orderBy('sort_number')
            ->get();

        return response()->json([
            'data' => WarehouseResource::collection($warehouses),
        ]);
    }
}
```

- [ ] **Step 4: Update `routes/settings.php`** — add the GET index route and WarehouseController import

Replace the final section of `routes/settings.php`:

```php
<?php

use App\Http\Controllers\Settings\ArticleBaseTypeController;
use App\Http\Controllers\Settings\ArticleSubTypeController;
use App\Http\Controllers\Settings\ArticleTypeController;
use App\Http\Controllers\Settings\EmployeeController;
use App\Http\Controllers\Settings\EmployeePositionController;
use App\Http\Controllers\Settings\ForwarderController;
use App\Http\Controllers\Settings\PalletTypeController;
use App\Http\Controllers\Settings\UserController;
use App\Http\Controllers\Settings\WarehouseController;
use App\Http\Controllers\Settings\WorkStepController;
use App\Http\Controllers\Settings\WorkStepTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin'])->prefix('settings')->group(function () {
    Route::apiResource('users', UserController::class);
    Route::apiResource('employee-positions', EmployeePositionController::class);
    Route::apiResource('employees', EmployeeController::class);
    Route::apiResource('article-base-types', ArticleBaseTypeController::class);
    Route::apiResource('article-types', ArticleTypeController::class);
    Route::apiResource('article-sub-types', ArticleSubTypeController::class);
    Route::apiResource('work-step-types', WorkStepTypeController::class);
    Route::apiResource('work-steps', WorkStepController::class);
    Route::apiResource('forwarders', ForwarderController::class);
    Route::apiResource('pallet-types', PalletTypeController::class);
    Route::get('warehouses', [WarehouseController::class, 'index']);
    Route::post('warehouses/update', [WarehouseController::class, 'update']);
});
```

- [ ] **Step 5: Run warehouse tests**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Settings/WarehouseTest.php
```

Expected: 5/5 pass.

- [ ] **Step 6: Run full test suite**

```bash
cd /projects/clever-os-v2 && php artisan test
```

Expected: 64 passed.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Settings/WarehouseController.php \
        routes/settings.php \
        tests/Feature/Settings/WarehouseTest.php
git commit -m "feat: warehouse builder — GET index, location and slot code support"
```

---

## Phase 2 Extension Complete

| Route | Description |
|---|---|
| `GET /api/settings/warehouses` | Returns full nested warehouse tree (warehouse → rows → columns → slots with codes) |
| `POST /api/settings/warehouses/update` | Recursive upsert/prune — accepts `location` on warehouses and `code` on slots |

Slot `code` (e.g. `"A1-03"`) is the traceability key: `warehouse_items.warehouse_slot_id` + `warehouse_slots.code` uniquely identifies where any batch of goods is stored, enabling precise recall targeting.

**Next:** Phase 3 — Goods In.
