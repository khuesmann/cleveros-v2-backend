# Shift Labor Cost Caching Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Store a calculated `labor_cost` (integer cents) on `shift_items` the moment a shift is marked completed, so `EvaluationCostService` reads the cached value instead of re-deriving it from employee rows.

**Architecture:** A new `labor_cost` nullable integer column is added to `shift_items`. The existing `EvaluationCostService::computeLaborCost()` method is made public and called inside the `advance` controller transaction when transitioning to `completed`. The evaluation service prefers the stored value and only falls back to live calculation when the column is null (in-progress shifts or unbackfilled historical rows). A dedicated artisan command backfills all completed shifts.

**Tech Stack:** Laravel 12, PHP 8.3, MySQL, PHPUnit (Feature tests with SQLite in-memory via `RefreshDatabase`).

---

## File Map

| Action | File | What changes |
|--------|------|-------------|
| Create | `database/migrations/tenant/2026_06_02_100000_add_labor_cost_to_shift_items_table.php` | new nullable `labor_cost` column |
| Modify | `app/Models/ShiftItem.php` | add `labor_cost` to `$fillable` and `$casts` |
| Modify | `app/Services/EvaluationCostService.php` | make `computeLaborCost` public; use stored value in `computeShiftCosts` |
| Modify | `app/Http/Controllers/Shifts/ShiftItemController.php` | call service + store on `completed` transition |
| Modify | `app/Http/Resources/Shifts/ShiftItemResource.php` | expose `labor_cost` in API response |
| Create | `app/Console/Commands/BackfillShiftLaborCosts.php` | one-shot backfill for existing completed shifts |
| Modify | `tests/Feature/Shifts/ShiftItemTest.php` | assert `labor_cost` stored on advance-to-completed |
| Modify | `tests/Feature/Evaluation/EvaluationCostServiceTest.php` | assert stored value is used; assert fallback works |

---

### Task 1: Migration — add `labor_cost` column

**Files:**
- Create: `database/migrations/tenant/2026_06_02_100000_add_labor_cost_to_shift_items_table.php`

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
        Schema::table('shift_items', function (Blueprint $table) {
            $table->unsignedBigInteger('labor_cost')->nullable()->after('total_costs');
        });
    }

    public function down(): void
    {
        Schema::table('shift_items', function (Blueprint $table) {
            $table->dropColumn('labor_cost');
        });
    }
};
```

- [ ] **Step 2: Run migration**

```bash
cd /projects/clever-os-v2
php artisan tenants:migrate --tenants=ht
```

Expected: `Migrating: 2026_06_02_100000_add_labor_cost_to_shift_items_table` then `Migrated`.

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_06_02_100000_add_labor_cost_to_shift_items_table.php
git commit -m "feat: add labor_cost column to shift_items"
```

---

### Task 2: Model — add `labor_cost` to `ShiftItem`

**Files:**
- Modify: `app/Models/ShiftItem.php`

- [ ] **Step 1: Add to `$fillable` and `$casts`**

In `app/Models/ShiftItem.php`, add `'labor_cost'` to `$fillable` and add the cast:

```php
protected $fillable = [
    'order_id', 'shift_type_id', 'shift_state_id', 'shift_date',
    'mhd', 'charge', 'amount', 'planned_quantity_units',
    'planned_quantity_kg', 'waste_mixture', 'waste_fruits',
    'gas', 'start_time', 'total_costs', 'labor_cost',
];

protected $casts = [
    'shift_date'          => 'date',
    'mhd'                 => 'date',
    'total_costs'         => 'array',
    'amount'              => 'float',
    'planned_quantity_kg' => 'float',
    'waste_mixture'       => 'float',
    'waste_fruits'        => 'float',
    'gas'                 => 'float',
    'labor_cost'          => 'integer',
];
```

- [ ] **Step 2: Commit**

```bash
git add app/Models/ShiftItem.php
git commit -m "feat: add labor_cost to ShiftItem fillable and casts"
```

---

