# Admin Dashboard Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build a Blade + Alpine.js super-admin panel at `/admin` that replaces the Laravel welcome page, with session auth against a central `admins` table and full tenant management.

**Architecture:** Web routes loaded in the `web` middleware group from `routes/admin.php`; session auth uses a custom `admin` guard pointing at the `admins` table in the central SQLite DB. The dashboard page is a single Blade view with one Alpine.js component that fetches all data from `/admin/api/*` JSON endpoints.

**Tech Stack:** Laravel 13, Blade, Alpine.js 3 (CDN), Tailwind CSS (CDN), stancl/tenancy v3, SQLite

---

## File Map

| File | Action | Purpose |
|------|--------|---------|
| `database/migrations/2026_04_28_000001_create_admins_table.php` | create | central admins table |
| `app/Models/Admin.php` | create | Authenticatable model for central admins table |
| `config/auth.php` | modify | add `admin` guard + `admins` provider |
| `bootstrap/app.php` | modify | load admin routes as web group + exception redirect |
| `database/seeders/AdminSeeder.php` | create | upserts master admin from ADMIN_EMAIL/ADMIN_PASSWORD env |
| `database/seeders/DatabaseSeeder.php` | modify | call AdminSeeder |
| `app/Console/Commands/AdminCreate.php` | create | `php artisan admin:create email password` |
| `routes/admin.php` | create | all /admin routes |
| `app/Http/Controllers/Admin/AdminLoginController.php` | create | showLogin, login, logout |
| `app/Http/Controllers/Admin/AdminDashboardController.php` | create | index — returns dashboard Blade |
| `app/Http/Controllers/Admin/AdminApiController.php` | create | stats, tenants, store, destroy, token, tenantStats |
| `resources/views/admin/login.blade.php` | create | standalone login form |
| `resources/views/admin/layout.blade.php` | create | top nav shell |
| `resources/views/admin/dashboard.blade.php` | create | Alpine.js tenant dashboard |
| `tests/Feature/Admin/AdminAuthTest.php` | create | auth flow tests |
| `tests/Feature/Admin/AdminApiTest.php` | create | API endpoint tests |

---

### Task 1: Admin model, migration, and auth guard

**Files:**
- Create: `database/migrations/2026_04_28_000001_create_admins_table.php`
- Create: `app/Models/Admin.php`
- Modify: `config/auth.php`
- Modify: `bootstrap/app.php`
- Create: `tests/Feature/Admin/AdminAuthTest.php`

- [ ] **Step 1: Write the failing tests**

Create `tests/Feature/Admin/AdminAuthTest.php`:

```php
<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_model_can_be_created_and_retrieved(): void
    {
        $admin = Admin::create([
            'email'    => 'admin@test.com',
            'password' => bcrypt('password'),
        ]);

        $this->assertDatabaseHas('admins', ['email' => 'admin@test.com']);
        $this->assertNotNull(Admin::find($admin->id));
    }

    public function test_admin_guard_can_authenticate(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $result = Auth::guard('admin')->attempt([
            'email'    => 'admin@test.com',
            'password' => 'password',
        ]);

        $this->assertTrue($result);
    }

    public function test_admin_guard_rejects_wrong_password(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('correct')]);

        $result = Auth::guard('admin')->attempt([
            'email'    => 'admin@test.com',
            'password' => 'wrong',
        ]);

        $this->assertFalse($result);
    }

    public function test_login_page_is_accessible(): void
    {
        $this->get('/admin/login')->assertStatus(200);
    }

    public function test_admin_dashboard_redirects_to_admin_login_when_not_authed(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_admin_can_login_via_form(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $this->post('/admin/login', ['email' => 'admin@test.com', 'password' => 'password'])
             ->assertRedirect('/admin');

        $this->assertAuthenticatedAs(Admin::first(), 'admin');
    }

    public function test_login_fails_with_wrong_credentials(): void
    {
        Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('correct')]);

        $this->post('/admin/login', ['email' => 'admin@test.com', 'password' => 'wrong'])
             ->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }

    public function test_admin_can_logout(): void
    {
        $admin = Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $this->actingAs($admin, 'admin')
             ->post('/admin/logout')
             ->assertRedirect('/admin/login');

        $this->assertGuest('admin');
    }

    public function test_login_page_redirects_to_dashboard_if_already_authed(): void
    {
        $admin = Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('password')]);

        $this->actingAs($admin, 'admin')
             ->get('/admin/login')
             ->assertRedirect('/admin');
    }
}
```

- [ ] **Step 2: Run tests — verify they all fail**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminAuthTest.php 2>&1 | tail -20
```

Expected: errors about missing `Admin` class or missing `admins` table.

- [ ] **Step 3: Create the admins migration**

Create `database/migrations/2026_04_28_000001_create_admins_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admins');
    }
};
```

- [ ] **Step 4: Create the Admin model**

Create `app/Models/Admin.php`:

```php
<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

class Admin extends Authenticatable
{
    protected $connection = 'sqlite';

