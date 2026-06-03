# Production Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implement the production domain — production settings (production lines, recipes, products), orders, shifts with tablet sub-resources, and Goods Out product line items.

**Architecture:** Four subsystems on `phase-5-production`. Production settings extend `routes/settings.php` (role:manager,admin). Orders get `routes/orders.php`, Shifts get `routes/shifts.php` (both role:manager,admin,pro). Goods Out Products extend `routes/goods-out.php`. No migrations — all tables exist in the scaffold. The `Product` model introduced in Task 1 unblocks the `goods_out_products` morph.

**Tech Stack:** Laravel 12, PHP 8.4, stancl/tenancy v3, Laravel Sanctum, PHPUnit/SQLite in-memory

**Baseline:** 110 tests passing on branch `phase-5-production`.

---

## File Map

```
app/Models/
  ProductionLine.php                                   [CREATE]
  Recipe.php                                           [CREATE]
  RecipeArticle.php                                    [CREATE]
  RecipeProduct.php                                    [CREATE]
  Product.php                                          [CREATE]
  ProductWorkStep.php                                  [CREATE]
  Order.php                                            [CREATE]
  ShiftType.php                                        [CREATE]
  ShiftState.php                                       [CREATE]
  ShiftItem.php                                        [CREATE]
  ShiftItemMixture.php                                 [CREATE]
  ShiftItemMixtureEntry.php                            [CREATE]
  ShiftItemFruit.php                                   [CREATE]
  ShiftItemFruitEntry.php                              [CREATE]
  ShiftItemBrine.php                                   [CREATE]
  ShiftItemPackaging.php                               [CREATE]
  ShiftItemSemiFinishedProductMixture.php              [CREATE]
  ShiftItemSemiFinishedProductMixtureEntry.php         [CREATE]
  ShiftEmployee.php                                    [CREATE]
  GoodsOutProduct.php                                  [CREATE]
  GoodsOut.php                                         [MODIFY — add products()]

app/Http/Controllers/Settings/
  ProductionLineController.php                         [CREATE]
  RecipeController.php                                 [CREATE]
  RecipeArticleController.php                          [CREATE]
  RecipeProductController.php                          [CREATE]
  ProductController.php                                [CREATE]
  ProductWorkStepController.php                        [CREATE]

app/Http/Controllers/Orders/
  OrderController.php                                  [CREATE]

app/Http/Controllers/Shifts/
  ShiftItemController.php                              [CREATE]
  ShiftItemMixtureController.php                       [CREATE]
  ShiftItemFruitController.php                         [CREATE]
  ShiftItemBrineController.php                         [CREATE]
  ShiftItemPackagingController.php                     [CREATE]
  ShiftItemSemiFinishedProductMixtureController.php    [CREATE]
  ShiftEmployeeController.php                          [CREATE]

app/Http/Controllers/GoodsOut/
  GoodsOutProductController.php                        [CREATE]

app/Http/Resources/Settings/
  ProductionLineResource.php                           [CREATE]
  RecipeResource.php                                   [CREATE]
  RecipeArticleResource.php                            [CREATE]
  RecipeProductResource.php                            [CREATE]
  ProductResource.php                                  [CREATE]
  ProductWorkStepResource.php                          [CREATE]

app/Http/Resources/Orders/
  OrderResource.php                                    [CREATE]

app/Http/Resources/Shifts/
  ShiftTypeResource.php                                [CREATE]
  ShiftStateResource.php                               [CREATE]
  ShiftItemResource.php                                [CREATE]
  ShiftItemMixtureResource.php                         [CREATE]
  ShiftItemMixtureEntryResource.php                    [CREATE]
  ShiftItemFruitResource.php                           [CREATE]
  ShiftItemFruitEntryResource.php                      [CREATE]
  ShiftItemBrineResource.php                           [CREATE]
  ShiftItemPackagingResource.php                       [CREATE]
  ShiftItemSemiFinishedProductMixtureResource.php      [CREATE]
  ShiftItemSemiFinishedProductMixtureEntryResource.php [CREATE]
  ShiftEmployeeResource.php                            [CREATE]

app/Http/Resources/GoodsOut/
  GoodsOutProductResource.php                          [CREATE]
  GoodsOutResource.php                                 [MODIFY — add products key]

routes/
  settings.php   [MODIFY — add production-lines, recipes, products]
  orders.php     [CREATE]
  shifts.php     [CREATE]
  api.php        [MODIFY — include orders.php, shifts.php]
  goods-out.php  [MODIFY — add products sub-resource]

tests/Feature/
  Settings/ProductionSettingsTest.php  [CREATE]
  Orders/OrderTest.php                 [CREATE]
  Shifts/ShiftItemTest.php             [CREATE]
  Shifts/ShiftSubResourceTest.php      [CREATE]
  GoodsOut/GoodsOutProductTest.php     [CREATE]
```

---

## Task 1: Eloquent Models

**Files:** Create 20 model files; modify `GoodsOut`.

- [ ] **Step 1: Create all model files**

`app/Models/ProductionLine.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionLine extends Model
{
    protected $fillable = ['name'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'production_line_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'production_line_id');
    }
}
```

`app/Models/Recipe.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    protected $fillable = ['recipe_number', 'name', 'unit_type', 'comment'];

    public function recipeArticles(): HasMany
    {
        return $this->hasMany(RecipeArticle::class, 'recipe_id');
    }

    public function recipeProducts(): HasMany
    {
        return $this->hasMany(RecipeProduct::class, 'recipe_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'recipe_id');
    }
}
```

`app/Models/RecipeArticle.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeArticle extends Model
{
    protected $fillable = [
        'recipe_id', 'article_name_id', 'supplier_id',
        'usage_type', 'sort_number', 'planned_amount_units',
    ];

    protected $casts = ['planned_amount_units' => 'float'];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class, 'recipe_id');
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class, 'article_name_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
```

`app/Models/RecipeProduct.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeProduct extends Model
{
    protected $fillable = ['recipe_id', 'product_id', 'planned_amount_units'];

    protected $casts = ['planned_amount_units' => 'float'];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class, 'recipe_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
```

`app/Models/Product.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'product_number', 'name', 'recipe_id', 'production_line_id',
        'pallet_type_id', 'article_sub_type_id', 'mhd_days',
        'work_shift_capacity', 'weight_primary', 'price_per_kg_in_cent',
        'is_archived', 'photo_path', 'default_loss_mixture',
        'default_loss_fruits', 'default_loss_packaging',
    ];

    protected $casts = [
        'is_archived'           => 'boolean',
        'weight_primary'        => 'float',
        'default_loss_mixture'  => 'float',
        'default_loss_fruits'   => 'float',
        'default_loss_packaging'=> 'float',
    ];

    public function recipe(): BelongsTo
    {
        return $this->belongsTo(Recipe::class, 'recipe_id');
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class, 'production_line_id');
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class, 'pallet_type_id');
    }

    public function articleSubType(): BelongsTo
    {
        return $this->belongsTo(ArticleSubType::class, 'article_sub_type_id');
    }

    public function workSteps(): HasMany
    {
        return $this->hasMany(ProductWorkStep::class, 'product_id')->orderBy('sort_number');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'product_id');
    }
}
```

`app/Models/ProductWorkStep.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductWorkStep extends Model
{
    protected $fillable = ['product_id', 'work_step_id', 'sort_number'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function workStep(): BelongsTo
    {
        return $this->belongsTo(WorkStep::class, 'work_step_id');
    }
}
```

`app/Models/Order.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_number', 'product_id', 'production_line_id', 'pallet_type_id',
        'planned_quantity_units', 'planned_quantity_kg', 'completion_date',
        'confirmed', 'customer_order_number', 'current_order_state', 'sort_number',
    ];

    protected $casts = [
        'completion_date' => 'date',
        'confirmed'       => 'boolean',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class, 'production_line_id');
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class, 'pallet_type_id');
    }

    public function shiftItems(): HasMany
    {
        return $this->hasMany(ShiftItem::class, 'order_id');
    }
}
```

`app/Models/ShiftType.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftType extends Model
{
    protected $fillable = ['code', 'name', 'start_time', 'end_time', 'break_minutes'];

    public function shiftItems(): HasMany
    {
        return $this->hasMany(ShiftItem::class, 'shift_type_id');
    }
}
```

`app/Models/ShiftState.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftState extends Model
{
    protected $fillable = ['code', 'name'];

    public function shiftItems(): HasMany
    {
        return $this->hasMany(ShiftItem::class, 'shift_state_id');
    }
}
```

`app/Models/ShiftItem.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftItem extends Model
{
    protected $fillable = [
        'order_id', 'shift_type_id', 'shift_state_id', 'shift_date',
        'mhd', 'charge', 'amount', 'planned_quantity_units',
        'planned_quantity_kg', 'waste_mixture', 'waste_fruits',
        'gas', 'start_time', 'total_costs',
    ];

    protected $casts = [
        'shift_date'  => 'date',
        'mhd'         => 'date',
        'total_costs' => 'array',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function shiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class, 'shift_type_id');
    }

    public function shiftState(): BelongsTo
    {
        return $this->belongsTo(ShiftState::class, 'shift_state_id');
    }

    public function mixtures(): HasMany
    {
        return $this->hasMany(ShiftItemMixture::class, 'shift_item_id');
    }

    public function fruits(): HasMany
    {
        return $this->hasMany(ShiftItemFruit::class, 'shift_item_id');
    }

    public function brines(): HasMany
    {
        return $this->hasMany(ShiftItemBrine::class, 'shift_item_id');
    }

    public function packagings(): HasMany
    {
        return $this->hasMany(ShiftItemPackaging::class, 'shift_item_id');
    }

    public function employees(): HasMany
    {
        return $this->hasMany(ShiftEmployee::class, 'shift_item_id');
    }

    public function sfMixtures(): HasMany
    {
        return $this->hasMany(ShiftItemSemiFinishedProductMixture::class, 'shift_item_id');
    }
}
```

`app/Models/ShiftItemMixture.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftItemMixture extends Model
{
    protected $fillable = ['shift_item_id', 'user_id', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ShiftItemMixtureEntry::class, 'shift_item_mixture_id');
    }
}
```

`app/Models/ShiftItemMixtureEntry.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemMixtureEntry extends Model
{
    protected $fillable = [
        'shift_item_mixture_id', 'article_name_id', 'supplier_id',
        'planned_amount_per_mixture', 'is_auto_generated',
    ];

    protected $casts = [
        'planned_amount_per_mixture' => 'float',
        'is_auto_generated'          => 'boolean',
    ];

    public function mixture(): BelongsTo
    {
        return $this->belongsTo(ShiftItemMixture::class, 'shift_item_mixture_id');
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class, 'article_name_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
```

`app/Models/ShiftItemFruit.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftItemFruit extends Model
{
    protected $fillable = ['shift_item_id', 'user_id', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ShiftItemFruitEntry::class, 'shift_item_fruit_id');
    }
}
```

`app/Models/ShiftItemFruitEntry.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemFruitEntry extends Model
{
    protected $fillable = [
        'shift_item_fruit_id', 'article_name_id', 'supplier_id',
        'planned_amount_per_mixture',
    ];

    protected $casts = ['planned_amount_per_mixture' => 'float'];

    public function fruit(): BelongsTo
    {
        return $this->belongsTo(ShiftItemFruit::class, 'shift_item_fruit_id');
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class, 'article_name_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
```

`app/Models/ShiftItemBrine.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemBrine extends Model
{
    protected $fillable = ['shift_item_id', 'article_name_id', 'supplier_id', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class, 'article_name_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }
}
```

`app/Models/ShiftItemPackaging.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemPackaging extends Model
{
    protected $fillable = ['shift_item_id', 'article_name_id', 'supplier_id', 'article_id'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function articleName(): BelongsTo
    {
        return $this->belongsTo(ArticleName::class, 'article_name_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }
}
```