### Task 3: Service — make `computeLaborCost` public and use stored value

**Files:**
- Modify: `app/Services/EvaluationCostService.php`

- [ ] **Step 1: Write the failing tests**

In `tests/Feature/Evaluation/EvaluationCostServiceTest.php`, add these two tests inside the class (after the existing tests):

```php
public function test_uses_stored_labor_cost_when_present(): void
{
    $this->tenant->run(function () {
        $shiftType = ShiftType::firstOrCreate(['code' => 'early'], [
            'name' => 'Early', 'start_time' => '06:00', 'end_time' => '14:00', 'break_minutes' => 30,
        ]);
        $scheduledState = ShiftState::firstOrCreate(['code' => 'scheduled'], ['name' => 'Scheduled']);
        $completedState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

        $shift = ShiftItem::create([
            'order_id'       => $this->orderId,
            'shift_type_id'  => $shiftType->id,
            'shift_state_id' => $completedState->id,
            'shift_date'     => '2026-01-01',
            'labor_cost'     => 99900, // €999.00 — pre-stored sentinel value
        ]);

        $shift->load(['order.product', 'orderProducts', 'storedProducts', 'shiftType',
                      'mixtures.entries', 'fruits.entries', 'brines', 'employees.employee.position']);

        $result = $this->service->computeShiftCosts(collect([$shift]))->first();

        $this->assertSame(99900, $result['labor_cost']);
    });
}

public function test_falls_back_to_live_calculation_when_labor_cost_null(): void
{
    $this->tenant->run(function () {
        $shiftType      = ShiftType::firstOrCreate(['code' => 'early'], [
            'name' => 'Early', 'start_time' => '06:00', 'end_time' => '14:00', 'break_minutes' => 30,
        ]);
        $completedState = ShiftState::firstOrCreate(['code' => 'completed'], ['name' => 'Completed']);

        $position = EmployeePosition::create(['name' => 'Operator', 'hourly_rate' => 2000]); // €20/h
        $employee = Employee::create(['name' => 'Test Worker', 'shift_position_id' => $position->id]);
        $workStepType = WorkStepType::create(['name' => 'Filling']);
        $workStep     = WorkStep::create(['name' => 'Fill', 'work_step_type_id' => $workStepType->id]);

        $shift = ShiftItem::create([
            'order_id'       => $this->orderId,
            'shift_type_id'  => $shiftType->id,
            'shift_state_id' => $completedState->id,
            'shift_date'     => '2026-01-01',
            'labor_cost'     => null, // no stored value
        ]);

        // 2 hours worked, no break → 2 × 2000 = 4000 cents
        ShiftEmployee::create([
            'shift_item_id' => $shift->id,
            'employee_id'   => $employee->id,
            'work_step_id'  => $workStep->id,
            'start_time'    => '08:00',
            'end_time'      => '10:00',
            'break_minutes' => 0,
        ]);

        $shift->load(['order.product', 'orderProducts', 'storedProducts', 'shiftType',
                      'mixtures.entries', 'fruits.entries', 'brines', 'employees.employee.position']);

        $result = $this->service->computeShiftCosts(collect([$shift]))->first();

        $this->assertSame(4000, $result['labor_cost']);
    });
}
```

- [ ] **Step 2: Run tests to verify they fail**

```bash
php artisan test tests/Feature/Evaluation/EvaluationCostServiceTest.php --filter="uses_stored_labor_cost|falls_back_to_live"
```

Expected: both tests FAIL (method visibility / wrong value).

- [ ] **Step 3: Make `computeLaborCost` public and use stored value in `computeShiftCosts`**

In `app/Services/EvaluationCostService.php`:

Change `private function computeLaborCost` → `public function computeLaborCost`.

In `computeShiftCosts`, replace the `$laborCost` line:

```php
// Before:
$laborCost      = $this->computeLaborCost($shift);

// After:
$laborCost      = $shift->labor_cost ?? $this->computeLaborCost($shift);
```