    protected $fillable = ['email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['password' => 'hashed'];
}
```

- [ ] **Step 5: Add admin guard and provider to config/auth.php**

Open `config/auth.php`. Replace the `guards` array:

```php
'guards' => [
    'web' => [
        'driver'   => 'session',
        'provider' => 'users',
    ],
    'admin' => [
        'driver'   => 'session',
        'provider' => 'admins',
    ],
],
```

Replace the `providers` array:

```php
'providers' => [
    'users' => [
        'driver' => 'eloquent',
        'model'  => env('AUTH_MODEL', \App\Models\User::class),
    ],
    'admins' => [
        'driver' => 'eloquent',
        'model'  => \App\Models\Admin::class,
    ],
],
```

- [ ] **Step 6: Create routes/admin.php (stub — full implementation in Task 3)**

Create `routes/admin.php`:

```php
<?php

use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::get('login', [AdminLoginController::class, 'showLogin'])->name('admin.login');
    Route::post('login', [AdminLoginController::class, 'login']);

    Route::middleware('auth:admin')->group(function () {
        Route::post('logout', [AdminLoginController::class, 'logout']);
        Route::get('/', [AdminDashboardController::class, 'index']);

        Route::prefix('api')->group(function () {
            Route::get('stats', [AdminApiController::class, 'stats']);
            Route::get('tenants', [AdminApiController::class, 'tenants']);
            Route::post('tenants', [AdminApiController::class, 'store']);
            Route::delete('tenants/{id}', [AdminApiController::class, 'destroy']);
            Route::get('tenants/{id}/token', [AdminApiController::class, 'token']);
            Route::get('tenants/{id}/stats', [AdminApiController::class, 'tenantStats']);
        });
    });
});
```

- [ ] **Step 7: Load admin routes and configure exception redirect in bootstrap/app.php**

Open `bootstrap/app.php`. Replace the full file content:

```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            Route::middleware('api')
                ->group(base_path('routes/central.php'));
            Route::middleware('web')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'tenancy' => \App\Http\Middleware\InitializeTenancyBySubdomainOrHeader::class,
            'role'    => \App\Http\Middleware\CheckRole::class,
            'central' => \App\Http\Middleware\CheckCentralKey::class,
        ]);

        $middleware->prependToPriorityList(
            \App\Http\Middleware\InitializeTenancyBySubdomainOrHeader::class,
            \Illuminate\Auth\Middleware\Authenticate::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            if (str_starts_with($request->path(), 'admin')) {
                return redirect()->route('admin.login');
            }
        });
    })->create();
```

- [ ] **Step 8: Create stub controllers so routes resolve**

Create `app/Http/Controllers/Admin/AdminLoginController.php` (stub — full implementation in Task 3):

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminLoginController extends Controller
{
    public function showLogin()
    {
        if (Auth::guard('admin')->check()) {
            return redirect('/admin');
        }
        return view('admin.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if (!Auth::guard('admin')->attempt($credentials)) {
            return back()->withErrors(['email' => 'Invalid credentials.'])->withInput();
        }

        $request->session()->regenerate();
        return redirect('/admin');
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('admin.login');
    }
}
```

Create `app/Http/Controllers/Admin/AdminDashboardController.php` (stub):

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

class AdminDashboardController extends Controller
{
    public function index()
    {
        return view('admin.dashboard');
    }
}
```

Create `app/Http/Controllers/Admin/AdminApiController.php` (stub — will be expanded in Tasks 4–5):

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class AdminApiController extends Controller
{
    public function stats(): JsonResponse       { return response()->json([]); }
    public function tenants(): JsonResponse     { return response()->json([]); }
    public function store(): JsonResponse       { return response()->json([], 201); }
    public function destroy(string $id): JsonResponse { return response()->json(null, 204); }
    public function token(string $id): JsonResponse   { return response()->json([]); }
    public function tenantStats(string $id): JsonResponse { return response()->json([]); }
}
```

- [ ] **Step 9: Create stub Blade views so routes render**

Create `resources/views/admin/login.blade.php` (stub — full markup in Task 3):

```blade
<!DOCTYPE html>
<html><head><title>Admin Login</title></head>
<body>
<form method="POST" action="/admin/login">@csrf
    <input name="email" type="email">
    <input name="password" type="password">
    <button type="submit">Login</button>
</form>
</body></html>
```

Create `resources/views/admin/layout.blade.php` (stub — full markup in Task 6):

```blade
<!DOCTYPE html>
<html><head><title>CleverOS Admin</title></head>
<body>@yield('content')</body></html>
```

Create `resources/views/admin/dashboard.blade.php` (stub — full markup in Task 6):

```blade
@extends('admin.layout')
@section('content')<p>Dashboard</p>@endsection
```