`app/Models/ShiftItemSemiFinishedProductMixture.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftItemSemiFinishedProductMixture extends Model
{
    protected $table = 'shift_item_semi_finished_product_mixtures';

    protected $fillable = ['shift_item_id', 'user_id', 'amount'];

    protected $casts = ['amount' => 'float'];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ShiftItemSemiFinishedProductMixtureEntry::class, 'shift_item_semi_finished_product_mixture_id');
    }
}
```

`app/Models/ShiftItemSemiFinishedProductMixtureEntry.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftItemSemiFinishedProductMixtureEntry extends Model
{
    protected $table = 'shift_item_semi_finished_product_mixture_entries';

    protected $fillable = [
        'shift_item_semi_finished_product_mixture_id',
        'product_id',
        'amount',
    ];

    protected $casts = ['amount' => 'float'];

    public function sfMixture(): BelongsTo
    {
        return $this->belongsTo(ShiftItemSemiFinishedProductMixture::class, 'shift_item_semi_finished_product_mixture_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
```

`app/Models/ShiftEmployee.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShiftEmployee extends Model
{
    protected $table = 'shift_employees';

    protected $fillable = [
        'shift_item_id', 'employee_id', 'work_step_id',
        'start_time', 'end_time', 'break_minutes',
    ];

    public function shiftItem(): BelongsTo
    {
        return $this->belongsTo(ShiftItem::class, 'shift_item_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function workStep(): BelongsTo
    {
        return $this->belongsTo(WorkStep::class, 'work_step_id');
    }
}
```

`app/Models/GoodsOutProduct.php`:
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class GoodsOutProduct extends Model
{
    protected $fillable = [
        'goods_out_id', 'saleable_type', 'saleable_id',
        'pallet_type_id', 'ordered_amount', 'units_per_pallet',
        'is_external', 'sequence_number',
    ];

    protected $casts = [
        'ordered_amount' => 'float',
        'is_external'    => 'boolean',
    ];

    public function goodsOut(): BelongsTo
    {
        return $this->belongsTo(GoodsOut::class, 'goods_out_id');
    }

    public function palletType(): BelongsTo
    {
        return $this->belongsTo(PalletType::class, 'pallet_type_id');
    }

    public function saleable(): MorphTo
    {
        return $this->morphTo();
    }
}
```

- [ ] **Step 2: Add `products()` relation to `GoodsOut` model**

In `app/Models/GoodsOut.php`, add to the imports:
```php
use Illuminate\Database\Eloquent\Relations\HasMany;
```
(it already imports `HasMany` — check first; if present, skip)

Add the relation method:
```php
public function products(): HasMany
{
    return $this->hasMany(GoodsOutProduct::class, 'goods_out_id');
}
```

- [ ] **Step 3: Run existing tests to confirm nothing broke**

```bash
php artisan test
```
Expected: 110 passed.

- [ ] **Step 4: Commit**

```bash
git add app/Models/
git commit -m "feat: add production domain Eloquent models"
```

---

## Task 2: Production Settings Endpoints

**Files:** 6 resources, 6 controllers, modify `routes/settings.php`, create `tests/Feature/Settings/ProductionSettingsTest.php`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Settings/ProductionSettingsTest.php`:

```php
<?php

namespace Tests\Feature\Settings;

use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\ProductWorkStep;
use App\Models\Recipe;
use App\Models\RecipeArticle;
use App\Models\RecipeProduct;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkStep;
use App\Models\WorkStepType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $recipeId;
    private int $lineId;
    private int $palletTypeId;
    private int $articleNameId;
    private int $supplierId;
    private int $workStepId;
    private int $productId;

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

            $line       = ProductionLine::create(['name' => 'Line A']);
            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);
            $recipe     = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Berry Mix', 'unit_type' => 'kg']);

            $base    = ArticleBaseType::create(['name' => 'Fruit']);
            $type    = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $artName = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $supplier = Supplier::create(['name' => 'Supplier A']);

            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);

            $product = Product::create([
                'product_number'    => 'P-001',
                'name'              => 'Strawberry Puree',
                'recipe_id'         => $recipe->id,
                'production_line_id'=> $line->id,
                'pallet_type_id'    => $palletType->id,
            ]);

            $this->lineId       = $line->id;
            $this->palletTypeId = $palletType->id;
            $this->recipeId     = $recipe->id;
            $this->articleNameId= $artName->id;
            $this->supplierId   = $supplier->id;
            $this->workStepId   = $workStep->id;
            $this->productId    = $product->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    // --- Production Lines ---

    public function test_can_create_production_line(): void
    {
        $this->asManager()->postJson('/api/settings/production-lines', ['name' => 'Line B'])
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Line B');
    }

    public function test_can_list_production_lines(): void
    {
        $this->asManager()->getJson('/api/settings/production-lines')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_production_line(): void
    {
        $this->asManager()->getJson("/api/settings/production-lines/{$this->lineId}")
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Line A');
    }

    public function test_can_update_production_line(): void
    {
        $this->asManager()->putJson("/api/settings/production-lines/{$this->lineId}", ['name' => 'Line Updated'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Line Updated');
    }

    public function test_can_delete_production_line(): void
    {
        $this->tenant->run(fn () => ProductionLine::create(['name' => 'Temp']));
        $id = $this->tenant->run(fn () => ProductionLine::where('name', 'Temp')->value('id'));

        $this->asManager()->deleteJson("/api/settings/production-lines/{$id}")
            ->assertStatus(204);
    }

    // --- Recipes ---

    public function test_can_create_recipe(): void
    {
        $this->asManager()->postJson('/api/settings/recipes', [
            'recipe_number' => 'R-002',
            'name'          => 'Brine Mix',
            'unit_type'     => 'kg',
        ])->assertStatus(201)
          ->assertJsonPath('data.recipe_number', 'R-002');
    }

    public function test_can_show_recipe_with_articles_and_products(): void
    {
        $this->tenant->run(function () {
            RecipeArticle::create([
                'recipe_id'          => $this->recipeId,
                'article_name_id'    => $this->articleNameId,
                'supplier_id'        => $this->supplierId,
                'usage_type'         => 'mixture',
                'sort_number'        => 1,
                'planned_amount_units'=> 10,
            ]);
        });

        $this->asManager()->getJson("/api/settings/recipes/{$this->recipeId}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['recipe_articles', 'recipe_products']]);
    }

    public function test_can_add_recipe_article(): void
    {
        $this->asManager()->postJson("/api/settings/recipes/{$this->recipeId}/articles", [
            'article_name_id'     => $this->articleNameId,
            'supplier_id'         => $this->supplierId,
            'usage_type'          => 'mixture',
            'sort_number'         => 1,
            'planned_amount_units'=> 5.5,
        ])->assertStatus(201)
          ->assertJsonPath('data.usage_type', 'mixture');
    }

    public function test_can_remove_recipe_article(): void
    {
        $articleId = $this->tenant->run(fn () => RecipeArticle::create([
            'recipe_id'          => $this->recipeId,
            'article_name_id'    => $this->articleNameId,
            'usage_type'         => 'brine',
            'sort_number'        => 2,
            'planned_amount_units'=> 2,
        ])->id);

        $this->asManager()->deleteJson("/api/settings/recipes/{$this->recipeId}/articles/{$articleId}")
            ->assertStatus(204);
    }

    public function test_can_add_recipe_product(): void
    {
        $this->asManager()->postJson("/api/settings/recipes/{$this->recipeId}/products", [
            'product_id'          => $this->productId,
            'planned_amount_units'=> 3.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.product_id', $this->productId);
    }

    public function test_can_remove_recipe_product(): void
    {
        $rpId = $this->tenant->run(fn () => RecipeProduct::create([
            'recipe_id'           => $this->recipeId,
            'product_id'          => $this->productId,
            'planned_amount_units'=> 1,
        ])->id);

        $this->asManager()->deleteJson("/api/settings/recipes/{$this->recipeId}/products/{$rpId}")
            ->assertStatus(204);
    }

    // --- Products ---

    public function test_can_create_product(): void
    {
        $this->asManager()->postJson('/api/settings/products', [
            'product_number'     => 'P-NEW',
            'name'               => 'New Product',
            'recipe_id'          => $this->recipeId,
            'production_line_id' => $this->lineId,
            'pallet_type_id'     => $this->palletTypeId,
            'mhd_days'           => 30,
            'work_shift_capacity'=> 200,
            'weight_primary'     => 1.5,
            'price_per_kg_in_cent'=> 250,
            'is_archived'        => false,
            'default_loss_mixture'=> 1.5,
            'default_loss_fruits' => 2.0,
            'default_loss_packaging'=> 0.5,
        ])->assertStatus(201)
          ->assertJsonPath('data.product_number', 'P-NEW');
    }

    public function test_can_add_product_work_step(): void
    {
        $this->asManager()->postJson("/api/settings/products/{$this->productId}/work-steps", [
            'work_step_id' => $this->workStepId,
            'sort_number'  => 1,
        ])->assertStatus(201)
          ->assertJsonPath('data.work_step_id', $this->workStepId);
    }

    public function test_can_remove_product_work_step(): void
    {
        $pwsId = $this->tenant->run(fn () => ProductWorkStep::create([
            'product_id'  => $this->productId,
            'work_step_id'=> $this->workStepId,
            'sort_number' => 1,
        ])->id);

        $this->asManager()->deleteJson("/api/settings/products/{$this->productId}/work-steps/{$pwsId}")
            ->assertStatus(204);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**

```bash
php artisan test tests/Feature/Settings/ProductionSettingsTest.php
```
Expected: FAIL — routes/controllers not yet defined.

- [ ] **Step 3: Create resources**

`app/Http/Resources/Settings/ProductionLineResource.php`:
```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductionLineResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'   => $this->id,
            'name' => $this->name,
        ];
    }
}
```

`app/Http/Resources/Settings/RecipeArticleResource.php`:
```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class RecipeArticleResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                   => $this->id,
            'recipe_id'            => $this->recipe_id,
            'article_name_id'      => $this->article_name_id,
            'supplier_id'          => $this->supplier_id,
            'usage_type'           => $this->usage_type,
            'sort_number'          => $this->sort_number,
            'planned_amount_units' => $this->planned_amount_units,
            'article_name'         => ArticleNameResource::make($this->whenLoaded('articleName')),
            'supplier'             => SupplierResource::make($this->whenLoaded('supplier')),
        ];
    }
}
```

`app/Http/Resources/Settings/RecipeProductResource.php`:
```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class RecipeProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                   => $this->id,
            'recipe_id'            => $this->recipe_id,
            'product_id'           => $this->product_id,
            'planned_amount_units' => $this->planned_amount_units,
            'product'              => ProductResource::make($this->whenLoaded('product')),
        ];
    }
}
```

`app/Http/Resources/Settings/RecipeResource.php`:
```php
<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\RecipeArticleResource;
use App\Http\Resources\Settings\RecipeProductResource;
use Illuminate\Http\Resources\Json\JsonResource;

class RecipeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'recipe_number'   => $this->recipe_number,
            'name'            => $this->name,
            'unit_type'       => $this->unit_type,
            'comment'         => $this->comment,
            'recipe_articles' => RecipeArticleResource::collection($this->whenLoaded('recipeArticles')),
            'recipe_products' => RecipeProductResource::collection($this->whenLoaded('recipeProducts')),
        ];
    }
}
```

`app/Http/Resources/Settings/ProductWorkStepResource.php`:
```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class ProductWorkStepResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'           => $this->id,
            'product_id'   => $this->product_id,
            'work_step_id' => $this->work_step_id,
            'sort_number'  => $this->sort_number,
            'work_step'    => WorkStepResource::make($this->whenLoaded('workStep')),
        ];
    }
}
```

`app/Http/Resources/Settings/ProductResource.php`:
```php
<?php