- [ ] **Step 4: Run tests to verify they pass**

```bash
php artisan test tests/Feature/Evaluation/EvaluationCostServiceTest.php --filter="uses_stored_labor_cost|falls_back_to_live"
```

Expected: both PASS.

- [ ] **Step 5: Run the full evaluation test suite to check for regressions**

```bash
php artisan test tests/Feature/Evaluation/
```

Expected: all green.

- [ ] **Step 6: Commit**

```bash
git add app/Services/EvaluationCostService.php tests/Feature/Evaluation/EvaluationCostServiceTest.php
git commit -m "feat: use stored labor_cost in evaluation, fall back to live calc"
```

---

### Task 4: Controller — calculate and store on `completed` transition

**Files:**
- Modify: `app/Http/Controllers/Shifts/ShiftItemController.php`

- [ ] **Step 1: Write the failing test**

In `tests/Feature/Shifts/ShiftItemTest.php`, add this test inside the class:

```php
public function test_labor_cost_is_stored_when_shift_is_completed(): void
{
    $this->tenant->run(function () {
        // Create position + employee + work step
        $position = \App\Models\EmployeePosition::create(['name' => 'Op', 'hourly_rate' => 3000]); // 3000 cents/h
        $employee = \App\Models\Employee::create(['name' => 'Alice', 'shift_position_id' => $position->id]);
        $wsType   = \App\Models\WorkStepType::create(['name' => 'Mix']);
        $ws       = \App\Models\WorkStep::create(['name' => 'Mixing', 'work_step_type_id' => $wsType->id]);

        $shiftId = $this->makeShift(['shift_state_id' => $this->proveStateId]);

        \App\Models\ShiftEmployee::create([
            'shift_item_id' => $shiftId,
            'employee_id'   => $employee->id,
            'work_step_id'  => $ws->id,
            'start_time'    => '06:00',
            'end_time'      => '08:00', // 2 hours, no break → 6000 cents
            'break_minutes' => 0,
        ]);
    });

    $shiftId = $this->tenant->run(fn () => ShiftItem::where('shift_state_id', $this->proveStateId)->first()->id);

    $this->asManager()->postJson("/api/shifts/{$shiftId}/advance");

    $laborCost = $this->tenant->run(fn () => ShiftItem::find($shiftId)->labor_cost);

    $this->assertSame(6000, $laborCost); // 2h × 3000 cents/h
}
```

- [ ] **Step 2: Run the test to verify it fails**

```bash
php artisan test tests/Feature/Shifts/ShiftItemTest.php --filter="labor_cost_is_stored"
```

Expected: FAIL — `labor_cost` is null after advancing.

- [ ] **Step 3: Update the controller**

In `app/Http/Controllers/Shifts/ShiftItemController.php`, inject `EvaluationCostService` and add calculation inside the `completed` block:

Add use statement at the top:
```php
use App\Services\EvaluationCostService;
```

Add constructor injection after the existing class opening:
```php
public function __construct(private EvaluationCostService $laborService) {}
```

Inside the `advance` method, replace the `if ($nextCode === 'completed')` block:

```php
if ($nextCode === 'completed') {
    $allDone = !ShiftItem::where('order_id', $order->id)
        ->whereHas('shiftState', fn ($q) => $q->where('code', '!=', 'completed'))
        ->exists();
    if ($allDone) {
        $order->update(['current_order_state' => 3]);
    }

    $shiftItem->load(['shiftType', 'employees.employee.position']);
    $shiftItem->labor_cost = $this->laborService->computeLaborCost($shiftItem);
    $shiftItem->save();
}
```

- [ ] **Step 4: Run test to verify it passes**

```bash
php artisan test tests/Feature/Shifts/ShiftItemTest.php --filter="labor_cost_is_stored"
```

Expected: PASS.

- [ ] **Step 5: Run full shift test suite**

```bash
php artisan test tests/Feature/Shifts/
```