- [ ] **Step 10: Run tests — verify they pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminAuthTest.php 2>&1 | tail -20
```

Expected: all 8 tests pass.

- [ ] **Step 11: Run full suite to check for regressions**

```bash
cd /projects/clever-os-v2 && php artisan test 2>&1 | tail -10
```

Expected: all existing tests still pass (165+8 total).

- [ ] **Step 12: Commit**

```bash
git add database/migrations/2026_04_28_000001_create_admins_table.php \
        app/Models/Admin.php \
        config/auth.php \
        bootstrap/app.php \
        routes/admin.php \
        app/Http/Controllers/Admin/AdminLoginController.php \
        app/Http/Controllers/Admin/AdminDashboardController.php \
        app/Http/Controllers/Admin/AdminApiController.php \
        resources/views/admin/login.blade.php \
        resources/views/admin/layout.blade.php \
        resources/views/admin/dashboard.blade.php \
        tests/Feature/Admin/AdminAuthTest.php
git commit -m "feat: admin auth scaffold — guard, model, migration, routes"
```

---

### Task 2: AdminSeeder and admin:create command

**Files:**
- Create: `database/seeders/AdminSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Create: `app/Console/Commands/AdminCreate.php`
- Modify: `.env.example`

- [ ] **Step 1: Write the failing tests**

Add to `tests/Feature/Admin/AdminAuthTest.php` (inside the class, after existing tests):

```php
public function test_admin_seeder_creates_admin_from_env(): void
{
    putenv('ADMIN_EMAIL=master@example.com');
    putenv('ADMIN_PASSWORD=masterpass123');

    $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);

    $this->assertDatabaseHas('admins', ['email' => 'master@example.com']);

    putenv('ADMIN_EMAIL');
    putenv('ADMIN_PASSWORD');
}

public function test_admin_seeder_is_idempotent(): void
{
    putenv('ADMIN_EMAIL=master@example.com');
    putenv('ADMIN_PASSWORD=masterpass123');

    $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);
    $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);

    $this->assertDatabaseCount('admins', 1);

    putenv('ADMIN_EMAIL');
    putenv('ADMIN_PASSWORD');
}

public function test_admin_seeder_skips_when_env_not_set(): void
{
    putenv('ADMIN_EMAIL');
    putenv('ADMIN_PASSWORD');

    $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\AdminSeeder']);

    $this->assertDatabaseCount('admins', 0);
}

public function test_admin_create_command_creates_admin(): void
{
    $this->artisan('admin:create', ['email' => 'new@test.com', 'password' => 'pass123'])
         ->assertExitCode(0);

    $this->assertDatabaseHas('admins', ['email' => 'new@test.com']);
}

public function test_admin_create_command_fails_on_duplicate_email(): void
{
    Admin::create(['email' => 'existing@test.com', 'password' => bcrypt('pass')]);

    $this->artisan('admin:create', ['email' => 'existing@test.com', 'password' => 'pass123'])
         ->assertExitCode(1);

    $this->assertDatabaseCount('admins', 1);
}
```

- [ ] **Step 2: Run tests — verify new tests fail**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminAuthTest.php 2>&1 | tail -20
```

Expected: 5 new tests fail (AdminSeeder and AdminCreate not yet implemented).

- [ ] **Step 3: Create AdminSeeder**

Create `database/seeders/AdminSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email    = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (!$email || !$password) {
            $this->command?->warn('ADMIN_EMAIL or ADMIN_PASSWORD not set — skipping admin seeder.');
            return;
        }

        Admin::updateOrCreate(
            ['email' => $email],
            ['password' => Hash::make($password)],
        );
    }
}
```

- [ ] **Step 4: Call AdminSeeder from DatabaseSeeder**

Open `database/seeders/DatabaseSeeder.php`. Replace the `run()` method body:

```php
public function run(): void
{
    $this->call(AdminSeeder::class);
}
```

- [ ] **Step 5: Create admin:create Artisan command**

Create `app/Console/Commands/AdminCreate.php`:

```php
<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class AdminCreate extends Command
{
    protected $signature   = 'admin:create {email} {password}';
    protected $description = 'Create a super-admin account';

    public function handle(): int
    {
        $email    = $this->argument('email');
        $password = $this->argument('password');

        if (Admin::where('email', $email)->exists()) {
            $this->error("Admin with email {$email} already exists.");
            return self::FAILURE;
        }

        Admin::create([
            'email'    => $email,
            'password' => Hash::make($password),
        ]);

        $this->info("Admin {$email} created.");
        return self::SUCCESS;
    }
}
```

- [ ] **Step 6: Add env vars to .env.example**

Open `.env.example`. Find the `APP_KEY=` line and add after it:

```
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=changeme
```

- [ ] **Step 7: Run tests — verify all pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminAuthTest.php 2>&1 | tail -20
```

Expected: all 13 tests pass.

- [ ] **Step 8: Run full suite**

```bash
cd /projects/clever-os-v2 && php artisan test 2>&1 | tail -10
```

Expected: all tests pass.

- [ ] **Step 9: Commit**

```bash
git add database/seeders/AdminSeeder.php \
        database/seeders/DatabaseSeeder.php \
        app/Console/Commands/AdminCreate.php \
        .env.example \
        tests/Feature/Admin/AdminAuthTest.php
git commit -m "feat: admin seeder and admin:create artisan command"
```