namespace App\Http\Resources\Settings;

use App\Http\Resources\Settings\ProductWorkStepResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                     => $this->id,
            'product_number'         => $this->product_number,
            'name'                   => $this->name,
            'recipe_id'              => $this->recipe_id,
            'production_line_id'     => $this->production_line_id,
            'pallet_type_id'         => $this->pallet_type_id,
            'article_sub_type_id'    => $this->article_sub_type_id,
            'mhd_days'               => $this->mhd_days,
            'work_shift_capacity'    => $this->work_shift_capacity,
            'weight_primary'         => $this->weight_primary,
            'price_per_kg_in_cent'   => $this->price_per_kg_in_cent,
            'is_archived'            => $this->is_archived,
            'default_loss_mixture'   => $this->default_loss_mixture,
            'default_loss_fruits'    => $this->default_loss_fruits,
            'default_loss_packaging' => $this->default_loss_packaging,
            'recipe'                 => RecipeResource::make($this->whenLoaded('recipe')),
            'production_line'        => ProductionLineResource::make($this->whenLoaded('productionLine')),
            'pallet_type'            => PalletTypeResource::make($this->whenLoaded('palletType')),
            'work_steps'             => ProductWorkStepResource::collection($this->whenLoaded('workSteps')),
        ];
    }
}
```

- [ ] **Step 4: Create controllers**

`app/Http/Controllers/Settings/ProductionLineController.php`:
```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ProductionLineResource;
use App\Models\ProductionLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductionLineController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ProductionLineResource::collection(ProductionLine::paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $line = ProductionLine::create($validated);
        return response()->json(['data' => new ProductionLineResource($line)], 201);
    }

    public function show(ProductionLine $productionLine): JsonResponse
    {
        return response()->json(['data' => new ProductionLineResource($productionLine)]);
    }

    public function update(Request $request, ProductionLine $productionLine): JsonResponse
    {
        $validated = $request->validate(['name' => 'required|string|max:255']);
        $productionLine->update($validated);
        return response()->json(['data' => new ProductionLineResource($productionLine)]);
    }

    public function destroy(ProductionLine $productionLine): JsonResponse
    {
        $productionLine->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Settings/RecipeController.php`:
```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\RecipeResource;
use App\Models\Recipe;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class RecipeController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return RecipeResource::collection(Recipe::paginate(25));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'recipe_number' => 'required|string|max:100|unique:recipes,recipe_number',
            'name'          => 'required|string|max:255',
            'unit_type'     => 'required|string|max:20',
            'comment'       => 'nullable|string',
        ]);
        $recipe = Recipe::create($validated);
        return response()->json(['data' => new RecipeResource($recipe->load(['recipeArticles', 'recipeProducts']))], 201);
    }

    public function show(Recipe $recipe): JsonResponse
    {
        return response()->json(['data' => new RecipeResource($recipe->load(['recipeArticles', 'recipeProducts']))]);
    }

    public function update(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'recipe_number' => ['required', 'string', 'max:100', Rule::unique('recipes', 'recipe_number')->ignore($recipe->id)],
            'name'          => 'required|string|max:255',
            'unit_type'     => 'required|string|max:20',
            'comment'       => 'nullable|string',
        ]);
        $recipe->update($validated);
        return response()->json(['data' => new RecipeResource($recipe->load(['recipeArticles', 'recipeProducts']))]);
    }

    public function destroy(Recipe $recipe): JsonResponse
    {
        $recipe->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Settings/RecipeArticleController.php`:
```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\RecipeArticleResource;
use App\Models\Recipe;
use App\Models\RecipeArticle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RecipeArticleController extends Controller
{
    public function store(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'article_name_id'     => 'required|integer|exists:article_names,id',
            'supplier_id'         => 'nullable|integer|exists:suppliers,id',
            'usage_type'          => ['required', 'string', Rule::in(['mixture', 'fruit', 'brine'])],
            'sort_number'         => 'required|integer|min:0',
            'planned_amount_units'=> 'required|numeric|min:0',
        ]);
        $validated['recipe_id'] = $recipe->id;
        $recipeArticle = RecipeArticle::create($validated);
        return response()->json(['data' => new RecipeArticleResource($recipeArticle)], 201);
    }

    public function destroy(Recipe $recipe, RecipeArticle $recipeArticle): JsonResponse
    {
        abort_if($recipeArticle->recipe_id !== $recipe->id, 404);
        $recipeArticle->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Settings/RecipeProductController.php`:
```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\RecipeProductResource;
use App\Models\Recipe;
use App\Models\RecipeProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecipeProductController extends Controller
{
    public function store(Request $request, Recipe $recipe): JsonResponse
    {
        $validated = $request->validate([
            'product_id'          => 'required|integer|exists:products,id',
            'planned_amount_units'=> 'required|numeric|min:0',
        ]);
        $validated['recipe_id'] = $recipe->id;
        $recipeProduct = RecipeProduct::create($validated);
        return response()->json(['data' => new RecipeProductResource($recipeProduct)], 201);
    }

    public function destroy(Recipe $recipe, RecipeProduct $recipeProduct): JsonResponse
    {
        abort_if($recipeProduct->recipe_id !== $recipe->id, 404);
        $recipeProduct->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Settings/ProductController.php`:
```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private function loadedProduct(Product $product): Product
    {
        return $product->load(['recipe', 'productionLine', 'palletType', 'workSteps.workStep']);
    }

    public function index(): AnonymousResourceCollection
    {
        return ProductResource::collection(
            Product::with(['recipe', 'productionLine'])->paginate(25)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_number'        => 'required|string|max:100|unique:products,product_number',
            'name'                  => 'required|string|max:255',
            'recipe_id'             => 'nullable|integer|exists:recipes,id',
            'production_line_id'    => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'        => 'nullable|integer|exists:pallet_types,id',
            'article_sub_type_id'   => 'nullable|integer|exists:article_sub_types,id',
            'mhd_days'              => 'nullable|integer|min:0',
            'work_shift_capacity'   => 'nullable|integer|min:0',
            'weight_primary'        => 'nullable|numeric|min:0',
            'price_per_kg_in_cent'  => 'nullable|integer|min:0',
            'is_archived'           => 'nullable|boolean',
            'default_loss_mixture'  => 'nullable|numeric|min:0',
            'default_loss_fruits'   => 'nullable|numeric|min:0',
            'default_loss_packaging'=> 'nullable|numeric|min:0',
        ]);
        $product = Product::create($validated);
        return response()->json(['data' => new ProductResource($this->loadedProduct($product))], 201);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json(['data' => new ProductResource($this->loadedProduct($product))]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'product_number'        => ['required', 'string', 'max:100', Rule::unique('products', 'product_number')->ignore($product->id)],
            'name'                  => 'required|string|max:255',
            'recipe_id'             => 'nullable|integer|exists:recipes,id',
            'production_line_id'    => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'        => 'nullable|integer|exists:pallet_types,id',
            'article_sub_type_id'   => 'nullable|integer|exists:article_sub_types,id',
            'mhd_days'              => 'nullable|integer|min:0',
            'work_shift_capacity'   => 'nullable|integer|min:0',
            'weight_primary'        => 'nullable|numeric|min:0',
            'price_per_kg_in_cent'  => 'nullable|integer|min:0',
            'is_archived'           => 'nullable|boolean',
            'default_loss_mixture'  => 'nullable|numeric|min:0',
            'default_loss_fruits'   => 'nullable|numeric|min:0',
            'default_loss_packaging'=> 'nullable|numeric|min:0',
        ]);
        $product->update($validated);
        return response()->json(['data' => new ProductResource($this->loadedProduct($product))]);
    }

    public function destroy(Product $product): JsonResponse
    {
        if ($product->orders()->exists()) {
            return response()->json(['message' => 'Cannot delete a product that is referenced by orders.'], 422);
        }
        $product->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Settings/ProductWorkStepController.php`:
```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\ProductWorkStepResource;
use App\Models\Product;
use App\Models\ProductWorkStep;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductWorkStepController extends Controller
{
    public function store(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'work_step_id' => 'required|integer|exists:work_steps,id',
            'sort_number'  => 'required|integer|min:0',
        ]);
        $validated['product_id'] = $product->id;
        $pws = ProductWorkStep::create($validated);
        return response()->json(['data' => new ProductWorkStepResource($pws->load('workStep'))], 201);
    }

    public function destroy(Product $product, ProductWorkStep $productWorkStep): JsonResponse
    {
        abort_if($productWorkStep->product_id !== $product->id, 404);
        $productWorkStep->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] **Step 5: Add production settings routes to `routes/settings.php`**

Add at the top, with the other `use` imports:
```php
use App\Http\Controllers\Settings\ProductionLineController;
use App\Http\Controllers\Settings\ProductController;
use App\Http\Controllers\Settings\ProductWorkStepController;
use App\Http\Controllers\Settings\RecipeController;
use App\Http\Controllers\Settings\RecipeArticleController;
use App\Http\Controllers\Settings\RecipeProductController;
```

Add inside the existing middleware group, after the `ht-sender-names` route:
```php
    Route::apiResource('production-lines', ProductionLineController::class);
    Route::apiResource('recipes', RecipeController::class);
    Route::post('recipes/{recipe}/articles',              [RecipeArticleController::class, 'store']);
    Route::delete('recipes/{recipe}/articles/{recipeArticle}', [RecipeArticleController::class, 'destroy']);
    Route::post('recipes/{recipe}/products',              [RecipeProductController::class, 'store']);
    Route::delete('recipes/{recipe}/products/{recipeProduct}', [RecipeProductController::class, 'destroy']);
    Route::apiResource('products', ProductController::class);
    Route::post('products/{product}/work-steps',                    [ProductWorkStepController::class, 'store']);
    Route::delete('products/{product}/work-steps/{productWorkStep}', [ProductWorkStepController::class, 'destroy']);
```

- [ ] **Step 6: Run the test**

```bash
php artisan test tests/Feature/Settings/ProductionSettingsTest.php
```
Expected: 14 passed.

- [ ] **Step 7: Run full suite**

```bash
php artisan test
```
Expected: 124 passed.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Controllers/Settings/ app/Http/Resources/Settings/ routes/settings.php tests/Feature/Settings/ProductionSettingsTest.php
git commit -m "feat: production settings endpoints (production-lines, recipes, products)"
```

---

## Task 3: Orders Module

**Files:** `OrderResource`, `OrderController`, `routes/orders.php`, modify `routes/api.php`, `tests/Feature/Orders/OrderTest.php`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Orders/OrderTest.php`:
```php
<?php

namespace Tests\Feature\Orders;

use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $productId;
    private int $lineId;
    private int $palletTypeId;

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

            $recipe     = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Berry Mix', 'unit_type' => 'kg']);
            $line       = ProductionLine::create(['name' => 'Line A']);
            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);
            $product    = Product::create(['product_number' => 'P-001', 'name' => 'Berry Puree', 'recipe_id' => $recipe->id]);

            ShiftType::firstOrCreate(['code' => 'early'], ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90]);
            ShiftState::firstOrCreate(['code' => 'scheduled'],  ['name' => 'Scheduled']);
            ShiftState::firstOrCreate(['code' => 'production'], ['name' => 'In Production']);
            ShiftState::firstOrCreate(['code' => 'completed'],  ['name' => 'Completed']);

            $this->productId    = $product->id;
            $this->lineId       = $line->id;
            $this->palletTypeId = $palletType->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function makeOrder(array $overrides = []): int
    {
        return $this->tenant->run(fn () => Order::create(array_merge([
            'order_number' => 'ORD-' . uniqid(),
            'product_id'   => $this->productId,
            'sort_number'  => 0,
        ], $overrides))->id);
    }

    public function test_can_create_order(): void
    {
        $this->asManager()->postJson('/api/orders', [
            'order_number'          => 'ORD-001',
            'product_id'            => $this->productId,
            'production_line_id'    => $this->lineId,
            'pallet_type_id'        => $this->palletTypeId,
            'planned_quantity_units'=> 500,
            'planned_quantity_kg'   => 750.0,
            'completion_date'       => '2026-05-10',
            'customer_order_number' => 'CUST-001',
            'sort_number'           => 1,
        ])->assertStatus(201)
          ->assertJsonPath('data.order_number', 'ORD-001')
          ->assertJsonPath('data.confirmed', false)
          ->assertJsonPath('data.current_order_state', 1);
    }

    public function test_can_list_orders(): void
    {
        $this->makeOrder();

        $this->asManager()->getJson('/api/orders')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_order_with_relations(): void
    {
        $id = $this->makeOrder();

        $this->asManager()->getJson("/api/orders/{$id}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'product', 'shift_items']]);
    }

    public function test_can_update_order(): void
    {
        $id = $this->makeOrder(['order_number' => 'ORD-UPD', 'sort_number' => 0]);

        $this->asManager()->patchJson("/api/orders/{$id}", [
            'order_number'          => 'ORD-UPD',
            'production_line_id'    => $this->lineId,
            'planned_quantity_units'=> 100,
            'planned_quantity_kg'   => 150.0,
            'sort_number'           => 2,
        ])->assertStatus(200)
          ->assertJsonPath('data.sort_number', 2);
    }

    public function test_can_delete_order_without_shifts(): void
    {
        $id = $this->makeOrder();

        $this->asManager()->deleteJson("/api/orders/{$id}")
            ->assertStatus(204);
    }

    public function test_cannot_delete_order_with_shifts(): void
    {
        $id = $this->makeOrder(['order_number' => 'ORD-SHIFTS']);

        $this->tenant->run(function () use ($id) {
            $shiftType  = ShiftType::where('code', 'early')->first();
            $shiftState = ShiftState::where('code', 'scheduled')->first();
            ShiftItem::create([
                'order_id'      => $id,
                'shift_type_id' => $shiftType->id,
                'shift_state_id'=> $shiftState->id,
                'shift_date'    => '2026-05-01',
            ]);
        });

        $this->asManager()->deleteJson("/api/orders/{$id}")
            ->assertStatus(422);
    }

    public function test_can_toggle_confirm_order(): void
    {
        $id = $this->makeOrder();

        $this->asManager()->postJson("/api/orders/{$id}/confirm")
            ->assertStatus(200)
            ->assertJsonPath('data.confirmed', true);

        $this->asManager()->postJson("/api/orders/{$id}/confirm")
            ->assertStatus(200)
            ->assertJsonPath('data.confirmed', false);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**

```bash
php artisan test tests/Feature/Orders/OrderTest.php
```
Expected: FAIL.

- [ ] **Step 3: Create `OrderResource`**

Create `app/Http/Resources/Orders/OrderResource.php`:
```php
<?php

namespace App\Http\Resources\Orders;

use App\Http\Resources\Settings\PalletTypeResource;
use App\Http\Resources\Settings\ProductionLineResource;
use App\Http\Resources\Settings\ProductResource;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                     => $this->id,
            'order_number'           => $this->order_number,
            'product_id'             => $this->product_id,
            'production_line_id'     => $this->production_line_id,
            'pallet_type_id'         => $this->pallet_type_id,
            'planned_quantity_units' => $this->planned_quantity_units,
            'planned_quantity_kg'    => $this->planned_quantity_kg,
            'completion_date'        => $this->completion_date?->toDateString(),
            'confirmed'              => $this->confirmed,
            'customer_order_number'  => $this->customer_order_number,
            'current_order_state'    => $this->current_order_state,
            'sort_number'            => $this->sort_number,
            'product'                => ProductResource::make($this->whenLoaded('product')),
            'production_line'        => ProductionLineResource::make($this->whenLoaded('productionLine')),
            'pallet_type'            => PalletTypeResource::make($this->whenLoaded('palletType')),
            'shift_items'            => $this->whenLoaded('shiftItems', fn () => $this->shiftItems->map(fn ($s) => ['id' => $s->id])),
        ];
    }
}
```

- [ ] **Step 4: Create `OrderController`**

Create `app/Http/Controllers/Orders/OrderController.php`:
```php
<?php

