# Stored Product Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a fully functional "Stored Product" feature to the shift detail page — operators record palletised output and assign each pallet to a warehouse slot using the existing visual warehouse grid.

**Architecture:** New `shift_item_stored_products` table stores palletisation details per shift. Slot assignments reuse the polymorphic `WarehouseItem` model (one record per pallet). The existing warehouse grid page gains a second mode (`type=ShiftItemStoredProduct`) alongside `GoodsInArticle`.

**Tech Stack:** Laravel 12 (PHP), PHPUnit, Nuxt 4 (Vue 3, TypeScript, Tailwind CSS)

---

## File Map

| Action | Path |
|---|---|
| Create | `database/migrations/tenant/2026_05_04_000001_create_shift_item_stored_products_table.php` |
| Create | `app/Models/ShiftItemStoredProduct.php` |
| Modify | `app/Models/ShiftItem.php` |
| Create | `app/Http/Resources/Shifts/ShiftItemStoredProductResource.php` |
| Modify | `app/Http/Resources/Shifts/ShiftItemResource.php` |
| Modify | `app/Http/Controllers/Shifts/ShiftItemController.php` |
| Create | `app/Http/Controllers/Shifts/ShiftItemStoredProductController.php` |
| Modify | `routes/shifts.php` |
| Modify | `tests/Feature/Shifts/ShiftSubResourceTest.php` |
| Modify | `frontend/app/pages/shifts/[id].vue` |
| Modify | `frontend/app/pages/warehouse/index.vue` |

---

## Task 1: Migration

**Files:**
- Create: `database/migrations/tenant/2026_05_04_000001_create_shift_item_stored_products_table.php`

- [ ] **Step 1: Create the migration file**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_item_stored_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shift_item_id');
            $table->integer('units');
            $table->decimal('kg_per_unit', 8, 3);
            $table->integer('products_per_pallet');
            $table->integer('pallets');
            $table->unsignedBigInteger('pallet_type_id');
            $table->timestamps();

            $table->foreign('shift_item_id')->references('id')->on('shift_items')->cascadeOnDelete();
            $table->foreign('pallet_type_id')->references('id')->on('pallet_types')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_item_stored_products');
    }
};
```

- [ ] **Step 2: Run the migration**

```bash
cd /projects/clever-os-v2 && php artisan tenants:artisan "migrate --path=database/migrations/tenant/2026_05_04_000001_create_shift_item_stored_products_table.php" --tenant=test
```

Expected: `Migrating: 2026_05_04_000001_create_shift_item_stored_products_table` then `Migrated`.

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_05_04_000001_create_shift_item_stored_products_table.php
git commit -m "feat: add shift_item_stored_products migration"
```

---

## Task 2: Model + ShiftItem Relationship

**Files:**
- Create: `app/Models/ShiftItemStoredProduct.php`
- Modify: `app/Models/ShiftItem.php`

- [ ] **Step 1: Create `ShiftItemStoredProduct` model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ShiftItemStoredProduct extends Model
{
    protected $fillable = [
        'shift_item_id', 'units', 'kg_per_unit',
        'products_per_pallet', 'pallets', 'pallet_type_id',
    ];

    protected $appends = ['warehoused'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class, 'pallet_type_id');
    }

    public function warehouseItems(): MorphMany
    {
        return $this->morphMany(WarehouseItem::class, 'item');
    }

    public function getWarehousedAttribute(): bool
    {
        if ($this->relationLoaded('warehouseItems')) {
            return $this->warehouseItems->count() >= $this->pallets;
        }
        return $this->warehouseItems()->count() >= $this->pallets;
    }
}
```

- [ ] **Step 2: Add `storedProducts()` to `ShiftItem`**

In `app/Models/ShiftItem.php`, add this line after the `sfMixtures()` relationship (line 37):

```php
    public function storedProducts(): HasMany { return $this->hasMany(ShiftItemStoredProduct::class, 'shift_item_id'); }
```

- [ ] **Step 3: Commit**

```bash
git add app/Models/ShiftItemStoredProduct.php app/Models/ShiftItem.php
git commit -m "feat: add ShiftItemStoredProduct model and ShiftItem relationship"
```

---

## Task 3: Resource + ShiftItemResource Update + Eager Loading

**Files:**
- Create: `app/Http/Resources/Shifts/ShiftItemStoredProductResource.php`
- Modify: `app/Http/Resources/Shifts/ShiftItemResource.php`
- Modify: `app/Http/Controllers/Shifts/ShiftItemController.php`

- [ ] **Step 1: Create `ShiftItemStoredProductResource`**

```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemStoredProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'shift_item_id'       => $this->shift_item_id,
            'units'               => $this->units,
            'kg_per_unit'         => (float) $this->kg_per_unit,
            'products_per_pallet' => $this->products_per_pallet,
            'pallets'             => $this->pallets,
            'pallet_type_id'      => $this->pallet_type_id,
            'pallet_type'         => $this->palletType?->name,
            'warehoused'          => $this->warehoused,
            'warehouse_slots'     => $this->whenLoaded('warehouseItems', fn () =>
                $this->warehouseItems
                    ->map(fn ($wi) => $wi->slot?->code ?? $wi->slot?->name)
                    ->filter()
                    ->values()
            ),
        ];
    }
}
```

- [ ] **Step 2: Add `stored_products` to `ShiftItemResource`**

In `app/Http/Resources/Shifts/ShiftItemResource.php`, add an import at the top:

```php
use App\Http\Resources\Shifts\ShiftItemStoredProductResource;
```

Then add this line inside `toArray()`, after the `sf_mixtures` entry (line 36):

```php
            'stored_products'        => ShiftItemStoredProductResource::collection($this->whenLoaded('storedProducts')),