---

### Task 3: Admin API — stats and tenant list

**Files:**
- Modify: `app/Http/Controllers/Admin/AdminApiController.php`
- Create: `tests/Feature/Admin/AdminApiTest.php`

- [ ] **Step 1: Write failing tests**

Create `tests/Feature/Admin/AdminApiTest.php`:

```php
<?php

namespace Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\Central\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        collect(glob(database_path('tenant*')))->each(fn ($path) => @unlink($path));
        $this->admin = Admin::create(['email' => 'admin@test.com', 'password' => bcrypt('pass')]);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class);
    }

    // --- stats ---

    public function test_stats_requires_admin_auth(): void
    {
        $this->getJson('/admin/api/stats')->assertStatus(302); // redirects to login
    }

    public function test_stats_returns_zero_counts_with_no_tenants(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/stats')
             ->assertStatus(200)
             ->assertJson(['total_tenants' => 0, 'new_this_month' => 0]);
    }

    public function test_stats_counts_all_tenants(): void
    {
        Tenant::create(['id' => 'a', 'name' => 'A']);
        Tenant::create(['id' => 'b', 'name' => 'B']);

        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/stats')
             ->assertJsonPath('total_tenants', 2);
    }

    // --- tenants list ---

    public function test_tenants_requires_admin_auth(): void
    {
        $this->getJson('/admin/api/tenants')->assertStatus(302);
    }

    public function test_tenants_returns_empty_array_with_no_tenants(): void
    {
        $this->actingAs($this->admin, 'admin')
             ->getJson('/admin/api/tenants')
             ->assertStatus(200)
             ->assertJson([]);
    }

    public function test_tenants_returns_list_with_correct_shape(): void
    {
        Tenant::create(['id' => 'acme', 'name' => 'Acme Corp']);

        $response = $this->actingAs($this->admin, 'admin')
                         ->getJson('/admin/api/tenants');

        $response->assertStatus(200)
                 ->assertJsonStructure([['id', 'name', 'domain', 'created_at', 'db_ok']])
                 ->assertJsonPath('0.id', 'acme')
                 ->assertJsonPath('0.name', 'Acme Corp')
                 ->assertJsonPath('0.db_ok', true); // CreateDatabase job ran via event
    }
}
```

- [ ] **Step 2: Run tests — verify new tests fail correctly**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminApiTest.php 2>&1 | tail -20
```

Expected: `test_stats_returns_zero_counts_with_no_tenants` and `test_tenants_returns_empty_array_with_no_tenants` may pass (stubs return `[]`), but `test_stats_counts_all_tenants` and `test_tenants_returns_list_with_correct_shape` fail.

- [ ] **Step 3: Implement stats() and tenants() in AdminApiController**

Open `app/Http/Controllers/Admin/AdminApiController.php`. Replace the full file:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\ShiftItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminApiController extends Controller
{
    public function stats(): JsonResponse
    {
        return response()->json([
            'total_tenants'  => Tenant::count(),
            'new_this_month' => Tenant::where('created_at', '>=', now()->startOfMonth())->count(),
        ]);
    }

    public function tenants(): JsonResponse
    {
        $tenants = Tenant::with('domains')->get()->map(fn (Tenant $tenant) => [
            'id'         => $tenant->id,
            'name'       => $tenant->name,
            'domain'     => optional($tenant->domains->first())->domain,
            'created_at' => $tenant->created_at,
            'db_ok'      => file_exists(database_path('tenant' . $tenant->id)),
        ]);

        return response()->json($tenants);
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json([], 201);
    }

    public function destroy(string $id): JsonResponse
    {
        return response()->json(null, 204);
    }

    public function token(string $id): JsonResponse
    {
        return response()->json([]);
    }

    public function tenantStats(string $id): JsonResponse
    {
        return response()->json([]);
    }
}
```

- [ ] **Step 4: Run tests — verify they pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminApiTest.php 2>&1 | tail -20
```

Expected: all 7 tests pass.

- [ ] **Step 5: Run full suite**

```bash
cd /projects/clever-os-v2 && php artisan test 2>&1 | tail -10
```

Expected: all tests pass.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Admin/AdminApiController.php \
        tests/Feature/Admin/AdminApiTest.php
git commit -m "feat: admin API stats and tenant list endpoints"
```

---

### Task 4: Admin API — store, destroy, token, tenantStats

**Files:**
- Modify: `app/Http/Controllers/Admin/AdminApiController.php`
- Modify: `tests/Feature/Admin/AdminApiTest.php`

- [ ] **Step 1: Write failing tests**

Add these tests to `tests/Feature/Admin/AdminApiTest.php` (inside the class, after existing tests):

