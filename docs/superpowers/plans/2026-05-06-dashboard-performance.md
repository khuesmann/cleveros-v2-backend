# Dashboard Performance Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace 6 sequential per-resource API calls on the dashboard with a single `/api/dashboard` endpoint returning all counts, and lazy-load the production schedule so the page renders without blocking on it.

**Architecture:** A new `DashboardController` runs 5 parallel `COUNT(*)` queries (warehouses, goods-in, goods-out, orders, employees) and returns them as a single JSON object. The frontend replaces 6 `useAsyncData` calls with one, and adds `lazy: true` to the schedule fetch so the page is interactive immediately.

**Tech Stack:** Laravel 12 (PHP), Nuxt 4 (Vue 3, TypeScript), SQLite per-tenant

---

### Task 1: Create DashboardController

**Files:**
- Create: `app/Http/Controllers/DashboardController.php`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/DashboardTest.php`:

```php
<?php

namespace Tests\Feature;

use App\Models\Central\Tenant;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\GoodsIn;
use App\Models\GoodsOut;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $token;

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
        });
    }

    private function asManager(): static
    {
        return $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}");
    }

    public function test_returns_all_counts(): void
    {
        $this->tenant->run(function () {
            $position = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1500]);
            Employee::create(['first_name' => 'Anna', 'last_name' => 'M', 'position_id' => $position->id]);
            Employee::create(['first_name' => 'Bob',  'last_name' => 'K', 'position_id' => $position->id]);
        });

        $this->asManager()->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonStructure(['warehouses', 'goods_in', 'goods_out', 'orders', 'employees'])
            ->assertJsonPath('employees', 2);
    }

    public function test_counts_reflect_actual_records(): void
    {
        $this->asManager()->getJson('/api/dashboard')
            ->assertStatus(200)
            ->assertJsonPath('warehouses', 0)
            ->assertJsonPath('goods_in', 0)
            ->assertJsonPath('goods_out', 0)
            ->assertJsonPath('orders', 0)
            ->assertJsonPath('employees', 0);
    }

    public function test_requires_authentication(): void
    {
        $this->withHeader('X-Tenant', 'test')
            ->getJson('/api/dashboard')
            ->assertStatus(401);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/DashboardTest.php
```

Expected: FAIL — route not found (404).

- [ ] **Step 3: Create the controller**

Create `app/Http/Controllers/DashboardController.php`:

```php
<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\GoodsIn;
use App\Models\GoodsOut;
use App\Models\Order;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'warehouses' => Warehouse::count(),
            'goods_in'   => GoodsIn::count(),
            'goods_out'  => GoodsOut::count(),
            'orders'     => Order::count(),
            'employees'  => Employee::count(),
        ]);
    }
}
```

- [ ] **Step 4: Register the route**

In `routes/api.php`, add a `dashboard.php` include inside the `tenancy` middleware group, alongside the other route groups:

```php
Route::middleware(['tenancy'])->group(function () {
    Route::prefix('auth')->group(base_path('routes/auth.php'));
    Route::group([], base_path('routes/settings.php'));
    Route::group([], base_path('routes/goods-in.php'));
    Route::group([], base_path('routes/goods-out.php'));
    Route::group([], base_path('routes/orders.php'));
    Route::group([], base_path('routes/shifts.php'));
    Route::group([], base_path('routes/evaluation.php'));
    Route::group([], base_path('routes/dashboard.php'));  // add this line
});
```

Create `routes/dashboard.php`:

```php
<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'role:manager,admin,pro'])
    ->get('dashboard', DashboardController::class);
```

- [ ] **Step 5: Run tests to confirm they pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/DashboardTest.php
```

Expected: 3 tests, 3 passed.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/DashboardController.php routes/dashboard.php routes/api.php tests/Feature/DashboardTest.php
git commit -m "feat: add /api/dashboard endpoint with aggregated counts"
```

---

### Task 2: Update frontend to use single dashboard fetch + lazy schedule

**Files:**
- Modify: `frontend/app/pages/index.vue`

- [ ] **Step 1: Replace the 6 count fetches with one**

In `frontend/app/pages/index.vue`, replace the setup wizard goods-in fetch and the entire Overview stats block:

**Remove** these lines (lines ~31–48):

```ts
const { data: goodsInData } = await useAsyncData("goods-in-check", () =>
  api.get<{ data: any[]; meta: { total: number } }>("/api/goods-in"),
);
const hasGoodsIn = computed(() => (goodsInData.value?.meta?.total ?? 0) > 0);

// ─── Overview stats ───────────────────────────────────────────────────────────

const { data: goodsOutData } = await useAsyncData("goods-out-count", () =>
  api.get<{ data: any[]; meta: { total: number } }>("/api/goods-out"),
);

const { data: ordersData } = await useAsyncData("orders-count", () =>
  api.get<{ data: any[]; meta: { total: number } }>("/api/orders"),
);