Expected: all green.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Shifts/ShiftItemController.php tests/Feature/Shifts/ShiftItemTest.php
git commit -m "feat: calculate and store labor_cost on shift completion"
```

---

### Task 5: Resource — expose `labor_cost` in API response

**Files:**
- Modify: `app/Http/Resources/Shifts/ShiftItemResource.php`

- [ ] **Step 1: Add `labor_cost` to the resource**

Find the `toArray` method in `app/Http/Resources/Shifts/ShiftItemResource.php` and add:

```php
'labor_cost' => $this->labor_cost,
```

Place it next to `total_costs` or at the end of the array — wherever that is in the existing file.

- [ ] **Step 2: Commit**

```bash
git add app/Http/Resources/Shifts/ShiftItemResource.php
git commit -m "feat: expose labor_cost in ShiftItemResource"
```

---

### Task 6: Backfill command for existing completed shifts

**Files:**
- Create: `app/Console/Commands/BackfillShiftLaborCosts.php`

- [ ] **Step 1: Create the command**

```php
<?php

namespace App\Console\Commands;

use App\Models\Central\Tenant;
use App\Models\ShiftItem;
use App\Services\EvaluationCostService;
use Illuminate\Console\Command;

class BackfillShiftLaborCosts extends Command
{
    protected $signature   = 'shift:backfill-labor-costs {tenant : Tenant ID}';
    protected $description = 'Backfill labor_cost for all completed shifts that have none stored';

    public function handle(EvaluationCostService $service): int
    {
        $tenant = Tenant::find($this->argument('tenant'));

        if (!$tenant) {
            $this->error("Tenant '{$this->argument('tenant')}' not found.");
            return self::FAILURE;
        }

        tenancy()->initialize($tenant);

        $query = ShiftItem::with(['shiftType', 'employees.employee.position'])
            ->whereHas('shiftState', fn ($q) => $q->where('code', 'completed'))
            ->whereNull('labor_cost');

        $total   = $query->count();
        $updated = 0;

        $this->info("Backfilling {$total} completed shifts…");
        $bar = $this->output->createProgressBar($total);

        $query->chunkById(200, function ($shifts) use ($service, &$updated, $bar) {
            foreach ($shifts as $shift) {
                $shift->labor_cost = $service->computeLaborCost($shift);
                $shift->save();
                $updated++;
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine();
        $this->info("Done. Updated {$updated} shifts.");

        return self::SUCCESS;
    }
}
```

- [ ] **Step 2: Run the backfill against the ht tenant**

```bash
cd /projects/clever-os-v2
php artisan shift:backfill-labor-costs ht
```

Expected: progress bar, then "Done. Updated N shifts."

- [ ] **Step 3: Verify a sample**

```bash
php artisan tinker --execute="
tenancy()->initialize(\App\Models\Central\Tenant::find('ht'));
echo 'With labor_cost: ' . \App\Models\ShiftItem::whereNotNull('labor_cost')->count() . PHP_EOL;
echo 'Null labor_cost (completed): ' . \App\Models\ShiftItem::whereNull('labor_cost')
    ->where('shift_state_id', \DB::table('shift_states')->where('code','completed')->value('id'))
    ->count() . PHP_EOL;
"
```

Expected: "Null labor_cost (completed): 0".

- [ ] **Step 4: Commit**

```bash
git add app/Console/Commands/BackfillShiftLaborCosts.php
git commit -m "feat: add BackfillShiftLaborCosts artisan command"
```

---

## Self-Review

**Spec coverage:**
- ✅ New `labor_cost` column on `shift_items`
- ✅ Calculated on `completed` transition in `advance` controller
- ✅ Uses employee times with shift-type fallback (inherited from existing `computeLaborCost`)
- ✅ `EvaluationCostService` uses stored value, falls back for null
- ✅ Backfill for historical completed shifts
- ✅ Exposed in API resource

**Placeholder scan:** None found — all steps contain full code.

**Type consistency:** `labor_cost` is `integer` (cents) throughout — model cast, migration column type, service return type, resource field.