```php
// --- store ---

public function test_store_creates_tenant_and_returns_201(): void
{
    $response = $this->actingAs($this->admin, 'admin')
                     ->postJson('/admin/api/tenants', [
                         'name'   => 'Acme Corp',
                         'domain' => 'acme.localhost',
                     ]);

    $response->assertStatus(201)
             ->assertJsonPath('id', 'acme-corp')
             ->assertJsonPath('name', 'Acme Corp')
             ->assertJsonPath('domain', 'acme.localhost');

    $this->assertDatabaseHas('tenants', ['id' => 'acme-corp', 'name' => 'Acme Corp']);
    $this->assertDatabaseHas('domains', ['domain' => 'acme.localhost']);
}

public function test_store_validates_required_fields(): void
{
    $this->actingAs($this->admin, 'admin')
         ->postJson('/admin/api/tenants', [])
         ->assertStatus(422)
         ->assertJsonStructure(['errors' => ['name', 'domain']]);
}

public function test_store_rejects_duplicate_domain(): void
{
    Tenant::create(['id' => 'first', 'name' => 'First']);
    \App\Models\Central\Domain::create(['domain' => 'taken.localhost', 'tenant_id' => 'first']);

    $this->actingAs($this->admin, 'admin')
         ->postJson('/admin/api/tenants', ['name' => 'Second', 'domain' => 'taken.localhost'])
         ->assertStatus(422)
         ->assertJsonStructure(['errors' => ['domain']]);
}

public function test_store_rejects_duplicate_name(): void
{
    Tenant::create(['id' => 'acme', 'name' => 'Acme']);

    $this->actingAs($this->admin, 'admin')
         ->postJson('/admin/api/tenants', ['name' => 'Acme', 'domain' => 'new.localhost'])
         ->assertStatus(422)
         ->assertJsonStructure(['errors' => ['name']]);
}

// --- destroy ---

public function test_destroy_deletes_tenant(): void
{
    Tenant::create(['id' => 'to-delete', 'name' => 'To Delete']);

    $this->actingAs($this->admin, 'admin')
         ->deleteJson('/admin/api/tenants/to-delete')
         ->assertStatus(204);

    $this->assertDatabaseMissing('tenants', ['id' => 'to-delete']);
}

public function test_destroy_returns_404_for_unknown_tenant(): void
{
    $this->actingAs($this->admin, 'admin')
         ->deleteJson('/admin/api/tenants/nonexistent')
         ->assertStatus(404);
}

// --- token ---

public function test_token_returns_422_when_no_admin_user_in_tenant(): void
{
    Tenant::create(['id' => 'acme', 'name' => 'Acme']);

    $this->actingAs($this->admin, 'admin')
         ->getJson('/admin/api/tenants/acme/token')
         ->assertStatus(422)
         ->assertJsonStructure(['message']);
}

// --- tenantStats ---

public function test_tenant_stats_returns_correct_structure(): void
{
    Tenant::create(['id' => 'acme', 'name' => 'Acme']);

    $this->actingAs($this->admin, 'admin')
         ->getJson('/admin/api/tenants/acme/stats')
         ->assertStatus(200)
         ->assertJson(['users' => 0, 'orders' => 0, 'shifts' => 0]);
}

public function test_tenant_stats_returns_404_for_unknown_tenant(): void
{
    $this->actingAs($this->admin, 'admin')
         ->getJson('/admin/api/tenants/nonexistent/stats')
         ->assertStatus(404);
}
```

- [ ] **Step 2: Run tests — verify new tests fail**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminApiTest.php 2>&1 | tail -20
```

Expected: the 9 new tests fail (stubs return wrong responses).

- [ ] **Step 3: Implement store(), destroy(), token(), tenantStats() in AdminApiController**

Open `app/Http/Controllers/Admin/AdminApiController.php`. Replace the full file:

```php
<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use App\Models\Order;
use App\Models\ShiftItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminApiController extends Controller
{
    public function stats(): JsonResponse
    {
        return response()->json([
            'total_tenants'  => Tenant::count(),
            'new_this_month' => Tenant::where('created_at', '>=', now()->startOfMonth())->count(),
        ]);
    }

    public function tenants(): JsonResponse
    {
        $tenants = Tenant::with('domains')->get()->map(fn (Tenant $tenant) => [
            'id'         => $tenant->id,
            'name'       => $tenant->name,
            'domain'     => optional($tenant->domains->first())->domain,
            'created_at' => $tenant->created_at,
            'db_ok'      => file_exists(database_path('tenant' . $tenant->id)),
        ]);

        return response()->json($tenants);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'   => 'required|string|max:255',
            'domain' => ['required', 'string', Rule::unique('domains', 'domain')],
        ]);

        $id = Str::slug($validated['name']);

        if (Tenant::find($id)) {
            return response()->json(['errors' => ['name' => ['A tenant with this name already exists.']]], 422);
        }

        $tenant = Tenant::create(['id' => $id, 'name' => $validated['name']]);
        $tenant->domains()->create(['domain' => $validated['domain']]);

        return response()->json([
            'id'         => $tenant->id,
            'name'       => $tenant->name,
            'domain'     => $validated['domain'],
            'created_at' => $tenant->created_at,
            'db_ok'      => file_exists(database_path('tenant' . $tenant->id)),
        ], 201);
    }

    public function destroy(string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);
        $tenant->delete();
        return response()->json(null, 204);
    }

    public function token(string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);
        $token  = null;

        $tenant->run(function () use (&$token) {
            $admin = User::whereHas('roles', fn ($q) => $q->where('code', 'admin'))->first();
            if ($admin) {
                $token = $admin->createToken('admin-panel')->plainTextToken;
            }
        });

        if (!$token) {
            return response()->json(['message' => 'No admin user found in this tenant.'], 422);
        }

        return response()->json(['token' => $token]);
    }

    public function tenantStats(string $id): JsonResponse
    {
        $tenant = Tenant::findOrFail($id);
        $stats  = [];

        $tenant->run(function () use (&$stats) {
            $stats = [
                'users'  => User::count(),
                'orders' => Order::count(),
                'shifts' => ShiftItem::count(),
            ];
        });

        return response()->json($stats);
    }
}
```

- [ ] **Step 4: Run tests — verify all pass**

```bash
cd /projects/clever-os-v2 && php artisan test tests/Feature/Admin/AdminApiTest.php 2>&1 | tail -20
```

Expected: all 16 tests pass.

- [ ] **Step 5: Run full suite**

```bash
cd /projects/clever-os-v2 && php artisan test 2>&1 | tail -10
```

Expected: all tests pass.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Admin/AdminApiController.php \
        tests/Feature/Admin/AdminApiTest.php
git commit -m "feat: admin API store, destroy, token, and tenantStats endpoints"
```