const { data: employeesData } = await useAsyncData("employees-count", () =>
  api.get<{ data: any[]; meta: { total: number } }>("/api/settings/employees"),
);
```

**Replace with:**

```ts
const { data: goodsInData } = await useAsyncData("goods-in-check", () =>
  api.get<{ data: any[] }>("/api/goods-in"),
);
const hasGoodsIn = computed(() => (goodsInData.value?.data?.length ?? 0) > 0);

// ─── Overview stats ───────────────────────────────────────────────────────────

type DashboardCounts = {
  warehouses: number;
  goods_in: number;
  goods_out: number;
  orders: number;
  employees: number;
};

const { data: dashboardCounts } = await useAsyncData("dashboard-counts", () =>
  api.get<DashboardCounts>("/api/dashboard"),
);
```

- [ ] **Step 2: Make the schedule fetch lazy**

Find the schedule fetch (currently `await useAsyncData("dashboard-schedule", ...)`):

```ts
const { data: scheduleData, refresh: refreshSchedule } = await useAsyncData(
  "dashboard-schedule",
  () =>
    api.get<{ data: any[] }>(
      `/api/shifts?from=${toDateString(weekStart.value)}&to=${toDateString(weekEnd.value)}`,
    ),
);
```

Change `await useAsyncData` to `useAsyncData` with the `lazy` option:

```ts
const { data: scheduleData, refresh: refreshSchedule } = useAsyncData(
  "dashboard-schedule",
  () =>
    api.get<{ data: any[] }>(
      `/api/shifts?from=${toDateString(weekStart.value)}&to=${toDateString(weekEnd.value)}`,
    ),
  { lazy: true },
);
```

- [ ] **Step 3: Update the Overview tiles in the template**

Replace the 5 tile `<NuxtLink>` blocks in the `grid` div with:

```html
<div class="grid grid-cols-3 gap-4">
  <NuxtLink
    to="/settings/warehouses"
    class="bg-white border border-slate-200 rounded-xl p-5 hover:border-blue-300 transition-colors"
  >
    <div class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Warehouses</div>
    <div class="text-2xl font-bold text-slate-900">{{ dashboardCounts?.warehouses ?? 0 }}</div>
  </NuxtLink>
  <NuxtLink
    to="/goods-in"
    class="bg-white border border-slate-200 rounded-xl p-5 hover:border-blue-300 transition-colors"
  >
    <div class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Goods In</div>
    <div class="text-2xl font-bold text-slate-900">{{ dashboardCounts?.goods_in ?? 0 }}</div>
  </NuxtLink>
  <NuxtLink
    to="/goods-out"
    class="bg-white border border-slate-200 rounded-xl p-5 hover:border-blue-300 transition-colors"
  >
    <div class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Goods Out</div>
    <div class="text-2xl font-bold text-slate-900">{{ dashboardCounts?.goods_out ?? 0 }}</div>
  </NuxtLink>
  <NuxtLink
    to="/orders"
    class="bg-white border border-slate-200 rounded-xl p-5 hover:border-blue-300 transition-colors"
  >
    <div class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Orders</div>
    <div class="text-2xl font-bold text-slate-900">{{ dashboardCounts?.orders ?? 0 }}</div>
  </NuxtLink>
  <NuxtLink
    to="/settings/employees"
    class="bg-white border border-slate-200 rounded-xl p-5 hover:border-blue-300 transition-colors"
  >
    <div class="text-xs font-medium text-slate-400 uppercase tracking-wide mb-1">Employees</div>
    <div class="text-2xl font-bold text-slate-900">{{ dashboardCounts?.employees ?? 0 }}</div>
  </NuxtLink>
</div>
```

- [ ] **Step 4: Add a loading skeleton for the schedule**

Wrap the production schedule days in a pending state. Find the `<!-- Days -->` comment block and add a skeleton above the existing `<div class="space-y-2">`:

```html
<!-- Loading skeleton -->
<div v-if="!scheduleData" class="space-y-2">
  <div v-for="n in 7" :key="n" class="bg-white border border-slate-200 rounded-xl overflow-hidden">
    <div class="px-5 py-2.5 bg-slate-50 border-b border-slate-100">
      <div class="h-4 w-40 bg-slate-200 rounded animate-pulse" />
    </div>
    <div class="px-5 py-3">
      <div class="h-3 w-24 bg-slate-100 rounded animate-pulse" />
    </div>
  </div>
</div>

<!-- Days -->
<div v-else class="space-y-2">
  ... (existing day rendering stays here, unchanged) ...
</div>
```

- [ ] **Step 5: Verify the page loads correctly in the browser**

Start the dev server if not already running and open the dashboard. Confirm:
- The 5 stat tiles show correct counts immediately on load
- The production schedule shows a skeleton then fills in
- No console errors

- [ ] **Step 6: Commit**

```bash
git add frontend/app/pages/index.vue
git commit -m "perf: replace 6 dashboard fetches with single /api/dashboard call, lazy-load schedule"
```