```

- [ ] **Step 3: Extend eager loading in `ShiftItemController`**

In `app/Http/Controllers/Shifts/ShiftItemController.php`, update `loadedShiftItem()` to add `storedProducts.warehouseItems.slot`:

```php
    private function loadedShiftItem(ShiftItem $shiftItem): ShiftItem
    {
        return $shiftItem->load([
            'order.product.recipe.recipeArticles',
            'order.product.recipe.recipeProducts',
            'shiftType', 'shiftState',
            'mixtures.entries', 'fruits.entries',
            'brines', 'packagings', 'employees', 'sfMixtures.entries',
            'storedProducts.warehouseItems.slot', 'storedProducts.palletType',
        ]);
    }
```

- [ ] **Step 4: Commit**

```bash
git add app/Http/Resources/Shifts/ShiftItemStoredProductResource.php \
        app/Http/Resources/Shifts/ShiftItemResource.php \
        app/Http/Controllers/Shifts/ShiftItemController.php
git commit -m "feat: add ShiftItemStoredProductResource and wire into ShiftItemResource"
```

---

## Task 4: Controller

**Files:**
- Create: `app/Http/Controllers/Shifts/ShiftItemStoredProductController.php`

- [ ] **Step 1: Create the controller**

```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemStoredProductResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemStoredProduct;
use App\Models\WarehouseItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ShiftItemStoredProductController extends Controller
{
    private array $rules = [
        'units'               => 'required|integer|min:1',
        'kg_per_unit'         => 'required|numeric|min:0.001',
        'products_per_pallet' => 'required|integer|min:1',
        'pallets'             => 'required|integer|min:1',
        'pallet_type_id'      => 'required|integer|exists:pallet_types,id',
    ];

    public function show(ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        $storedProduct->load(['palletType', 'shiftItem.order.product']);

        return response()->json([
            'data' => [
                'id'            => $storedProduct->id,
                'shift_item_id' => $storedProduct->shift_item_id,
                'pallets'       => $storedProduct->pallets,
                'pallet_type'   => $storedProduct->palletType?->name,
                'product_name'  => $storedProduct->shiftItem->order->product->name ?? null,
            ],
        ]);
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate($this->rules);
        $validated['shift_item_id'] = $shiftItem->id;

        $storedProduct = ShiftItemStoredProduct::create($validated);
        $storedProduct->load(['palletType', 'warehouseItems.slot']);

        return response()->json(['data' => new ShiftItemStoredProductResource($storedProduct)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        abort_if($storedProduct->shift_item_id !== $shiftItem->id, 404);

        if ($storedProduct->warehoused) {
            return response()->json(['message' => 'Cannot edit a warehoused stored product.'], 422);
        }

        $validated = $request->validate($this->rules);
        $storedProduct->update($validated);
        $storedProduct->load(['palletType', 'warehouseItems.slot']);

        return response()->json(['data' => new ShiftItemStoredProductResource($storedProduct)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        abort_if($storedProduct->shift_item_id !== $shiftItem->id, 404);

        if ($storedProduct->warehoused) {
            return response()->json(['message' => 'Cannot delete a warehoused stored product.'], 422);
        }

        $storedProduct->warehouseItems()->delete();
        $storedProduct->delete();

        return response()->json(null, 204);
    }

    public function assignSlots(Request $request, ShiftItem $shiftItem, ShiftItemStoredProduct $storedProduct): JsonResponse
    {
        abort_if($storedProduct->shift_item_id !== $shiftItem->id, 404);

        if ($storedProduct->warehoused) {
            return response()->json(['message' => 'Slots are already assigned.'], 422);
        }

        $validated = $request->validate([
            'slots'   => 'required|array',
            'slots.*' => 'integer|exists:warehouse_slots,id',
        ]);

        if (count($validated['slots']) !== $storedProduct->pallets) {
            return response()->json([
                'message' => "Expected {$storedProduct->pallets} slots, got " . count($validated['slots']) . '.',
            ], 422);
        }

        DB::transaction(function () use ($storedProduct, $validated) {
            $storedProduct->warehouseItems()->delete();

            foreach ($validated['slots'] as $slotId) {
                WarehouseItem::create([
                    'warehouse_slot_id' => $slotId,
                    'item_type'         => ShiftItemStoredProduct::class,
                    'item_id'           => $storedProduct->id,
                    'amount'            => $storedProduct->products_per_pallet,
                    'reserved'          => 0,
                    'blocked'           => 0,
                ]);
            }
        });

        $storedProduct->load(['palletType', 'warehouseItems.slot']);

        return response()->json(['data' => new ShiftItemStoredProductResource($storedProduct)]);
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftItemStoredProductController.php
git commit -m "feat: add ShiftItemStoredProductController"
```

---

## Task 5: Routes

**Files:**
- Modify: `routes/shifts.php`

- [ ] **Step 1: Add stored-product routes**

Replace the contents of `routes/shifts.php` with the version below (adds the shallow `GET` and nested stored-product routes; the shallow route is registered before `/{shiftItem}` to avoid conflicts):

```php
<?php

use App\Http\Controllers\Shifts\ShiftItemController;
use App\Http\Controllers\Shifts\ShiftItemMixtureController;
use App\Http\Controllers\Shifts\ShiftItemFruitController;
use App\Http\Controllers\Shifts\ShiftItemBrineController;
use App\Http\Controllers\Shifts\ShiftItemPackagingController;
use App\Http\Controllers\Shifts\ShiftEmployeeController;
use App\Http\Controllers\Shifts\ShiftItemSemiFinishedProductMixtureController;
use App\Http\Controllers\Shifts\ShiftItemStoredProductController;
use App\Http\Controllers\Shifts\ShiftTypeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('shifts')->group(function () {
    Route::get('/types',                [ShiftTypeController::class, 'index']);

    // Shallow read for warehouse assignment page (must be before /{shiftItem})
    Route::get('/stored-products/{storedProduct}', [ShiftItemStoredProductController::class, 'show']);

    Route::get('/',                     [ShiftItemController::class, 'index']);
    Route::post('/',                    [ShiftItemController::class, 'store']);
    Route::get('/{shiftItem}',          [ShiftItemController::class, 'show']);
    Route::patch('/{shiftItem}',        [ShiftItemController::class, 'update']);
    Route::delete('/{shiftItem}',       [ShiftItemController::class, 'destroy']);
    Route::post('/{shiftItem}/advance', [ShiftItemController::class, 'advance']);

    // Mixtures
    Route::post('/{shiftItem}/mixtures',                                [ShiftItemMixtureController::class, 'store']);
    Route::patch('/{shiftItem}/mixtures/{shiftItemMixture}',            [ShiftItemMixtureController::class, 'update']);
    Route::delete('/{shiftItem}/mixtures/{shiftItemMixture}',           [ShiftItemMixtureController::class, 'destroy']);

    // Fruits
    Route::post('/{shiftItem}/fruits',                                  [ShiftItemFruitController::class, 'store']);
    Route::patch('/{shiftItem}/fruits/{shiftItemFruit}',                [ShiftItemFruitController::class, 'update']);
    Route::delete('/{shiftItem}/fruits/{shiftItemFruit}',               [ShiftItemFruitController::class, 'destroy']);

    // Brines
    Route::post('/{shiftItem}/brines',                                  [ShiftItemBrineController::class, 'store']);
    Route::patch('/{shiftItem}/brines/{shiftItemBrine}',                [ShiftItemBrineController::class, 'update']);
    Route::delete('/{shiftItem}/brines/{shiftItemBrine}',               [ShiftItemBrineController::class, 'destroy']);

    // Packagings
    Route::post('/{shiftItem}/packagings',                              [ShiftItemPackagingController::class, 'store']);
    Route::patch('/{shiftItem}/packagings/{shiftItemPackaging}',        [ShiftItemPackagingController::class, 'update']);
    Route::delete('/{shiftItem}/packagings/{shiftItemPackaging}',       [ShiftItemPackagingController::class, 'destroy']);

    // Employees
    Route::post('/{shiftItem}/employees',                               [ShiftEmployeeController::class, 'store']);
    Route::patch('/{shiftItem}/employees/{shiftEmployee}',              [ShiftEmployeeController::class, 'update']);
    Route::delete('/{shiftItem}/employees/{shiftEmployee}',             [ShiftEmployeeController::class, 'destroy']);

    // Semi-Finished Mixtures
    Route::post('/{shiftItem}/semi-finished-mixtures',                  [ShiftItemSemiFinishedProductMixtureController::class, 'store']);
    Route::patch('/{shiftItem}/semi-finished-mixtures/{sfMixture}',     [ShiftItemSemiFinishedProductMixtureController::class, 'update']);
    Route::delete('/{shiftItem}/semi-finished-mixtures/{sfMixture}',    [ShiftItemSemiFinishedProductMixtureController::class, 'destroy']);

    // Stored Products
    Route::post('/{shiftItem}/stored-products',                                          [ShiftItemStoredProductController::class, 'store']);
    Route::patch('/{shiftItem}/stored-products/{storedProduct}',                         [ShiftItemStoredProductController::class, 'update']);
    Route::delete('/{shiftItem}/stored-products/{storedProduct}',                        [ShiftItemStoredProductController::class, 'destroy']);
    Route::post('/{shiftItem}/stored-products/{storedProduct}/assign-slots',             [ShiftItemStoredProductController::class, 'assignSlots']);
});
```

- [ ] **Step 2: Verify routes list**

```bash
cd /projects/clever-os-v2 && php artisan route:list --path=api/shifts | grep stored
```

Expected output includes 5 routes: GET stored-products/{storedProduct}, POST /{shiftItem}/stored-products, PATCH, DELETE, POST assign-slots.

- [ ] **Step 3: Commit**

```bash
git add routes/shifts.php
git commit -m "feat: add stored-product routes"
```

---

## Task 6: Backend Tests

**Files:**
- Modify: `tests/Feature/Shifts/ShiftSubResourceTest.php`

- [ ] **Step 1: Add `$palletTypeId`, `$slotId1`, `$slotId2` properties to the test class**

After the existing private properties (around line 48), add:

```php
    private int $palletTypeId;
    private int $slotId1;
    private int $slotId2;
```

- [ ] **Step 2: Add missing imports to the top of the test file**

After the existing `use` statements, add:

```php
use App\Models\PalletType;
use App\Models\ShiftItemStoredProduct;
use App\Models\Warehouse;
use App\Models\WarehouseColumn;
use App\Models\WarehouseItem;
use App\Models\WarehouseRow;
use App\Models\WarehouseSlot;
```

- [ ] **Step 3: Extend `setUp()` to create PalletType and two WarehouseSlots**

Inside the `$this->tenant->run(function () { ... })` block in `setUp()`, after the final `$this->recipeId = $recipe->id;` line, add:

```php
            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);
            $this->palletTypeId = $palletType->id;

            $warehouse = Warehouse::create(['name' => 'Main', 'slug' => 'main', 'sort_number' => 1, 'is_external' => false]);
            $row       = WarehouseRow::create(['warehouse_id' => $warehouse->id, 'name' => 'A', 'sort_number' => 1000]);
            $col1      = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C1', 'sort_number' => 1001]);
            $col2      = WarehouseColumn::create(['warehouse_row_id' => $row->id, 'name' => 'C2', 'sort_number' => 1002]);
            $this->slotId1 = WarehouseSlot::create(['warehouse_column_id' => $col1->id, 'name' => 'A1', 'code' => 'A1'])->id;
            $this->slotId2 = WarehouseSlot::create(['warehouse_column_id' => $col2->id, 'name' => 'A2', 'code' => 'A2'])->id;
```

- [ ] **Step 4: Run existing tests to confirm setUp still passes**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php
```

Expected: all existing tests pass.

- [ ] **Step 5: Add stored-product tests at the bottom of the test class (before the closing `}`)**

```php
    // --- Stored Products ---

    public function test_can_create_stored_product(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products", [
            'units'               => 100,
            'kg_per_unit'         => 0.5,
            'products_per_pallet' => 20,
            'pallets'             => 5,
            'pallet_type_id'      => $this->palletTypeId,
        ])->assertStatus(201)
          ->assertJsonPath('data.units', 100)
          ->assertJsonPath('data.pallets', 5)
          ->assertJsonPath('data.warehoused', false)
          ->assertJsonPath('data.pallet_type', 'Euro');
    }

    public function test_stored_product_requires_valid_pallet_type(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products", [
            'units'               => 100,
            'kg_per_unit'         => 0.5,
            'products_per_pallet' => 20,
            'pallets'             => 5,
            'pallet_type_id'      => 9999,
        ])->assertStatus(422);
    }

    public function test_can_update_stored_product(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 50,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 10,
            'pallets'             => 5,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}", [
            'units'               => 80,
            'kg_per_unit'         => 0.75,
            'products_per_pallet' => 20,
            'pallets'             => 4,
            'pallet_type_id'      => $this->palletTypeId,
        ])->assertStatus(200)
          ->assertJsonPath('data.units', 80)
          ->assertJsonPath('data.pallets', 4);
    }

    public function test_cannot_update_warehoused_stored_product(): void
    {
        [$spId] = $this->tenant->run(function () {
            $sp = ShiftItemStoredProduct::create([
                'shift_item_id'       => $this->shiftItemId,
                'units'               => 20,
                'kg_per_unit'         => 1.0,
                'products_per_pallet' => 10,
                'pallets'             => 1,
                'pallet_type_id'      => $this->palletTypeId,
            ]);
            WarehouseItem::create([
                'warehouse_slot_id' => $this->slotId1,
                'item_type'         => ShiftItemStoredProduct::class,
                'item_id'           => $sp->id,
                'amount'            => 10,
            ]);
            return [$sp->id];
        });

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}", [
            'units'               => 30,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 10,
            'pallets'             => 1,
            'pallet_type_id'      => $this->palletTypeId,
        ])->assertStatus(422);
    }

    public function test_can_delete_stored_product(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 20,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 10,
            'pallets'             => 1,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}")
            ->assertStatus(204);

        $this->tenant->run(fn () =>
            $this->assertDatabaseMissing('shift_item_stored_products', ['id' => $spId])
        );
    }

    public function test_cannot_delete_warehoused_stored_product(): void
    {
        [$spId] = $this->tenant->run(function () {
            $sp = ShiftItemStoredProduct::create([
                'shift_item_id'       => $this->shiftItemId,
                'units'               => 20,
                'kg_per_unit'         => 1.0,
                'products_per_pallet' => 10,
                'pallets'             => 1,
                'pallet_type_id'      => $this->palletTypeId,
            ]);
            WarehouseItem::create([
                'warehouse_slot_id' => $this->slotId1,
                'item_type'         => ShiftItemStoredProduct::class,
                'item_id'           => $sp->id,
                'amount'            => 10,
            ]);
            return [$sp->id];
        });

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}")
            ->assertStatus(422);
    }

    public function test_can_assign_slots(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 40,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 20,
            'pallets'             => 2,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}/assign-slots", [
            'slots' => [$this->slotId1, $this->slotId2],
        ])->assertStatus(200)
          ->assertJsonPath('data.warehoused', true)
          ->assertJsonCount(2, 'data.warehouse_slots');

        $this->tenant->run(fn () =>
            $this->assertDatabaseCount('warehouse_items', 2)
        );
    }

    public function test_assign_slots_rejects_wrong_count(): void
    {
        $spId = $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 40,
            'kg_per_unit'         => 1.0,
            'products_per_pallet' => 20,
            'pallets'             => 2,
            'pallet_type_id'      => $this->palletTypeId,
        ])->id);

        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/stored-products/{$spId}/assign-slots", [
            'slots' => [$this->slotId1],
        ])->assertStatus(422);
    }

    public function test_shift_detail_includes_stored_products(): void
    {
        $this->tenant->run(fn () => ShiftItemStoredProduct::create([
            'shift_item_id'       => $this->shiftItemId,
            'units'               => 100,
            'kg_per_unit'         => 0.5,
            'products_per_pallet' => 20,
            'pallets'             => 5,
            'pallet_type_id'      => $this->palletTypeId,
        ]));

        $this->asWorker()->getJson("/api/shifts/{$this->shiftItemId}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.stored_products')
            ->assertJsonPath('data.stored_products.0.units', 100)
            ->assertJsonPath('data.stored_products.0.warehoused', false);
    }
```

- [ ] **Step 6: Run the new tests to verify they pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php --filter stored
```

Expected: 9 tests, 9 passed.

- [ ] **Step 7: Run the full test suite to check for regressions**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Shifts/
```

Expected: all tests pass.

- [ ] **Step 8: Commit**

```bash
git add tests/Feature/Shifts/ShiftSubResourceTest.php
git commit -m "test: add stored product sub-resource tests"
```

---

## Task 7: Frontend — Shifts Detail Modal

**Files:**
- Modify: `frontend/app/pages/shifts/[id].vue`

This task has four sub-steps: types, lookups + form logic, modal template content, card counter.

- [ ] **Step 1: Add `PalletType` and `ShiftItemStoredProduct` interfaces**

In the `// ─── Types ───` section, after the `ShiftItemPackaging` interface (line 33), add:

```ts
interface PalletType { id: number; name: string }
interface ShiftItemStoredProduct {
  id: number
  shift_item_id: number
  units: number
  kg_per_unit: number
  products_per_pallet: number
  pallets: number
  pallet_type_id: number
  pallet_type: string | null
  warehoused: boolean
  warehouse_slots: string[]
}
```

- [ ] **Step 2: Add `stored_products` to the `ShiftItem` interface**

In the `ShiftItem` interface, after `sf_mixtures?: ShiftItemMixture[]` (line 64), add:

```ts
  stored_products?: ShiftItemStoredProduct[]
```

- [ ] **Step 3: Add `palletTypes` ref and extend the `onMounted` lookup fetch**

After the existing `const articles = ref<Article[]>([])` line (line 78), add:

```ts
const palletTypes  = ref<PalletType[]>([])
```

In `onMounted`, replace the existing `Promise.all` block with:

```ts
onMounted(async () => {
  const [emps, wss, ans, sups, arts, pts] = await Promise.all([
    api.get<{ data: Employee[] }>('/api/settings/employees?per_page=500'),
    api.get<{ data: WorkStep[] }>('/api/settings/work-steps?per_page=500'),
    api.get<{ data: ArticleName[] }>('/api/settings/article-names?per_page=500'),
    api.get<{ data: Supplier[] }>('/api/settings/suppliers?per_page=500'),
    api.get<{ data: Article[] }>('/api/settings/articles?per_page=500'),
    api.get<{ data: PalletType[] }>('/api/settings/pallet-types?per_page=500'),
  ])
  employees.value    = emps.data ?? []
  workSteps.value    = wss.data ?? []
  articleNames.value = ans.data ?? []
  suppliers.value    = sups.data ?? []
  articles.value     = arts.data ?? []
  palletTypes.value  = pts.data ?? []
  lookupsReady.value = true
})
```

- [ ] **Step 4: Add stored product form state and functions**

Find the `// ─── Packaging ───` section. After the `deletePackaging` function and before `// ─── Gas ───`, add:

```ts
// ─── Stored Product ───────────────────────────────────────────────────────────

const spForm = reactive({
  units:               null as number | null,
  kg_per_unit:         null as number | null,
  products_per_pallet: null as number | null,
  pallets:             null as number | null,
  pallet_type_id:      null as number | null,
})
const spSaving = ref(false)
const spError  = ref('')

function resetSpForm() {
  Object.assign(spForm, { units: null, kg_per_unit: null, products_per_pallet: null, pallets: null, pallet_type_id: null })
  spError.value = ''
}

async function saveStoredProduct() {
  spSaving.value = true
  spError.value  = ''
  try {
    const res = await api.post<{ data: ShiftItemStoredProduct }>(`/api/shifts/${id}/stored-products`, {
      units:               spForm.units,
      kg_per_unit:         spForm.kg_per_unit,
      products_per_pallet: spForm.products_per_pallet,
      pallets:             spForm.pallets,
      pallet_type_id:      spForm.pallet_type_id,
    })
    shiftItem.value!.stored_products = [...(shiftItem.value!.stored_products ?? []), res.data]
    resetSpForm()
  } catch (e: any) {
    spError.value = e.data?.message ?? 'Failed to save.'
  } finally {
    spSaving.value = false
  }
}

const deletingSpId = ref<number | null>(null)
async function deleteStoredProduct(spId: number) {
  deletingSpId.value = spId
  try {
    await api.delete(`/api/shifts/${id}/stored-products/${spId}`)
    shiftItem.value!.stored_products = shiftItem.value!.stored_products!.filter(p => p.id !== spId)
  } catch (e: any) {
    spError.value = e.data?.message ?? 'Failed to delete.'
  } finally {
    deletingSpId.value = null
  }
}

function goToWarehouseAssign(sp: ShiftItemStoredProduct) {
  navigateTo(`/warehouse?assign=${sp.id}&type=ShiftItemStoredProduct`)
}

const spFormValid = computed(() =>
  spForm.units !== null &&
  spForm.kg_per_unit !== null &&
  spForm.products_per_pallet !== null &&
  spForm.pallets !== null &&
  spForm.pallet_type_id !== null
)
```

- [ ] **Step 5: Replace the stored product modal placeholder with the full modal**

Find this block in the template (around line 1085):

```vue
            <!-- STORED PRODUCT (future) -->
            <template v-if="activeModal === 'stored_product'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Stored Product</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 text-center text-sm text-slate-400 py-12">This section will be available in a future update.</div>
            </template>
```

Replace it with:

```vue
            <!-- STORED PRODUCT -->
            <template v-if="activeModal === 'stored_product'">
              <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
                <h2 class="font-semibold text-slate-800">Stored Product</h2>
                <button @click="closeModal" class="text-slate-400 hover:text-slate-700">
                  <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
              </div>
              <div class="p-6 space-y-6">
                <!-- Existing entries -->
                <div v-if="shiftItem.stored_products?.length" class="border border-slate-200 rounded-xl overflow-hidden divide-y divide-slate-100">
                  <div v-for="sp in shiftItem.stored_products" :key="sp.id" class="flex items-center gap-4 px-4 py-3">
                    <div class="flex-1 min-w-0">
                      <p class="text-sm font-medium text-slate-800">
                        {{ sp.units }} units · {{ sp.kg_per_unit }} kg/unit · {{ sp.products_per_pallet }} per pallet
                      </p>
                      <p class="text-xs text-slate-500">{{ sp.pallets }} pallets · {{ sp.pallet_type ?? '—' }}</p>
                      <p v-if="sp.warehouse_slots?.length" class="text-xs text-slate-400 font-mono mt-0.5">
                        {{ sp.warehouse_slots.join(', ') }}
                      </p>
                    </div>
                    <span v-if="sp.warehoused" class="text-xs font-medium px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 shrink-0">
                      Warehoused ✓
                    </span>
                    <button v-else @click="goToWarehouseAssign(sp)"
                      class="text-xs font-medium px-3 py-1.5 rounded-lg bg-blue-600 text-white hover:bg-blue-700 transition-colors shrink-0">
                      Assign warehouse →
                    </button>
                    <button v-if="!sp.warehoused" @click="deleteStoredProduct(sp.id)" :disabled="deletingSpId === sp.id"
                      class="text-xs text-red-500 hover:text-red-700 disabled:opacity-50 shrink-0">
                      {{ deletingSpId === sp.id ? '…' : 'Delete' }}
                    </button>
                  </div>
                </div>
                <p v-else class="text-sm text-slate-400 text-center py-4">No stored product entries yet.</p>

                <!-- Add form -->
                <div class="border-t border-slate-100 pt-5 space-y-4">
                  <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Add entry</p>
                  <div class="grid grid-cols-2 gap-4">
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Units <span class="text-red-400">*</span></label>
                      <input v-model.number="spForm.units" type="number" min="1" step="1"
                        class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">kg / unit <span class="text-red-400">*</span></label>
                      <input v-model.number="spForm.kg_per_unit" type="number" min="0.001" step="0.001"
                        class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Products per pallet <span class="text-red-400">*</span></label>
                      <input v-model.number="spForm.products_per_pallet" type="number" min="1" step="1"
                        class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-600 mb-1">Pallets <span class="text-red-400">*</span></label>
                      <input v-model.number="spForm.pallets" type="number" min="1" step="1"
                        class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500" />
                    </div>
                    <div class="col-span-2">
                      <label class="block text-xs font-medium text-slate-600 mb-1">Pallet type <span class="text-red-400">*</span></label>
                      <SearchableSelect v-model="spForm.pallet_type_id" :options="palletTypes" placeholder="Select pallet type…" />
                    </div>
                  </div>
                  <p v-if="spError" class="text-xs text-red-600">{{ spError }}</p>
                  <button @click="saveStoredProduct" :disabled="spSaving || !spFormValid"
                    class="text-sm font-medium px-5 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors">
                    {{ spSaving ? 'Adding…' : 'Add entry' }}
                  </button>
                </div>
              </div>
            </template>
```

- [ ] **Step 6: Update the Stored Product card counter**

Find this block in the template (around line 625):

```vue
          <div @click="openModal('stored_product')"
            class="bg-slate-800 border-2 border-slate-700 rounded-2xl p-4 text-center cursor-pointer hover:bg-slate-700 transition-colors">
            <img src="/img/shift-icons/shelf.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-white">Stored Product</p>
            <p class="text-[10px] text-slate-300 mt-1">0 entries</p>
          </div>
```

Replace the static subtitle with a dynamic count:

```vue
          <div @click="openModal('stored_product')"
            class="bg-slate-800 border-2 border-slate-700 rounded-2xl p-4 text-center cursor-pointer hover:bg-slate-700 transition-colors">
            <img src="/img/shift-icons/shelf.png" class="w-11 h-11 object-contain mx-auto mb-2" />
            <p class="text-xs font-bold text-white">Stored Product</p>
            <p class="text-[10px] text-slate-300 mt-1">{{ shiftItem.stored_products?.length ?? 0 }} entries</p>
          </div>
```

- [ ] **Step 7: Commit**

```bash
git add frontend/app/pages/shifts/\[id\].vue
git commit -m "feat: add Stored Product modal to shift detail page"
```

---

## Task 8: Frontend — Warehouse Page Extension

**Files:**
- Modify: `frontend/app/pages/warehouse/index.vue`

- [ ] **Step 1: Add `StoredProductForAssign` interface and ref**

In the `// ─── Types ───` section (after `GoodsInForAssign`, around line 44), add:

```ts
interface StoredProductForAssign {
  id: number
  shift_item_id: number
  pallets: number
  pallet_type: string | null
  product_name: string | null
}
```

After the `const goodsInForAssign = ref<GoodsInForAssign | null>(null)` line, add:

```ts
const storedProductForAssign = ref<StoredProductForAssign | null>(null)
```

- [ ] **Step 2: Scope `assignGoodsInId` to GoodsInArticle type only and add `assignStoredProductId`**

Replace the existing `assignGoodsInId` and `assignItemType` computed properties with:

```ts
const assignGoodsInId = computed(() =>
  route.query.assign && (!route.query.type || route.query.type === 'GoodsInArticle')
    ? String(route.query.assign) : null
)

const assignStoredProductId = computed(() =>
  route.query.assign && route.query.type === 'ShiftItemStoredProduct'
    ? String(route.query.assign) : null
)

const isAssigning = computed(() => !!(assignGoodsInId.value || assignStoredProductId.value))
```

- [ ] **Step 3: Extend `useAsyncData` to fetch stored product when in stored product mode**

Replace the existing `useAsyncData` block with:

```ts
await useAsyncData('warehouse-overview', async () => {
  const promises: Promise<any>[] = [
    api.get<{ data: Warehouse[] }>('/api/settings/warehouses?with_items=1'),
  ]
  if (assignGoodsInId.value) {
    promises.push(api.get<{ data: GoodsInForAssign }>(`/api/goods-in/${assignGoodsInId.value}`))
  }
  if (assignStoredProductId.value) {
    promises.push(api.get<{ data: StoredProductForAssign }>(`/api/shifts/stored-products/${assignStoredProductId.value}`))
  }
  const [wRes, secondRes] = await Promise.all(promises)
  warehouses.value = wRes.data ?? []
  if (assignGoodsInId.value && secondRes) goodsInForAssign.value = secondRes.data ?? null
  if (assignStoredProductId.value && secondRes) storedProductForAssign.value = secondRes.data ?? null
})
```

- [ ] **Step 4: Add stored product slot tracking state and functions**

After the `watchEffect` block that auto-selects the first article (around line 328), add:

```ts
// ─── Stored product assignment ────────────────────────────────────────────────

const storedProductSlots = ref<number[]>([])

function tapStoredProductSlot(slotId: number) {
  const idx = storedProductSlots.value.indexOf(slotId)
  if (idx !== -1) {
    storedProductSlots.value.splice(idx, 1)
    return
  }
  if (storedProductSlots.value.length >= (storedProductForAssign.value?.pallets ?? 0)) return
  storedProductSlots.value.push(slotId)
}

const storedProductAllAssigned = computed(() =>
  storedProductForAssign.value !== null &&
  storedProductSlots.value.length === storedProductForAssign.value.pallets
)

async function confirmStoredProductAssignment() {
  confirming.value   = true
  confirmError.value = ''
  try {
    await api.post(
      `/api/shifts/${storedProductForAssign.value!.shift_item_id}/stored-products/${storedProductForAssign.value!.id}/assign-slots`,
      { slots: storedProductSlots.value }
    )
    navigateTo(`/shifts/${storedProductForAssign.value!.shift_item_id}`)
  } catch (e: any) {
    confirmError.value = e.data?.message ?? 'Failed to save assignments.'
  } finally {
    confirming.value = false
  }
}

function cancelStoredProductAssignment() {
  navigateTo(`/shifts/${storedProductForAssign.value!.shift_item_id}`)
}
```

- [ ] **Step 5: Update `slotCellStyle` to handle stored product slots**

In `slotCellStyle`, add a stored product branch immediately before the existing `if (assignGoodsInId.value) {` block:

```ts
  if (assignStoredProductId.value) {
    if (storedProductSlots.value.includes(slot.id)) {
      return { backgroundColor: '#3b82f6', borderColor: '#2563eb', cursor: 'pointer' }
    }
    return storedProductSlots.value.length < (storedProductForAssign.value?.pallets ?? 0)
      ? { backgroundColor: '#ffffff', borderColor: '#cbd5e1', cursor: 'pointer' }
      : { backgroundColor: '#f1f5f9', borderColor: '#e2e8f0', cursor: 'default' }
  }
```

- [ ] **Step 6: Update `slotLabelColor` to handle stored product slots**

Replace:

```ts
  if (assignedSlots.value.has(slot.id)) return '#ffffff'
  if (!assignGoodsInId.value && slot.items.length > 0) return '#ffffff'
```

With:

```ts
  if (assignedSlots.value.has(slot.id)) return '#ffffff'
  if (storedProductSlots.value.includes(slot.id)) return '#ffffff'
  if (!isAssigning.value && slot.items.length > 0) return '#ffffff'
```

- [ ] **Step 7: Update `handleCellClick` to route to stored product tap**

Replace:

```ts
function handleCellClick(cell: GridCell | null) {
  if (!cell?.slot) return
  if (assignGoodsInId.value) tapSlot(cell.slot.id)
  else openSlotModal(cell.slot)
}
```

With:

```ts
function handleCellClick(cell: GridCell | null) {
  if (!cell?.slot) return
  if (assignGoodsInId.value) { tapSlot(cell.slot.id); return }
  if (assignStoredProductId.value) { tapStoredProductSlot(cell.slot.id); return }
  openSlotModal(cell.slot)
}
```

- [ ] **Step 8: Update `openSlotModal` to guard on `isAssigning`**

Replace:

```ts
  if (assignGoodsInId.value) return
```

With:

```ts
  if (isAssigning.value) return
```

- [ ] **Step 9: Update the assignment hint banner in the template**

Find the existing hint banner:

```vue
          <!-- Assignment mode hint -->
          <div v-if="assignGoodsInId && selectedArticleId" class="mb-4 flex items-center gap-2 bg-blue-50 border border-blue-200 rounded-lg px-4 py-2.5 text-sm text-blue-700">
```

Replace it with two banners:

```vue
          <!-- Assignment mode hints -->
          <div v-if="assignGoodsInId && selectedArticleId" class="mb-4 flex items-center gap-2 bg-blue-50 border border-blue-200 rounded-lg px-4 py-2.5 text-sm text-blue-700">
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>
              Tap slots for <strong>{{ selectedArticle?.article?.article_name?.name ?? '?' }}</strong>
              — {{ slotAssignments.get(selectedArticleId)?.length ?? 0 }} / {{ selectedArticle ? slotsNeeded(selectedArticle) : 0 }} slots assigned
            </span>
          </div>
          <div v-if="assignStoredProductId" class="mb-4 flex items-center gap-2 bg-blue-50 border border-blue-200 rounded-lg px-4 py-2.5 text-sm text-blue-700">
            <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>
              Tap slots for <strong>{{ storedProductForAssign?.product_name ?? 'Stored Product' }}</strong>
              — {{ storedProductSlots.length }} / {{ storedProductForAssign?.pallets ?? 0 }} pallets assigned
            </span>
          </div>
```

- [ ] **Step 10: Add the stored product assignment sidebar panel**

In the template, find the existing `<aside v-if="assignGoodsInId" ...>` block. After its closing `</aside>` tag, add a new sidebar for stored products:

```vue
    <!-- Stored product assignment panel -->
    <aside
      v-if="assignStoredProductId && storedProductForAssign"
      class="w-80 bg-white border-r border-slate-200 flex flex-col shrink-0"
    >
      <div class="px-5 py-4 border-b border-slate-200">
        <div class="flex items-center justify-between mb-1">
          <h2 class="font-semibold text-slate-800 text-sm">Assign to warehouse</h2>
          <button @click="cancelStoredProductAssignment" class="text-slate-400 hover:text-slate-700">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
        <p class="text-xs text-slate-500">{{ storedProductForAssign.product_name ?? 'Stored Product' }}</p>
      </div>

      <div class="flex-1 overflow-y-auto px-5 py-4">
        <div
          class="px-4 py-3 rounded-xl border-2 transition-colors"
          :class="storedProductAllAssigned ? 'border-emerald-400 bg-emerald-50' : 'border-blue-400 bg-blue-50'"
        >
          <p class="text-sm font-medium text-slate-800">{{ storedProductForAssign.product_name ?? '—' }}</p>
          <p class="text-xs text-slate-500 mt-0.5">{{ storedProductForAssign.pallet_type ?? '—' }}</p>
          <div class="mt-2 flex items-center gap-2">
            <div
              class="text-xs font-semibold px-2 py-0.5 rounded"
              :class="storedProductAllAssigned
                ? 'bg-emerald-100 text-emerald-700'
                : storedProductSlots.length > 0
                  ? 'bg-amber-100 text-amber-700'
                  : 'bg-slate-100 text-slate-400'"
            >
              {{ storedProductSlots.length }}/{{ storedProductForAssign.pallets }}
            </div>
            <span class="text-xs text-slate-400">pallets assigned</span>
          </div>
          <div v-if="storedProductSlots.length > 0" class="text-xs font-mono text-slate-400 mt-1">
            {{ storedProductSlots.map(slotCode).join(', ') }}
          </div>
        </div>
      </div>

      <div class="border-t border-slate-200 px-5 py-4">
        <p v-if="confirmError" class="text-xs text-red-600 mb-3">{{ confirmError }}</p>
        <p v-if="!storedProductAllAssigned" class="text-xs text-slate-400 mb-3">
          {{ storedProductSlots.length }} / {{ storedProductForAssign.pallets }} slots assigned
        </p>
        <button
          @click="confirmStoredProductAssignment"
          :disabled="!storedProductAllAssigned || confirming"
          class="w-full flex items-center justify-center gap-2 text-sm font-medium bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
        >
          <svg v-if="confirming" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
          </svg>
          {{ confirming ? 'Saving…' : 'Confirm assignment' }}
        </button>
      </div>
    </aside>
```

- [ ] **Step 11: Commit**

```bash
git add frontend/app/pages/warehouse/index.vue
git commit -m "feat: extend warehouse page to handle ShiftItemStoredProduct assignment"
```

---

## Self-Review Checklist (completed inline)

- **Spec coverage:** All spec sections covered — data model (Task 1-2), backend controller (Task 4), routes (Task 5), `ShiftItemResource` update (Task 3), shift modal (Task 7), warehouse extension (Task 8). ✓
- **Placeholder scan:** No TBDs or incomplete steps. ✓
- **Type consistency:** `ShiftItemStoredProduct` interface in frontend matches resource fields. `storedProductForAssign` used consistently across Tasks 8 steps 1-10. `storedProductSlots` (array of slot IDs) used in tapStoredProductSlot, storedProductAllAssigned, confirmStoredProductAssignment, slotCellStyle, slotLabelColor. ✓
- **Route conflict:** Shallow `GET /stored-products/{storedProduct}` registered before `GET /{shiftItem}` in Task 5. ✓