---

### Task 5: Blade views — login, layout, dashboard

**Files:**
- Modify: `resources/views/admin/login.blade.php`
- Modify: `resources/views/admin/layout.blade.php`
- Modify: `resources/views/admin/dashboard.blade.php`

No new tests for this task — auth and API tests already cover behaviour. The views are verified by running the app in a browser.

- [ ] **Step 1: Write the full login view**

Replace `resources/views/admin/login.blade.php`:

```blade
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CleverOS Admin — Login</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center">
    <div class="bg-white rounded-lg shadow-md p-8 w-full max-w-sm">
        <h1 class="text-xl font-bold text-slate-900 mb-6">⚡ CleverOS Admin</h1>

        @if ($errors->any())
            <div class="bg-red-50 border border-red-200 text-red-700 text-sm px-4 py-3 rounded mb-4">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="/admin/login">
            @csrf
            <div class="mb-4">
                <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
                <input type="email" name="email" value="{{ old('email') }}" required autofocus
                    class="w-full border border-slate-300 rounded px-3 py-2 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-6">
                <label class="block text-sm font-medium text-slate-700 mb-1">Password</label>
                <input type="password" name="password" required
                    class="w-full border border-slate-300 rounded px-3 py-2 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <button type="submit"
                class="w-full bg-blue-600 hover:bg-blue-700 text-white font-medium
                       py-2 px-4 rounded text-sm transition-colors">
                Sign in
            </button>
        </form>
    </div>
</body>
</html>
```

- [ ] **Step 2: Write the full layout view**

Replace `resources/views/admin/layout.blade.php`:

```blade
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>CleverOS Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
</head>
<body class="bg-slate-100 min-h-screen">
    <nav class="bg-slate-800 h-10 flex items-center px-4 gap-4">
        <span class="text-white font-bold text-sm">⚡ CleverOS Admin</span>
        <a href="/admin" class="text-slate-400 hover:text-white text-sm transition-colors ml-4">Tenants</a>
        <div class="ml-auto flex items-center gap-4">
            <span class="text-slate-400 text-xs">{{ Auth::guard('admin')->user()->email }}</span>
            <form method="POST" action="/admin/logout" class="inline">
                @csrf
                <button type="submit"
                    class="text-slate-400 hover:text-white text-xs transition-colors">
                    Logout
                </button>
            </form>
        </div>
    </nav>

    <main class="p-6">
        @yield('content')
    </main>
</body>
</html>
```

- [ ] **Step 3: Write the full dashboard view**

Replace `resources/views/admin/dashboard.blade.php`:

```blade
@extends('admin.layout')

@section('content')
<div x-data="dashboard()" x-init="init()">

    {{-- Stats bar --}}
    <div class="grid grid-cols-3 gap-4 mb-6">
        <div class="bg-white rounded-lg p-4 shadow-sm">
            <div class="text-xs text-slate-500 uppercase tracking-wide">Total Tenants</div>
            <div class="text-2xl font-bold text-slate-900 mt-1"
                 x-text="stats ? stats.total_tenants : '—'"></div>
        </div>
        <div class="bg-white rounded-lg p-4 shadow-sm">
            <div class="text-xs text-slate-500 uppercase tracking-wide">New This Month</div>
            <div class="text-2xl font-bold text-slate-900 mt-1"
                 x-text="stats ? stats.new_this_month : '—'"></div>
        </div>
        <div class="bg-white rounded-lg p-4 shadow-sm">
            <div class="text-xs text-slate-500 uppercase tracking-wide">Active DBs</div>
            <div class="text-2xl font-bold text-slate-900 mt-1"
                 x-text="tenants.filter(t => t.db_ok).length"></div>
        </div>
    </div>

    {{-- Tenants table --}}
    <div class="bg-white rounded-lg shadow-sm overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-100 flex justify-between items-center">
            <span class="text-sm font-semibold text-slate-900">Tenants</span>
            <button @click="showAddModal = true"
                class="bg-blue-600 hover:bg-blue-700 text-white text-xs px-3 py-1.5
                       rounded transition-colors">
                + Add Tenant
            </button>
        </div>

        <div x-show="loading" class="px-4 py-8 text-center text-sm text-slate-400">
            Loading…
        </div>

        <template x-if="!loading">
            <div>
                <template x-if="tenants.length === 0">
                    <div class="px-4 py-8 text-center text-sm text-slate-400">
                        No tenants yet.
                    </div>
                </template>

                <template x-for="tenant in tenants" :key="tenant.id">
                    <div>
                        <div class="px-4 py-3 border-b border-slate-50 flex items-center gap-4 text-sm">
                            <span class="font-semibold text-slate-900 w-32 truncate"
                                  x-text="tenant.name"></span>
                            <span class="text-slate-500 flex-1 truncate"
                                  x-text="tenant.domain || '—'"></span>
                            <span class="text-xs w-16 shrink-0"
                                  :class="tenant.db_ok ? 'text-green-600' : 'text-red-500'"
                                  x-text="tenant.db_ok ? '● DB OK' : '● DB Error'"></span>
                            <button @click="loadStats(tenant)"
                                class="text-slate-400 hover:text-slate-600 text-xs shrink-0"
                                x-text="tenant._open ? '▲' : '▼'"></button>
                            <button @click="copyToken(tenant)"
                                class="text-blue-600 hover:text-blue-800 text-xs shrink-0 w-12 text-right"
                                x-text="copiedToken === tenant.id ? 'Copied!' : 'Token'"></button>
                            <template x-if="deleteConfirm === tenant.id">
                                <span class="text-xs flex gap-2 shrink-0">
                                    <span class="text-slate-600">Delete?</span>
                                    <button @click="deleteTenant(tenant.id)"
                                        class="text-red-600 font-medium">Yes</button>
                                    <button @click="deleteConfirm = null"
                                        class="text-slate-500">No</button>
                                </span>
                            </template>
                            <template x-if="deleteConfirm !== tenant.id">
                                <button @click="deleteConfirm = tenant.id"
                                    class="text-red-500 hover:text-red-700 text-xs shrink-0">
                                    Delete
                                </button>
                            </template>
                        </div>
                        <div x-show="tenant._open"
                             class="px-4 py-2 bg-slate-50 border-b border-slate-100
                                    text-xs text-slate-600 flex gap-6">
                            <span>Users: <strong x-text="tenant._stats ? tenant._stats.users : '…'"></strong></span>
                            <span>Orders: <strong x-text="tenant._stats ? tenant._stats.orders : '…'"></strong></span>
                            <span>Shifts: <strong x-text="tenant._stats ? tenant._stats.shifts : '…'"></strong></span>
                        </div>
                    </div>
                </template>
            </div>
        </template>
    </div>

    {{-- Add Tenant Modal --}}
    <div x-show="showAddModal"
         class="fixed inset-0 bg-black/40 flex items-center justify-center z-50"
         @keydown.escape.window="showAddModal = false">
        <div class="bg-white rounded-lg shadow-xl p-6 w-full max-w-md" @click.stop>
            <h2 class="text-base font-semibold text-slate-900 mb-4">Add Tenant</h2>

            <div x-show="addError"
                 class="bg-red-50 border border-red-200 text-red-700 text-xs px-3 py-2 rounded mb-3"
                 x-text="addError"></div>

            <div class="mb-3">
                <label class="block text-xs font-medium text-slate-700 mb-1">Name</label>
                <input type="text" x-model="newTenant.name"
                    class="w-full border border-slate-300 rounded px-3 py-2 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="mb-4">
                <label class="block text-xs font-medium text-slate-700 mb-1">Domain</label>
                <input type="text" x-model="newTenant.domain" placeholder="acme.localhost"
                    class="w-full border border-slate-300 rounded px-3 py-2 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500">
            </div>
            <div class="flex justify-end gap-2">
                <button @click="showAddModal = false; addError = null"
                    class="px-4 py-2 text-sm text-slate-600 hover:text-slate-900">
                    Cancel
                </button>
                <button @click="addTenant()"
                    class="bg-blue-600 hover:bg-blue-700 text-white text-sm
                           px-4 py-2 rounded transition-colors">
                    Create
                </button>
            </div>
        </div>
    </div>

</div>

<script>
function dashboard() {
    return {
        stats:         null,
        tenants:       [],
        loading:       true,
        showAddModal:  false,
        newTenant:     { name: '', domain: '' },
        addError:      null,
        deleteConfirm: null,
        copiedToken:   null,

        csrfToken() {
            return document.querySelector('meta[name=csrf-token]').content;
        },

        async init() {
            const [statsRes, tenantsRes] = await Promise.all([
                fetch('/admin/api/stats'),
                fetch('/admin/api/tenants'),
            ]);
            this.stats   = await statsRes.json();
            this.tenants = (await tenantsRes.json()).map(t => ({ ...t, _open: false, _stats: null }));
            this.loading = false;
        },

        async refresh() {
            const [statsRes, tenantsRes] = await Promise.all([
                fetch('/admin/api/stats'),
                fetch('/admin/api/tenants'),
            ]);
            this.stats   = await statsRes.json();
            this.tenants = (await tenantsRes.json()).map(t => ({ ...t, _open: false, _stats: null }));
        },

        async addTenant() {
            this.addError = null;
            const res = await fetch('/admin/api/tenants', {
                method:  'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': this.csrfToken(),
                },
                body: JSON.stringify(this.newTenant),
            });
            if (!res.ok) {
                const data    = await res.json();
                this.addError = data.errors
                    ? Object.values(data.errors).flat().join(' ')
                    : (data.message || 'An error occurred.');
                return;
            }
            this.showAddModal = false;
            this.newTenant    = { name: '', domain: '' };
            await this.refresh();
        },

        async deleteTenant(id) {
            this.deleteConfirm = null;
            await fetch('/admin/api/tenants/' + id, {
                method:  'DELETE',
                headers: { 'X-CSRF-TOKEN': this.csrfToken() },
            });
            await this.refresh();
        },

        async copyToken(tenant) {
            const res = await fetch('/admin/api/tenants/' + tenant.id + '/token');
            if (!res.ok) {
                alert('No admin user found in this tenant.');
                return;
            }
            const data = await res.json();
            navigator.clipboard.writeText(data.token);
            this.copiedToken = tenant.id;
            setTimeout(() => { this.copiedToken = null; }, 2000);
        },

        async loadStats(tenant) {
            tenant._open = !tenant._open;
            if (tenant._open && !tenant._stats) {
                const res      = await fetch('/admin/api/tenants/' + tenant.id + '/stats');
                tenant._stats  = await res.json();
            }
        },
    };
}
</script>
@endsection
```