namespace App\Http\Controllers\Orders;

use App\Http\Controllers\Controller;
use App\Http\Resources\Orders\OrderResource;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    private function loadedOrder(Order $order): Order
    {
        return $order->load(['product', 'productionLine', 'palletType', 'shiftItems']);
    }

    public function index(): AnonymousResourceCollection
    {
        return OrderResource::collection(
            Order::with(['product', 'productionLine'])->orderBy('sort_number')->paginate(25)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_number'          => 'required|string|max:100|unique:orders,order_number',
            'product_id'            => 'required|integer|exists:products,id',
            'production_line_id'    => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'        => 'nullable|integer|exists:pallet_types,id',
            'planned_quantity_units'=> 'nullable|integer|min:0',
            'planned_quantity_kg'   => 'nullable|numeric|min:0',
            'completion_date'       => 'nullable|date',
            'customer_order_number' => 'nullable|string|max:255',
            'sort_number'           => 'nullable|integer|min:0',
        ]);

        $order = Order::create($validated);
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))], 201);
    }

    public function show(Order $order): JsonResponse
    {
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))]);
    }

    public function update(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'order_number'          => ['required', 'string', 'max:100', Rule::unique('orders', 'order_number')->ignore($order->id)],
            'production_line_id'    => 'nullable|integer|exists:production_lines,id',
            'pallet_type_id'        => 'nullable|integer|exists:pallet_types,id',
            'planned_quantity_units'=> 'nullable|integer|min:0',
            'planned_quantity_kg'   => 'nullable|numeric|min:0',
            'completion_date'       => 'nullable|date',
            'customer_order_number' => 'nullable|string|max:255',
            'sort_number'           => 'nullable|integer|min:0',
        ]);

        $order->update($validated);
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))]);
    }

    public function destroy(Order $order): JsonResponse
    {
        if ($order->shiftItems()->exists()) {
            return response()->json(['message' => 'Cannot delete an order that has shifts.'], 422);
        }
        $order->delete();
        return response()->json(null, 204);
    }

    public function confirm(Order $order): JsonResponse
    {
        $order->update(['confirmed' => !$order->confirmed]);
        return response()->json(['data' => new OrderResource($this->loadedOrder($order))]);
    }
}
```

- [ ] **Step 5: Create `routes/orders.php`**

```php
<?php

use App\Http\Controllers\Orders\OrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('orders')->group(function () {
    Route::get('/',                  [OrderController::class, 'index']);
    Route::post('/',                 [OrderController::class, 'store']);
    Route::get('/{order}',           [OrderController::class, 'show']);
    Route::patch('/{order}',         [OrderController::class, 'update']);
    Route::delete('/{order}',        [OrderController::class, 'destroy']);
    Route::post('/{order}/confirm',  [OrderController::class, 'confirm']);
});
```

- [ ] **Step 6: Register `routes/orders.php` in `routes/api.php`**

Add after the existing `goods-out` include:
```php
    Route::group([], base_path('routes/orders.php'));
```

- [ ] **Step 7: Run the test**

```bash
php artisan test tests/Feature/Orders/OrderTest.php
```
Expected: 7 passed.

- [ ] **Step 8: Run full suite**

```bash
php artisan test
```
Expected: 131 passed.

- [ ] **Step 9: Commit**

```bash
git add app/Http/Resources/Orders/ app/Http/Controllers/Orders/ routes/orders.php routes/api.php tests/Feature/Orders/
git commit -m "feat: orders module with CRUD and confirm toggle"
```

---

## Task 4: Shifts Core

**Files:** `ShiftTypeResource`, `ShiftStateResource`, `ShiftItemResource`, `ShiftItemController`, create `routes/shifts.php` (core routes only), modify `routes/api.php`, create `tests/Feature/Shifts/ShiftItemTest.php`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Shifts/ShiftItemTest.php`:
```php
<?php

namespace Tests\Feature\Shifts;

use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftItemTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $orderId;
    private int $shiftTypeId;
    private int $scheduledStateId;
    private int $productionStateId;
    private int $proveStateId;
    private int $completedStateId;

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

            $recipe  = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Mix', 'unit_type' => 'kg']);
            $product = Product::create(['product_number' => 'P-001', 'name' => 'Berry', 'recipe_id' => $recipe->id]);
            $order   = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id]);

            $shiftType       = ShiftType::firstOrCreate(['code' => 'early'],      ['name' => 'Early',        'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90]);
            $scheduledState  = ShiftState::firstOrCreate(['code' => 'scheduled'], ['name' => 'Scheduled']);
            $productionState = ShiftState::firstOrCreate(['code' => 'production'],['name' => 'In Production']);
            $proveState      = ShiftState::firstOrCreate(['code' => 'prove'],     ['name' => 'Prove']);
            $completedState  = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

            $this->orderId          = $order->id;
            $this->shiftTypeId      = $shiftType->id;
            $this->scheduledStateId = $scheduledState->id;
            $this->productionStateId= $productionState->id;
            $this->proveStateId     = $proveState->id;
            $this->completedStateId = $completedState->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    private function makeShift(array $overrides = []): int
    {
        return $this->tenant->run(fn () => ShiftItem::create(array_merge([
            'order_id'       => $this->orderId,
            'shift_type_id'  => $this->shiftTypeId,
            'shift_state_id' => $this->scheduledStateId,
            'shift_date'     => '2026-05-01',
        ], $overrides))->id);
    }

    public function test_can_create_shift_with_scheduled_state(): void
    {
        $this->asManager()->postJson('/api/shifts', [
            'order_id'              => $this->orderId,
            'shift_type_id'         => $this->shiftTypeId,
            'shift_date'            => '2026-05-01',
            'planned_quantity_units'=> 100,
            'planned_quantity_kg'   => 150.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.shift_state.code', 'scheduled');
    }

    public function test_can_list_shifts(): void
    {
        $this->makeShift();

        $this->asManager()->getJson('/api/shifts')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links']);
    }

    public function test_can_show_shift(): void
    {
        $id = $this->makeShift();

        $this->asManager()->getJson("/api/shifts/{$id}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['id', 'order', 'shift_type', 'shift_state']]);
    }

    public function test_can_update_shift(): void
    {
        $id = $this->makeShift();

        $this->asManager()->patchJson("/api/shifts/{$id}", [
            'shift_date' => '2026-05-02',
            'charge'     => 'CH-001',
            'amount'     => 120.5,
            'waste_mixture' => 2.0,
        ])->assertStatus(200)
          ->assertJsonPath('data.charge', 'CH-001');
    }

    public function test_can_delete_shift(): void
    {
        $id = $this->makeShift();

        $this->asManager()->deleteJson("/api/shifts/{$id}")
            ->assertStatus(204);
    }

    public function test_advance_scheduled_to_production(): void
    {
        $id = $this->makeShift();

        $this->asManager()->postJson("/api/shifts/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.shift_state.code', 'production');
    }

    public function test_advance_production_to_prove(): void
    {
        $id = $this->makeShift(['shift_state_id' => $this->productionStateId]);

        $this->asManager()->postJson("/api/shifts/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.shift_state.code', 'prove');
    }

    public function test_advance_prove_to_completed(): void
    {
        $id = $this->makeShift(['shift_state_id' => $this->proveStateId]);

        $this->asManager()->postJson("/api/shifts/{$id}/advance")
            ->assertStatus(200)
            ->assertJsonPath('data.shift_state.code', 'completed');
    }

    public function test_advance_to_production_sets_order_state_to_2(): void
    {
        $id = $this->makeShift();

        $this->asManager()->postJson("/api/shifts/{$id}/advance");

        $orderState = $this->tenant->run(fn () => Order::find($this->orderId)->current_order_state);
        $this->assertEquals(2, $orderState);
    }

    public function test_all_shifts_completed_sets_order_state_to_3(): void
    {
        $id = $this->makeShift(['shift_state_id' => $this->proveStateId]);

        $this->asManager()->postJson("/api/shifts/{$id}/advance");

        $orderState = $this->tenant->run(fn () => Order::find($this->orderId)->current_order_state);
        $this->assertEquals(3, $orderState);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**

```bash
php artisan test tests/Feature/Shifts/ShiftItemTest.php
```
Expected: FAIL.

- [ ] **Step 3: Create resources**

`app/Http/Resources/Shifts/ShiftTypeResource.php`:
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftTypeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'code'          => $this->code,
            'name'          => $this->name,
            'start_time'    => $this->start_time,
            'end_time'      => $this->end_time,
            'break_minutes' => $this->break_minutes,
        ];
    }
}
```