- [ ] **Step 4: Verify the application renders correctly in browser**

Start the dev server and open the admin panel:

```bash
cd /projects/clever-os-v2 && php artisan serve --port=8000 &
```

Open `http://localhost:8000/admin/login` — check login form renders with Tailwind styling.

Create an admin and log in:

```bash
php artisan admin:create test@admin.com password123
```

Log in at `http://localhost:8000/admin/login`. Verify:
- Nav bar shows `⚡ CleverOS Admin`, email, and Logout
- Three stat cards render (show `—` while loading, then `0`)
- Tenant table shows "No tenants yet."
- "+ Add Tenant" button opens the modal
- Cancel closes the modal

- [ ] **Step 5: Run full suite**

```bash
cd /projects/clever-os-v2 && php artisan test 2>&1 | tail -10
```

Expected: all tests pass.

- [ ] **Step 6: Commit**

```bash
git add resources/views/admin/login.blade.php \
        resources/views/admin/layout.blade.php \
        resources/views/admin/dashboard.blade.php
git commit -m "feat: admin Blade views — login, layout, dashboard with Alpine.js"
```

---

## Self-Review

**Spec coverage check:**
- ✅ Central `admins` table — Task 1 (migration)
- ✅ `admin` guard with session driver — Task 1 (auth.php)
- ✅ Master admin seeder (ADMIN_EMAIL/ADMIN_PASSWORD) — Task 2
- ✅ `admin:create` command — Task 2
- ✅ Login / logout routes + controller — Task 1 (stub) + all views in Task 5
- ✅ Auth redirect to `/admin/login` — Task 1 (exception handler)
- ✅ `/admin/api/stats` — Task 3
- ✅ `/admin/api/tenants` with db_ok — Task 3
- ✅ `/admin/api/tenants POST` (store) — Task 4
- ✅ `/admin/api/tenants/{id} DELETE` — Task 4
- ✅ `/admin/api/tenants/{id}/token` — Task 4
- ✅ `/admin/api/tenants/{id}/stats` — Task 4
- ✅ Top nav layout (Option A) — Task 5
- ✅ Three stat cards — Task 5
- ✅ Tenant table with DB status, Token, Delete, expand stats — Task 5
- ✅ Add Tenant modal with validation error display — Task 5
- ✅ Alpine.js `dashboard()` component with all required state — Task 5
- ✅ `.env.example` with ADMIN_EMAIL/ADMIN_PASSWORD — Task 2

**No placeholders found.**

**Type consistency:** All controller methods referenced in routes/admin.php match the method names in AdminApiController and AdminLoginController. `Admin` model is referenced consistently in tests, seeder, and command.