`app/Http/Resources/Shifts/ShiftStateResource.php`:
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftStateResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'   => $this->id,
            'code' => $this->code,
            'name' => $this->name,
        ];
    }
}
```

`app/Http/Resources/Shifts/ShiftItemResource.php`:
```php
<?php

namespace App\Http\Resources\Shifts;

use App\Http\Resources\Orders\OrderResource;
use App\Http\Resources\Shifts\ShiftItemBrineResource;
use App\Http\Resources\Shifts\ShiftItemFruitResource;
use App\Http\Resources\Shifts\ShiftItemMixtureResource;
use App\Http\Resources\Shifts\ShiftItemPackagingResource;
use App\Http\Resources\Shifts\ShiftItemSemiFinishedProductMixtureResource;
use App\Http\Resources\Shifts\ShiftEmployeeResource;
use App\Http\Resources\Shifts\ShiftStateResource;
use App\Http\Resources\Shifts\ShiftTypeResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                     => $this->id,
            'order_id'               => $this->order_id,
            'shift_type_id'          => $this->shift_type_id,
            'shift_state_id'         => $this->shift_state_id,
            'shift_date'             => $this->shift_date?->toDateString(),
            'mhd'                    => $this->mhd?->toDateString(),
            'charge'                 => $this->charge,
            'amount'                 => $this->amount,
            'planned_quantity_units' => $this->planned_quantity_units,
            'planned_quantity_kg'    => $this->planned_quantity_kg,
            'waste_mixture'          => $this->waste_mixture,
            'waste_fruits'           => $this->waste_fruits,
            'gas'                    => $this->gas,
            'start_time'             => $this->start_time,
            'order'                  => OrderResource::make($this->whenLoaded('order')),
            'shift_type'             => ShiftTypeResource::make($this->whenLoaded('shiftType')),
            'shift_state'            => ShiftStateResource::make($this->whenLoaded('shiftState')),
            'mixtures'               => ShiftItemMixtureResource::collection($this->whenLoaded('mixtures')),
            'fruits'                 => ShiftItemFruitResource::collection($this->whenLoaded('fruits')),
            'brines'                 => ShiftItemBrineResource::collection($this->whenLoaded('brines')),
            'packagings'             => ShiftItemPackagingResource::collection($this->whenLoaded('packagings')),
            'employees'              => ShiftEmployeeResource::collection($this->whenLoaded('employees')),
            'sf_mixtures'            => ShiftItemSemiFinishedProductMixtureResource::collection($this->whenLoaded('sfMixtures')),
        ];
    }
}
```

Note: The sub-resource resource classes referenced in `ShiftItemResource` do not exist yet — they are created in Task 5. The `whenLoaded` calls will simply return `[]` until those classes exist. Create stub files for the missing resource classes so the application can resolve them now:

`app/Http/Resources/Shifts/ShiftItemMixtureResource.php` (stub — full version in Task 5):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemMixtureResource extends JsonResource
{
    public function toArray($request): array { return ['id' => $this->id]; }
}
```

`app/Http/Resources/Shifts/ShiftItemFruitResource.php` (stub):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemFruitResource extends JsonResource
{
    public function toArray($request): array { return ['id' => $this->id]; }
}
```

`app/Http/Resources/Shifts/ShiftItemBrineResource.php` (stub):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemBrineResource extends JsonResource
{
    public function toArray($request): array { return ['id' => $this->id]; }
}
```

`app/Http/Resources/Shifts/ShiftItemPackagingResource.php` (stub):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemPackagingResource extends JsonResource
{
    public function toArray($request): array { return ['id' => $this->id]; }
}
```

`app/Http/Resources/Shifts/ShiftItemSemiFinishedProductMixtureResource.php` (stub):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemSemiFinishedProductMixtureResource extends JsonResource
{
    public function toArray($request): array { return ['id' => $this->id]; }
}
```

`app/Http/Resources/Shifts/ShiftEmployeeResource.php` (stub):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftEmployeeResource extends JsonResource
{
    public function toArray($request): array { return ['id' => $this->id]; }
}
```

- [ ] **Step 4: Create `ShiftItemController`**

Create `app/Http/Controllers/Shifts/ShiftItemController.php`:
```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemResource;
use App\Models\Order;
use App\Models\ShiftItem;
use App\Models\ShiftState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ShiftItemController extends Controller
{
    private function loadedShiftItem(ShiftItem $shiftItem): ShiftItem
    {
        return $shiftItem->load([
            'order', 'shiftType', 'shiftState',
            'mixtures.entries', 'fruits.entries',
            'brines', 'packagings', 'employees', 'sfMixtures.entries',
        ]);
    }

    public function index(): AnonymousResourceCollection
    {
        return ShiftItemResource::collection(
            ShiftItem::with(['order', 'shiftType', 'shiftState'])->latest()->paginate(25)
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'order_id'              => 'required|integer|exists:orders,id',
            'shift_type_id'         => 'required|integer|exists:shift_types,id',
            'shift_date'            => 'required|date',
            'charge'                => 'nullable|string|max:100',
            'planned_quantity_units'=> 'nullable|integer|min:0',
            'planned_quantity_kg'   => 'nullable|numeric|min:0',
        ]);

        $scheduledState = ShiftState::where('code', 'scheduled')->firstOrFail();
        $validated['shift_state_id'] = $scheduledState->id;

        $shiftItem = ShiftItem::create($validated);
        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))], 201);
    }

    public function show(ShiftItem $shiftItem): JsonResponse
    {
        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))]);
    }

    public function update(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'shift_date'            => 'sometimes|date',
            'charge'                => 'nullable|string|max:100',
            'amount'                => 'nullable|numeric|min:0',
            'mhd'                   => 'nullable|date',
            'planned_quantity_units'=> 'nullable|integer|min:0',
            'planned_quantity_kg'   => 'nullable|numeric|min:0',
            'waste_mixture'         => 'nullable|numeric|min:0',
            'waste_fruits'          => 'nullable|numeric|min:0',
            'gas'                   => 'nullable|numeric|min:0',
            'start_time'            => 'nullable|date_format:H:i',
        ]);

        $shiftItem->update($validated);
        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))]);
    }

    public function destroy(ShiftItem $shiftItem): JsonResponse
    {
        $shiftItem->delete();
        return response()->json(null, 204);
    }

    public function advance(ShiftItem $shiftItem): JsonResponse
    {
        $transitions = [
            'scheduled'  => 'production',
            'production' => 'prove',
            'prove'      => 'completed',
        ];

        $shiftItem->load('shiftState');
        $currentCode = $shiftItem->shiftState->code;

        if (!isset($transitions[$currentCode])) {
            return response()->json(['message' => 'No further transition available.'], 422);
        }

        $nextCode  = $transitions[$currentCode];
        $nextState = ShiftState::where('code', $nextCode)->firstOrFail();
        $shiftItem->update(['shift_state_id' => $nextState->id]);

        $order = Order::find($shiftItem->order_id);

        if ($nextCode === 'production' && $order->current_order_state < 2) {
            $order->update(['current_order_state' => 2]);
        }

        if ($nextCode === 'completed') {
            $allDone = !ShiftItem::where('order_id', $order->id)
                ->where('id', '!=', $shiftItem->id)
                ->whereHas('shiftState', fn ($q) => $q->where('code', '!=', 'completed'))
                ->exists();
            if ($allDone) {
                $order->update(['current_order_state' => 3]);
            }
        }

        return response()->json(['data' => new ShiftItemResource($this->loadedShiftItem($shiftItem))]);
    }
}
```

- [ ] **Step 5: Create `routes/shifts.php`**

```php
<?php

use App\Http\Controllers\Shifts\ShiftItemController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])->prefix('shifts')->group(function () {
    Route::get('/',                    [ShiftItemController::class, 'index']);
    Route::post('/',                   [ShiftItemController::class, 'store']);
    Route::get('/{shiftItem}',         [ShiftItemController::class, 'show']);
    Route::patch('/{shiftItem}',       [ShiftItemController::class, 'update']);
    Route::delete('/{shiftItem}',      [ShiftItemController::class, 'destroy']);
    Route::post('/{shiftItem}/advance',[ShiftItemController::class, 'advance']);
});
```

- [ ] **Step 6: Register `routes/shifts.php` in `routes/api.php`**

Add after the orders include:
```php
    Route::group([], base_path('routes/shifts.php'));
```

- [ ] **Step 7: Run the test**

```bash
php artisan test tests/Feature/Shifts/ShiftItemTest.php
```
Expected: 10 passed.

- [ ] **Step 8: Run full suite**

```bash
php artisan test
```
Expected: 141 passed.

- [ ] **Step 9: Commit**

```bash
git add app/Http/Resources/Shifts/ app/Http/Controllers/Shifts/ShiftItemController.php routes/shifts.php routes/api.php tests/Feature/Shifts/ShiftItemTest.php
git commit -m "feat: shifts core with CRUD and state advance"
```

---

## Task 5: Shift Sub-Resources

**Files:** Replace the 6 stub resources with full implementations; create 6 controllers, complete entry resources, extend `routes/shifts.php`, create `tests/Feature/Shifts/ShiftSubResourceTest.php`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Shifts/ShiftSubResourceTest.php`:
```php
<?php

namespace Tests\Feature\Shifts;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Order;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\ShiftItem;
use App\Models\ShiftItemMixture;
use App\Models\ShiftItemFruit;
use App\Models\ShiftItemBrine;
use App\Models\ShiftItemPackaging;
use App\Models\ShiftItemSemiFinishedProductMixture;
use App\Models\ShiftEmployee;
use App\Models\ShiftState;
use App\Models\ShiftType;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkStep;
use App\Models\WorkStepType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftSubResourceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $shiftItemId;
    private int $articleNameId;
    private int $supplierId;
    private int $articleId;
    private int $employeeId;
    private int $workStepId;
    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($p) => @unlink($p));

        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);

        $this->tenant->run(function () {
            $role = Role::firstOrCreate(['code' => 'pro'], ['name' => 'Professional']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $this->token = $user->createToken('test')->plainTextToken;

            $base    = ArticleBaseType::create(['name' => 'Fruit']);
            $type    = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $artName = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $supplier = Supplier::create(['name' => 'Supplier A']);
            $article  = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);

            $wsType   = WorkStepType::create(['name' => 'Manual']);
            $workStep = WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);

            $position = EmployeePosition::create(['name' => 'Baker', 'hourly_rate' => 1500]);
            $employee = Employee::create(['name' => 'John', 'shift_position_id' => $position->id]);

            $recipe  = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Mix', 'unit_type' => 'kg']);
            $product = Product::create(['product_number' => 'P-001', 'name' => 'Berry', 'recipe_id' => $recipe->id]);
            $order   = Order::create(['order_number' => 'ORD-001', 'product_id' => $product->id]);

            $shiftType  = ShiftType::firstOrCreate(['code' => 'early'],     ['name' => 'Early', 'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90]);
            $shiftState = ShiftState::firstOrCreate(['code' => 'scheduled'],['name' => 'Scheduled']);
            $shiftItem  = ShiftItem::create([
                'order_id'       => $order->id,
                'shift_type_id'  => $shiftType->id,
                'shift_state_id' => $shiftState->id,
                'shift_date'     => '2026-05-01',
            ]);

            $this->shiftItemId   = $shiftItem->id;
            $this->articleNameId = $artName->id;
            $this->supplierId    = $supplier->id;
            $this->articleId     = $article->id;
            $this->employeeId    = $employee->id;
            $this->workStepId    = $workStep->id;
            $this->productId     = $product->id;
        });
    }

    private function asWorker(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    // --- Mixtures ---

    public function test_can_create_mixture_with_entries(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/mixtures", [
            'amount'  => 50.0,
            'user_id' => null,
            'entries' => [
                ['article_name_id' => $this->articleNameId, 'supplier_id' => $this->supplierId, 'planned_amount_per_mixture' => 10.5, 'is_auto_generated' => false],
            ],
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 50.0)
          ->assertJsonCount(1, 'data.entries');
    }

    public function test_can_update_mixture_replaces_entries(): void
    {
        $mixtureId = $this->tenant->run(fn () => ShiftItemMixture::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 30.0,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/mixtures/{$mixtureId}", [
            'amount'  => 60.0,
            'entries' => [
                ['article_name_id' => $this->articleNameId, 'supplier_id' => null, 'planned_amount_per_mixture' => 20.0, 'is_auto_generated' => true],
            ],
        ])->assertStatus(200)
          ->assertJsonPath('data.amount', 60.0)
          ->assertJsonCount(1, 'data.entries');
    }

    public function test_can_delete_mixture(): void
    {
        $mixtureId = $this->tenant->run(fn () => ShiftItemMixture::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 10.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/mixtures/{$mixtureId}")
            ->assertStatus(204);
    }

    // --- Fruits ---

    public function test_can_create_fruit_with_entries(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/fruits", [
            'amount'  => 25.0,
            'entries' => [
                ['article_name_id' => $this->articleNameId, 'supplier_id' => $this->supplierId, 'planned_amount_per_mixture' => 5.0],
            ],
        ])->assertStatus(201)
          ->assertJsonCount(1, 'data.entries');
    }

    public function test_can_update_fruit_replaces_entries(): void
    {
        $fruitId = $this->tenant->run(fn () => ShiftItemFruit::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 10.0,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/fruits/{$fruitId}", [
            'amount'  => 15.0,
            'entries' => [],
        ])->assertStatus(200)
          ->assertJsonPath('data.amount', 15.0);
    }

    public function test_can_delete_fruit(): void
    {
        $fruitId = $this->tenant->run(fn () => ShiftItemFruit::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 10.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/fruits/{$fruitId}")
            ->assertStatus(204);
    }

    // --- Brines ---

    public function test_can_create_brine(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/brines", [
            'article_name_id' => $this->articleNameId,
            'supplier_id'     => $this->supplierId,
            'amount'          => 8.0,
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 8.0);
    }

    public function test_can_update_brine(): void
    {
        $brineId = $this->tenant->run(fn () => ShiftItemBrine::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
            'amount'         => 5.0,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/brines/{$brineId}", [
            'article_name_id' => $this->articleNameId,
            'amount'          => 9.0,
        ])->assertStatus(200)
          ->assertJsonPath('data.amount', 9.0);
    }

    public function test_can_delete_brine(): void
    {
        $brineId = $this->tenant->run(fn () => ShiftItemBrine::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
            'amount'         => 5.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/brines/{$brineId}")
            ->assertStatus(204);
    }

    // --- Packagings ---

    public function test_can_create_packaging(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/packagings", [
            'article_name_id' => $this->articleNameId,
            'supplier_id'     => $this->supplierId,
            'article_id'      => $this->articleId,
        ])->assertStatus(201)
          ->assertJsonPath('data.article_name_id', $this->articleNameId);
    }

    public function test_can_update_packaging(): void
    {
        $packId = $this->tenant->run(fn () => ShiftItemPackaging::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/packagings/{$packId}", [
            'article_name_id' => $this->articleNameId,
            'article_id'      => $this->articleId,
        ])->assertStatus(200)
          ->assertJsonPath('data.article_id', $this->articleId);
    }

    public function test_can_delete_packaging(): void
    {
        $packId = $this->tenant->run(fn () => ShiftItemPackaging::create([
            'shift_item_id'  => $this->shiftItemId,
            'article_name_id'=> $this->articleNameId,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/packagings/{$packId}")
            ->assertStatus(204);
    }

    // --- Employees ---

    public function test_can_create_employee_assignment(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/employees", [
            'employee_id'  => $this->employeeId,
            'work_step_id' => $this->workStepId,
            'start_time'   => '06:00',
            'end_time'     => '13:00',
            'break_minutes'=> 30,
        ])->assertStatus(201)
          ->assertJsonPath('data.employee_id', $this->employeeId);
    }

    public function test_can_update_employee_assignment(): void
    {
        $seId = $this->tenant->run(fn () => ShiftEmployee::create([
            'shift_item_id' => $this->shiftItemId,
            'employee_id'   => $this->employeeId,
            'work_step_id'  => $this->workStepId,
        ])->id);

        $this->asWorker()->patchJson("/api/shifts/{$this->shiftItemId}/employees/{$seId}", [
            'start_time'    => '07:00',
            'end_time'      => '14:00',
            'break_minutes' => 45,
        ])->assertStatus(200)
          ->assertJsonPath('data.break_minutes', 45);
    }

    public function test_can_delete_employee_assignment(): void
    {
        $seId = $this->tenant->run(fn () => ShiftEmployee::create([
            'shift_item_id' => $this->shiftItemId,
            'employee_id'   => $this->employeeId,
            'work_step_id'  => $this->workStepId,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/employees/{$seId}")
            ->assertStatus(204);
    }

    // --- Semi-Finished Mixtures ---

    public function test_can_create_semi_finished_mixture(): void
    {
        $this->asWorker()->postJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures", [
            'amount'  => 40.0,
            'entries' => [
                ['product_id' => $this->productId, 'amount' => 40.0],
            ],
        ])->assertStatus(201)
          ->assertJsonPath('data.amount', 40.0)
          ->assertJsonCount(1, 'data.entries');
    }

    public function test_can_delete_semi_finished_mixture(): void
    {
        $sfId = $this->tenant->run(fn () => ShiftItemSemiFinishedProductMixture::create([
            'shift_item_id' => $this->shiftItemId,
            'amount'        => 10.0,
        ])->id);

        $this->asWorker()->deleteJson("/api/shifts/{$this->shiftItemId}/semi-finished-mixtures/{$sfId}")
            ->assertStatus(204);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php
```
Expected: FAIL.

- [ ] **Step 3: Replace stub resources with full implementations**

`app/Http/Resources/Shifts/ShiftItemMixtureEntryResource.php`:
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemMixtureEntryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                        => $this->id,
            'shift_item_mixture_id'     => $this->shift_item_mixture_id,
            'article_name_id'           => $this->article_name_id,
            'supplier_id'               => $this->supplier_id,
            'planned_amount_per_mixture'=> $this->planned_amount_per_mixture,
            'is_auto_generated'         => $this->is_auto_generated,
        ];
    }
}
```

Replace `app/Http/Resources/Shifts/ShiftItemMixtureResource.php` (full version):
```php
<?php

namespace App\Http\Resources\Shifts;

use App\Http\Resources\Shifts\ShiftItemMixtureEntryResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemMixtureResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'shift_item_id' => $this->shift_item_id,
            'user_id'       => $this->user_id,
            'amount'        => $this->amount,
            'entries'       => ShiftItemMixtureEntryResource::collection($this->whenLoaded('entries')),
        ];
    }
}
```

`app/Http/Resources/Shifts/ShiftItemFruitEntryResource.php`:
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemFruitEntryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                        => $this->id,
            'shift_item_fruit_id'       => $this->shift_item_fruit_id,
            'article_name_id'           => $this->article_name_id,
            'supplier_id'               => $this->supplier_id,
            'planned_amount_per_mixture'=> $this->planned_amount_per_mixture,
        ];
    }
}
```

Replace `app/Http/Resources/Shifts/ShiftItemFruitResource.php` (full version):
```php
<?php

namespace App\Http\Resources\Shifts;

use App\Http\Resources\Shifts\ShiftItemFruitEntryResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemFruitResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'shift_item_id' => $this->shift_item_id,
            'user_id'       => $this->user_id,
            'amount'        => $this->amount,
            'entries'       => ShiftItemFruitEntryResource::collection($this->whenLoaded('entries')),
        ];
    }
}
```

Replace `app/Http/Resources/Shifts/ShiftItemBrineResource.php` (full version):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemBrineResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'shift_item_id'   => $this->shift_item_id,
            'article_name_id' => $this->article_name_id,
            'supplier_id'     => $this->supplier_id,
            'amount'          => $this->amount,
        ];
    }
}
```

Replace `app/Http/Resources/Shifts/ShiftItemPackagingResource.php` (full version):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemPackagingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'              => $this->id,
            'shift_item_id'   => $this->shift_item_id,
            'article_name_id' => $this->article_name_id,
            'supplier_id'     => $this->supplier_id,
            'article_id'      => $this->article_id,
        ];
    }
}
```

`app/Http/Resources/Shifts/ShiftItemSemiFinishedProductMixtureEntryResource.php`:
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemSemiFinishedProductMixtureEntryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                                          => $this->id,
            'shift_item_semi_finished_product_mixture_id' => $this->shift_item_semi_finished_product_mixture_id,
            'product_id'                                  => $this->product_id,
            'amount'                                      => $this->amount,
        ];
    }
}
```

Replace `app/Http/Resources/Shifts/ShiftItemSemiFinishedProductMixtureResource.php` (full version):
```php
<?php

namespace App\Http\Resources\Shifts;

use App\Http\Resources\Shifts\ShiftItemSemiFinishedProductMixtureEntryResource;
use Illuminate\Http\Resources\Json\JsonResource;

class ShiftItemSemiFinishedProductMixtureResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'shift_item_id' => $this->shift_item_id,
            'user_id'       => $this->user_id,
            'amount'        => $this->amount,
            'entries'       => ShiftItemSemiFinishedProductMixtureEntryResource::collection($this->whenLoaded('entries')),
        ];
    }
}
```

Replace `app/Http/Resources/Shifts/ShiftEmployeeResource.php` (full version):
```php
<?php

namespace App\Http\Resources\Shifts;

use Illuminate\Http\Resources\Json\JsonResource;

class ShiftEmployeeResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'shift_item_id' => $this->shift_item_id,
            'employee_id'   => $this->employee_id,
            'work_step_id'  => $this->work_step_id,
            'start_time'    => $this->start_time,
            'end_time'      => $this->end_time,
            'break_minutes' => $this->break_minutes,
        ];
    }
}
```

- [ ] **Step 4: Create sub-resource controllers**

`app/Http/Controllers/Shifts/ShiftItemMixtureController.php`:
```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemMixture;
use App\Models\ShiftItemMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemMixtureController extends Controller
{
    private function syncEntries(ShiftItemMixture $mixture, array $entries): void
    {
        $mixture->entries()->delete();
        foreach ($entries as $entry) {
            ShiftItemMixtureEntry::create([
                'shift_item_mixture_id'     => $mixture->id,
                'article_name_id'           => $entry['article_name_id'],
                'supplier_id'               => $entry['supplier_id'] ?? null,
                'planned_amount_per_mixture'=> $entry['planned_amount_per_mixture'],
                'is_auto_generated'         => $entry['is_auto_generated'] ?? false,
            ]);
        }
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'                               => 'required|numeric|min:0',
            'user_id'                              => 'nullable|integer|exists:users,id',
            'entries'                              => 'required|array',
            'entries.*.article_name_id'            => 'required|integer|exists:article_names,id',
            'entries.*.supplier_id'                => 'nullable|integer|exists:suppliers,id',
            'entries.*.planned_amount_per_mixture' => 'required|numeric|min:0',
            'entries.*.is_auto_generated'          => 'nullable|boolean',
        ]);

        $mixture = ShiftItemMixture::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);
        $this->syncEntries($mixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemMixtureResource($mixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'                               => 'required|numeric|min:0',
            'user_id'                              => 'nullable|integer|exists:users,id',
            'entries'                              => 'required|array',
            'entries.*.article_name_id'            => 'required|integer|exists:article_names,id',
            'entries.*.supplier_id'                => 'nullable|integer|exists:suppliers,id',
            'entries.*.planned_amount_per_mixture' => 'required|numeric|min:0',
            'entries.*.is_auto_generated'          => 'nullable|boolean',
        ]);

        $shiftItemMixture->update(['amount' => $validated['amount'], 'user_id' => $validated['user_id'] ?? $shiftItemMixture->user_id]);
        $this->syncEntries($shiftItemMixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemMixtureResource($shiftItemMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemMixture $shiftItemMixture): JsonResponse
    {
        abort_if($shiftItemMixture->shift_item_id !== $shiftItem->id, 404);
        $shiftItemMixture->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Shifts/ShiftItemFruitController.php`:
```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemFruitResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemFruit;
use App\Models\ShiftItemFruitEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemFruitController extends Controller
{
    private function syncEntries(ShiftItemFruit $fruit, array $entries): void
    {
        $fruit->entries()->delete();
        foreach ($entries as $entry) {
            ShiftItemFruitEntry::create([
                'shift_item_fruit_id'       => $fruit->id,
                'article_name_id'           => $entry['article_name_id'],
                'supplier_id'               => $entry['supplier_id'] ?? null,
                'planned_amount_per_mixture'=> $entry['planned_amount_per_mixture'],
            ]);
        }
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'                               => 'required|numeric|min:0',
            'user_id'                              => 'nullable|integer|exists:users,id',
            'entries'                              => 'required|array',
            'entries.*.article_name_id'            => 'required|integer|exists:article_names,id',
            'entries.*.supplier_id'                => 'nullable|integer|exists:suppliers,id',
            'entries.*.planned_amount_per_mixture' => 'required|numeric|min:0',
        ]);

        $fruit = ShiftItemFruit::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);
        $this->syncEntries($fruit, $validated['entries']);

        return response()->json(['data' => new ShiftItemFruitResource($fruit->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'                               => 'required|numeric|min:0',
            'user_id'                              => 'nullable|integer|exists:users,id',
            'entries'                              => 'required|array',
            'entries.*.article_name_id'            => 'required|integer|exists:article_names,id',
            'entries.*.supplier_id'                => 'nullable|integer|exists:suppliers,id',
            'entries.*.planned_amount_per_mixture' => 'required|numeric|min:0',
        ]);

        $shiftItemFruit->update(['amount' => $validated['amount'], 'user_id' => $validated['user_id'] ?? $shiftItemFruit->user_id]);
        $this->syncEntries($shiftItemFruit, $validated['entries']);

        return response()->json(['data' => new ShiftItemFruitResource($shiftItemFruit->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemFruit $shiftItemFruit): JsonResponse
    {
        abort_if($shiftItemFruit->shift_item_id !== $shiftItem->id, 404);
        $shiftItemFruit->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Shifts/ShiftItemBrineController.php`:
```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemBrineResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemBrine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemBrineController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'amount'          => 'required|numeric|min:0',
        ]);
        $validated['shift_item_id'] = $shiftItem->id;
        $brine = ShiftItemBrine::create($validated);
        return response()->json(['data' => new ShiftItemBrineResource($brine)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemBrine $shiftItemBrine): JsonResponse
    {
        abort_if($shiftItemBrine->shift_item_id !== $shiftItem->id, 404);
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'amount'          => 'required|numeric|min:0',
        ]);
        $shiftItemBrine->update($validated);
        return response()->json(['data' => new ShiftItemBrineResource($shiftItemBrine)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemBrine $shiftItemBrine): JsonResponse
    {
        abort_if($shiftItemBrine->shift_item_id !== $shiftItem->id, 404);
        $shiftItemBrine->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Shifts/ShiftItemPackagingController.php`:
```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemPackagingResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemPackaging;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemPackagingController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'article_id'      => 'nullable|integer|exists:articles,id',
        ]);
        $validated['shift_item_id'] = $shiftItem->id;
        $packaging = ShiftItemPackaging::create($validated);
        return response()->json(['data' => new ShiftItemPackagingResource($packaging)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemPackaging $shiftItemPackaging): JsonResponse
    {
        abort_if($shiftItemPackaging->shift_item_id !== $shiftItem->id, 404);
        $validated = $request->validate([
            'article_name_id' => 'required|integer|exists:article_names,id',
            'supplier_id'     => 'nullable|integer|exists:suppliers,id',
            'article_id'      => 'nullable|integer|exists:articles,id',
        ]);
        $shiftItemPackaging->update($validated);
        return response()->json(['data' => new ShiftItemPackagingResource($shiftItemPackaging)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemPackaging $shiftItemPackaging): JsonResponse
    {
        abort_if($shiftItemPackaging->shift_item_id !== $shiftItem->id, 404);
        $shiftItemPackaging->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Shifts/ShiftEmployeeController.php`:
```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftEmployeeResource;
use App\Models\ShiftEmployee;
use App\Models\ShiftItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftEmployeeController extends Controller
{
    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'  => 'required|integer|exists:employees,id',
            'work_step_id' => 'required|integer|exists:work_steps,id',
            'start_time'   => 'nullable|date_format:H:i',
            'end_time'     => 'nullable|date_format:H:i',
            'break_minutes'=> 'nullable|integer|min:0',
        ]);
        $validated['shift_item_id'] = $shiftItem->id;
        $shiftEmployee = ShiftEmployee::create($validated);
        return response()->json(['data' => new ShiftEmployeeResource($shiftEmployee)], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftEmployee $shiftEmployee): JsonResponse
    {
        abort_if($shiftEmployee->shift_item_id !== $shiftItem->id, 404);
        $validated = $request->validate([
            'start_time'   => 'nullable|date_format:H:i',
            'end_time'     => 'nullable|date_format:H:i',
            'break_minutes'=> 'nullable|integer|min:0',
        ]);
        $shiftEmployee->update($validated);
        return response()->json(['data' => new ShiftEmployeeResource($shiftEmployee)]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftEmployee $shiftEmployee): JsonResponse
    {
        abort_if($shiftEmployee->shift_item_id !== $shiftItem->id, 404);
        $shiftEmployee->delete();
        return response()->json(null, 204);
    }
}
```

`app/Http/Controllers/Shifts/ShiftItemSemiFinishedProductMixtureController.php`:
```php
<?php

namespace App\Http\Controllers\Shifts;

use App\Http\Controllers\Controller;
use App\Http\Resources\Shifts\ShiftItemSemiFinishedProductMixtureResource;
use App\Models\ShiftItem;
use App\Models\ShiftItemSemiFinishedProductMixture;
use App\Models\ShiftItemSemiFinishedProductMixtureEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftItemSemiFinishedProductMixtureController extends Controller
{
    private function syncEntries(ShiftItemSemiFinishedProductMixture $sfMixture, array $entries): void
    {
        $sfMixture->entries()->delete();
        foreach ($entries as $entry) {
            ShiftItemSemiFinishedProductMixtureEntry::create([
                'shift_item_semi_finished_product_mixture_id' => $sfMixture->id,
                'product_id' => $entry['product_id'],
                'amount'     => $entry['amount'],
            ]);
        }
    }

    public function store(Request $request, ShiftItem $shiftItem): JsonResponse
    {
        $validated = $request->validate([
            'amount'              => 'required|numeric|min:0',
            'user_id'             => 'nullable|integer|exists:users,id',
            'entries'             => 'required|array',
            'entries.*.product_id'=> 'required|integer|exists:products,id',
            'entries.*.amount'    => 'required|numeric|min:0',
        ]);

        $sfMixture = ShiftItemSemiFinishedProductMixture::create([
            'shift_item_id' => $shiftItem->id,
            'user_id'       => $validated['user_id'] ?? null,
            'amount'        => $validated['amount'],
        ]);
        $this->syncEntries($sfMixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($sfMixture->load('entries'))], 201);
    }

    public function update(Request $request, ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $shiftItemSemiFinishedProductMixture): JsonResponse
    {
        abort_if($shiftItemSemiFinishedProductMixture->shift_item_id !== $shiftItem->id, 404);

        $validated = $request->validate([
            'amount'              => 'required|numeric|min:0',
            'user_id'             => 'nullable|integer|exists:users,id',
            'entries'             => 'required|array',
            'entries.*.product_id'=> 'required|integer|exists:products,id',
            'entries.*.amount'    => 'required|numeric|min:0',
        ]);

        $shiftItemSemiFinishedProductMixture->update(['amount' => $validated['amount'], 'user_id' => $validated['user_id'] ?? $shiftItemSemiFinishedProductMixture->user_id]);
        $this->syncEntries($shiftItemSemiFinishedProductMixture, $validated['entries']);

        return response()->json(['data' => new ShiftItemSemiFinishedProductMixtureResource($shiftItemSemiFinishedProductMixture->load('entries'))]);
    }

    public function destroy(ShiftItem $shiftItem, ShiftItemSemiFinishedProductMixture $shiftItemSemiFinishedProductMixture): JsonResponse
    {
        abort_if($shiftItemSemiFinishedProductMixture->shift_item_id !== $shiftItem->id, 404);
        $shiftItemSemiFinishedProductMixture->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] **Step 5: Add sub-resource routes to `routes/shifts.php`**

Add these imports at the top of `routes/shifts.php`:
```php
use App\Http\Controllers\Shifts\ShiftItemMixtureController;
use App\Http\Controllers\Shifts\ShiftItemFruitController;
use App\Http\Controllers\Shifts\ShiftItemBrineController;
use App\Http\Controllers\Shifts\ShiftItemPackagingController;
use App\Http\Controllers\Shifts\ShiftEmployeeController;
use App\Http\Controllers\Shifts\ShiftItemSemiFinishedProductMixtureController;
```

Add inside the existing middleware group, after the `/advance` route:
```php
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
    Route::post('/{shiftItem}/semi-finished-mixtures',                                                              [ShiftItemSemiFinishedProductMixtureController::class, 'store']);
    Route::patch('/{shiftItem}/semi-finished-mixtures/{shiftItemSemiFinishedProductMixture}',                       [ShiftItemSemiFinishedProductMixtureController::class, 'update']);
    Route::delete('/{shiftItem}/semi-finished-mixtures/{shiftItemSemiFinishedProductMixture}',                      [ShiftItemSemiFinishedProductMixtureController::class, 'destroy']);
```

- [ ] **Step 6: Run the test**

```bash
php artisan test tests/Feature/Shifts/ShiftSubResourceTest.php
```
Expected: 17 passed.

- [ ] **Step 7: Run full suite**

```bash
php artisan test
```
Expected: 158 passed.

- [ ] **Step 8: Commit**

```bash
git add app/Http/Resources/Shifts/ app/Http/Controllers/Shifts/ routes/shifts.php tests/Feature/Shifts/ShiftSubResourceTest.php
git commit -m "feat: shift sub-resources (mixtures, fruits, brines, packagings, employees, semi-finished)"
```

---

## Task 6: Goods Out Products

**Files:** `GoodsOutProductResource`, `GoodsOutProductController`, modify `GoodsOutResource` + `GoodsOutController`, modify `routes/goods-out.php`, create `tests/Feature/GoodsOut/GoodsOutProductTest.php`.

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/GoodsOut/GoodsOutProductTest.php`:
```php
<?php

namespace Tests\Feature\GoodsOut;

use App\Models\Article;
use App\Models\ArticleBaseType;
use App\Models\ArticleName;
use App\Models\ArticleSubType;
use App\Models\ArticleType;
use App\Models\Central\Tenant;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\GoodsOutStatus;
use App\Models\PalletType;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoodsOutProductTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;
    private int $goodsOutId;
    private int $productId;
    private int $articleId;
    private int $palletTypeId;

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

            $customer   = Customer::create(['name' => 'Test Customer']);
            $address    = CustomerAddress::create(['customer_id' => $customer->id, 'city' => 'Berlin']);
            $openStatus = GoodsOutStatus::firstOrCreate(['code' => 'open'], ['name' => 'Open']);

            $goodsOut = GoodsOut::create([
                'customer_address_id' => $address->id,
                'goods_out_status_id' => $openStatus->id,
            ]);

            $recipe     = Recipe::create(['recipe_number' => 'R-001', 'name' => 'Mix', 'unit_type' => 'kg']);
            $product    = Product::create(['product_number' => 'P-001', 'name' => 'Berry Puree', 'recipe_id' => $recipe->id]);
            $palletType = PalletType::create(['name' => 'Euro', 'is_mixable' => false]);

            $base    = ArticleBaseType::create(['name' => 'Fruit']);
            $type    = ArticleType::create(['name' => 'Berry', 'base_type_id' => $base->id]);
            $subType = ArticleSubType::create(['name' => 'Strawberry', 'type_id' => $type->id, 'is_brine' => false]);
            $artName = ArticleName::create(['name' => 'Puree', 'weight_unit' => 'kg', 'is_rework' => false, 'sub_type_id' => $subType->id]);
            $supplier = Supplier::create(['name' => 'Supplier A']);
            $article  = Article::create([
                'article_number'    => 'ART-001',
                'supplier_id'       => $supplier->id,
                'article_name_id'   => $artName->id,
                'sub_type_id'       => $subType->id,
                'weight_primary'    => 25,
                'weight_unit'       => 'kg',
                'weight_conversion' => 1,
            ]);

            $this->goodsOutId   = $goodsOut->id;
            $this->productId    = $product->id;
            $this->articleId    = $article->id;
            $this->palletTypeId = $palletType->id;
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_can_add_product_as_line_item(): void
    {
        $this->asManager()->postJson("/api/goods-out/{$this->goodsOutId}/products", [
            'saleable_type'   => 'product',
            'saleable_id'     => $this->productId,
            'pallet_type_id'  => $this->palletTypeId,
            'ordered_amount'  => 100.0,
            'units_per_pallet'=> 20,
            'is_external'     => false,
            'sequence_number' => 1,
        ])->assertStatus(201)
          ->assertJsonPath('data.saleable_type', 'product');
    }

    public function test_can_add_article_as_line_item(): void
    {
        $this->asManager()->postJson("/api/goods-out/{$this->goodsOutId}/products", [
            'saleable_type'   => 'article',
            'saleable_id'     => $this->articleId,
            'ordered_amount'  => 50.0,
            'units_per_pallet'=> 10,
            'is_external'     => true,
            'sequence_number' => 2,
        ])->assertStatus(201)
          ->assertJsonPath('data.saleable_type', 'article');
    }

    public function test_can_update_line_item(): void
    {
        $lineId = $this->tenant->run(fn () => GoodsOutProduct::create([
            'goods_out_id'    => $this->goodsOutId,
            'saleable_type'   => 'App\\Models\\Product',
            'saleable_id'     => $this->productId,
            'ordered_amount'  => 50.0,
            'units_per_pallet'=> 10,
            'is_external'     => false,
            'sequence_number' => 1,
        ])->id);

        $this->asManager()->patchJson("/api/goods-out/{$this->goodsOutId}/products/{$lineId}", [
            'ordered_amount'  => 75.0,
            'units_per_pallet'=> 15,
        ])->assertStatus(200)
          ->assertJsonPath('data.ordered_amount', 75.0);
    }

    public function test_can_delete_line_item(): void
    {
        $lineId = $this->tenant->run(fn () => GoodsOutProduct::create([
            'goods_out_id'    => $this->goodsOutId,
            'saleable_type'   => 'App\\Models\\Product',
            'saleable_id'     => $this->productId,
            'ordered_amount'  => 10.0,
            'units_per_pallet'=> 5,
            'is_external'     => false,
            'sequence_number' => 1,
        ])->id);

        $this->asManager()->deleteJson("/api/goods-out/{$this->goodsOutId}/products/{$lineId}")
            ->assertStatus(204);
    }

    public function test_goods_out_show_includes_products(): void
    {
        $this->tenant->run(fn () => GoodsOutProduct::create([
            'goods_out_id'    => $this->goodsOutId,
            'saleable_type'   => 'App\\Models\\Product',
            'saleable_id'     => $this->productId,
            'ordered_amount'  => 10.0,
            'units_per_pallet'=> 5,
            'is_external'     => false,
            'sequence_number' => 1,
        ]));

        $this->asManager()->getJson("/api/goods-out/{$this->goodsOutId}")
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['products']]);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**

```bash
php artisan test tests/Feature/GoodsOut/GoodsOutProductTest.php
```
Expected: FAIL.

- [ ] **Step 3: Create `GoodsOutProductResource`**

Create `app/Http/Resources/GoodsOut/GoodsOutProductResource.php`:
```php
<?php

namespace App\Http\Resources\GoodsOut;

use App\Http\Resources\Settings\ArticleResource;
use App\Http\Resources\Settings\PalletTypeResource;
use App\Http\Resources\Settings\ProductResource;
use App\Models\Product;
use Illuminate\Http\Resources\Json\JsonResource;

class GoodsOutProductResource extends JsonResource
{
    public function toArray($request): array
    {
        $saleableResource = $this->saleable instanceof Product
            ? ProductResource::make($this->saleable)
            : ArticleResource::make($this->saleable);

        return [
            'id'              => $this->id,
            'goods_out_id'    => $this->goods_out_id,
            'saleable_type'   => $this->saleable instanceof Product ? 'product' : 'article',
            'saleable_id'     => $this->saleable_id,
            'pallet_type_id'  => $this->pallet_type_id,
            'ordered_amount'  => $this->ordered_amount,
            'units_per_pallet'=> $this->units_per_pallet,
            'is_external'     => $this->is_external,
            'sequence_number' => $this->sequence_number,
            'saleable'        => $saleableResource,
            'pallet_type'     => PalletTypeResource::make($this->whenLoaded('palletType')),
        ];
    }
}
```

- [ ] **Step 4: Create `GoodsOutProductController`**

Create `app/Http/Controllers/GoodsOut/GoodsOutProductController.php`:
```php
<?php

namespace App\Http\Controllers\GoodsOut;

use App\Http\Controllers\Controller;
use App\Http\Resources\GoodsOut\GoodsOutProductResource;
use App\Models\Article;
use App\Models\GoodsOut;
use App\Models\GoodsOutProduct;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GoodsOutProductController extends Controller
{
    private array $typeMap = [
        'product' => Product::class,
        'article' => Article::class,
    ];

    public function store(Request $request, GoodsOut $goodsOut): JsonResponse
    {
        $validated = $request->validate([
            'saleable_type'   => ['required', 'string', Rule::in(['product', 'article'])],
            'saleable_id'     => 'required|integer',
            'pallet_type_id'  => 'nullable|integer|exists:pallet_types,id',
            'ordered_amount'  => 'required|numeric|min:0',
            'units_per_pallet'=> 'required|integer|min:0',
            'is_external'     => 'required|boolean',
            'sequence_number' => 'required|integer|min:0',
        ]);

        $morphClass = $this->typeMap[$validated['saleable_type']];
        $morphClass::findOrFail($validated['saleable_id']);

        $lineItem = GoodsOutProduct::create([
            'goods_out_id'    => $goodsOut->id,
            'saleable_type'   => $morphClass,
            'saleable_id'     => $validated['saleable_id'],
            'pallet_type_id'  => $validated['pallet_type_id'] ?? null,
            'ordered_amount'  => $validated['ordered_amount'],
            'units_per_pallet'=> $validated['units_per_pallet'],
            'is_external'     => $validated['is_external'],
            'sequence_number' => $validated['sequence_number'],
        ]);

        return response()->json(['data' => new GoodsOutProductResource($lineItem->load(['saleable', 'palletType']))], 201);
    }

    public function update(Request $request, GoodsOut $goodsOut, GoodsOutProduct $goodsOutProduct): JsonResponse
    {
        abort_if($goodsOutProduct->goods_out_id !== $goodsOut->id, 404);

        $validated = $request->validate([
            'pallet_type_id'  => 'nullable|integer|exists:pallet_types,id',
            'ordered_amount'  => 'nullable|numeric|min:0',
            'units_per_pallet'=> 'nullable|integer|min:0',
            'is_external'     => 'nullable|boolean',
            'sequence_number' => 'nullable|integer|min:0',
        ]);

        $goodsOutProduct->update($validated);

        return response()->json(['data' => new GoodsOutProductResource($goodsOutProduct->load(['saleable', 'palletType']))]);
    }

    public function destroy(GoodsOut $goodsOut, GoodsOutProduct $goodsOutProduct): JsonResponse
    {
        abort_if($goodsOutProduct->goods_out_id !== $goodsOut->id, 404);
        $goodsOutProduct->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] **Step 5: Modify `GoodsOutResource` to include products**

In `app/Http/Resources/GoodsOut/GoodsOutResource.php`, add the import:
```php
use App\Http\Resources\GoodsOut\GoodsOutProductResource;
```

Add to the `toArray` return array after `'logs'`:
```php
            'products' => GoodsOutProductResource::collection($this->whenLoaded('products')),
```

- [ ] **Step 6: Modify `GoodsOutController` to load products**

In `app/Http/Controllers/GoodsOut/GoodsOutController.php`, update `loadedGoodsOut()`:
```php
    private function loadedGoodsOut(GoodsOut $goodsOut): GoodsOut
    {
        return $goodsOut->load(['customerAddress', 'forwarder', 'status', 'htSenderName', 'logs', 'products.saleable', 'products.palletType']);
    }
```

- [ ] **Step 7: Add product routes to `routes/goods-out.php`**

Add the import at the top:
```php
use App\Http\Controllers\GoodsOut\GoodsOutProductController;
```

Add inside the existing middleware group:
```php
    Route::post('/{goodsOut}/products',                        [GoodsOutProductController::class, 'store']);
    Route::patch('/{goodsOut}/products/{goodsOutProduct}',     [GoodsOutProductController::class, 'update']);
    Route::delete('/{goodsOut}/products/{goodsOutProduct}',    [GoodsOutProductController::class, 'destroy']);
```

- [ ] **Step 8: Run the test**

```bash
php artisan test tests/Feature/GoodsOut/GoodsOutProductTest.php
```
Expected: 5 passed.

- [ ] **Step 9: Run full suite**

```bash
php artisan test
```
Expected: 163 passed.

- [ ] **Step 10: Commit**

```bash
git add app/Http/Resources/GoodsOut/ app/Http/Controllers/GoodsOut/GoodsOutProductController.php routes/goods-out.php tests/Feature/GoodsOut/GoodsOutProductTest.php
git commit -m "feat: goods out product line items with polymorphic saleable (Product or Article)"
```

---

## Final Verification

- [ ] Run the full suite one last time:

```bash
php artisan test
```
Expected: **163 passed**.

- [ ] Summary of new test counts by task:
  - Task 2 (Production Settings): +14 → 124 total
  - Task 3 (Orders): +7 → 131 total
  - Task 4 (Shifts Core): +10 → 141 total
  - Task 5 (Shift Sub-Resources): +17 → 158 total
  - Task 6 (Goods Out Products): +5 → 163 total
