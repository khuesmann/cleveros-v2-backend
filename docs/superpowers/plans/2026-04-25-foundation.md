# Clever OS v2 — Foundation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Scaffold a multi-tenant Laravel 12 API with stancl/tenancy v3 (separate DB per tenant), Laravel Sanctum auth, all ~80 tenant database migrations, role middleware, central tenant management routes, and Swagger base config.

**Architecture:** Project root is `/projects/clever-os-v2`. A central MySQL database manages tenant/domain records. Each tenant gets an isolated MySQL database provisioned on creation. Tenants are identified via subdomain (`acme.api.cleveros.com`) or `X-Tenant: acme` header. Sanctum tokens live in the tenant database.

**Tech Stack:** Laravel 12, PHP 8.4, stancl/tenancy v3, Laravel Sanctum, darkaonline/l5-swagger, barryvdh/laravel-dompdf, maatwebsite/laravel-excel, MySQL 8, PHPUnit

> **This is Phase 1 of 8.** Phases 2–8 cover Settings, Goods In, Goods Out, Warehouse, Production, Evaluation, and Exports — each needs its own plan.

---

## File Map

```
/projects/clever-os-v2/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Central/TenantController.php
│   │   │   └── Auth/AuthController.php
│   │   └── Middleware/
│   │       ├── CheckCentralKey.php
│   │       ├── CheckRole.php
│   │       └── InitializeTenancyBySubdomainOrHeader.php
│   ├── Models/
│   │   ├── Central/Tenant.php
│   │   ├── Central/Domain.php
│   │   ├── User.php
│   │   └── Role.php
│   └── Providers/TenancyServiceProvider.php
├── bootstrap/app.php                    ← register middleware + route files
├── config/
│   ├── tenancy.php
│   └── l5-swagger.php
├── database/
│   ├── migrations/                      ← all tenant migrations
│   ├── migrations/central/              ← tenants + domains
│   └── seeders/TenantDatabaseSeeder.php
├── routes/
│   ├── api.php                          ← tenant routes (auth only for now)
│   └── central.php                      ← tenant CRUD
└── tests/Feature/
    ├── Central/TenantProvisioningTest.php
    ├── Auth/AuthenticationTest.php
    └── Auth/RoleMiddlewareTest.php
```

---

## Task 1: Scaffold Laravel 12 project

**Files:** Creates entire project structure in `/projects/clever-os-v2`

- [ ] **Step 1: Create project**
```bash
cd /projects/clever-os-v2
composer create-project laravel/laravel . --prefer-dist
```
Expected: Laravel installed, `artisan` file present.

- [ ] **Step 2: Verify PHP version requirement**
```bash
php artisan --version
```
Expected: `Laravel Framework 12.x.x`

- [ ] **Step 3: Commit baseline**
```bash
git init
git add .
git commit -m "chore: scaffold Laravel 12 project"
```

---

## Task 2: Install all dependencies

**Files:** `composer.json`

- [ ] **Step 1: Install packages**
```bash
composer require \
  stancl/tenancy:^3.8 \
  laravel/sanctum \
  darkaonline/l5-swagger \
  barryvdh/laravel-dompdf \
  maatwebsite/excel
```

- [ ] **Step 2: Publish stancl/tenancy**
```bash
php artisan tenancy:install
```
Expected: Creates `config/tenancy.php`, `app/Providers/TenancyServiceProvider.php`, migration stubs in `database/migrations/`.

- [ ] **Step 3: Publish Sanctum**
```bash
php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
```

- [ ] **Step 4: Publish Swagger**
```bash
php artisan vendor:publish --provider="L5Swagger\L5SwaggerServiceProvider"
```

- [ ] **Step 5: Commit**
```bash
git add .
git commit -m "chore: install tenancy, sanctum, swagger, dompdf, excel"
```

---

## Task 3: Configure stancl/tenancy

**Files:** `config/tenancy.php`, `app/Providers/TenancyServiceProvider.php`, `bootstrap/app.php`, `app/Http/Middleware/InitializeTenancyBySubdomainOrHeader.php`

- [ ] **Step 1: Write failing test for tenant identification via header**

Create `tests/Feature/Central/TenantIdentificationTest.php`:
```php
<?php

namespace Tests\Feature\Central;

use App\Models\Central\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIdentificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_resolved_from_x_tenant_header(): void
    {
        $tenant = Tenant::create(['id' => 'acme']);
        $tenant->domains()->create(['domain' => 'acme.localhost']);

        $response = $this->withHeader('X-Tenant', 'acme')
            ->getJson('/api/auth/me');

        // 401 means tenant was resolved (not 404 which means unresolved)
        $response->assertStatus(401);
    }

    public function test_unknown_tenant_returns_404(): void
    {
        $response = $this->withHeader('X-Tenant', 'nonexistent')
            ->getJson('/api/auth/me');

        $response->assertStatus(404);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**
```bash
php artisan test tests/Feature/Central/TenantIdentificationTest.php
```
Expected: FAIL — middleware not configured yet.

- [ ] **Step 3: Create dual-identification middleware**

Create `app/Http/Middleware/InitializeTenancyBySubdomainOrHeader.php`:
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;
use Stancl\Tenancy\Tenancy;

class InitializeTenancyBySubdomainOrHeader
{
    public function __construct(
        protected Tenancy $tenancy,
        protected DomainTenantResolver $domainResolver,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        // Try subdomain first
        $host = $request->getHost();
        $subdomain = explode('.', $host)[0];

        try {
            if ($subdomain && $subdomain !== $host) {
                $tenant = $this->domainResolver->resolve($host);
                $this->tenancy->initialize($tenant);
                return $next($request);
            }
        } catch (TenantCouldNotBeIdentifiedException) {
            // fall through to header
        }

        // Try X-Tenant header
        $tenantKey = $request->header('X-Tenant');
        if (!$tenantKey) {
            abort(404, 'Tenant not identified.');
        }

        try {
            $tenant = tenancy()->find($tenantKey)
                ?? abort(404, 'Tenant not found.');
            $this->tenancy->initialize($tenant);
        } catch (\Exception) {
            abort(404, 'Tenant not found.');
        }

        return $next($request);
    }
}
```

- [ ] **Step 4: Update `config/tenancy.php`**

Replace the `tenant_model` and add exempt routes:
```php
// config/tenancy.php — key sections to set:
'tenant_model' => \App\Models\Central\Tenant::class,

'central_domains' => [
    env('CENTRAL_DOMAIN', 'localhost'),
],

'migration_parameters' => [
    '--path' => [database_path('migrations')],
    '--realpath' => true,
],

'seeder_parameters' => [
    '--class' => 'TenantDatabaseSeeder',
],
```

- [ ] **Step 5: Register middleware and routes in `bootstrap/app.php`**
```php
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            Route::middleware('web')
                ->group(base_path('routes/central.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'tenancy' => \App\Http\Middleware\InitializeTenancyBySubdomainOrHeader::class,
            'role'    => \App\Http\Middleware\CheckRole::class,
            'central' => \App\Http\Middleware\CheckCentralKey::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
```

- [ ] **Step 6: Update `routes/api.php` to wrap all tenant routes**
```php
<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['tenancy'])->group(function () {
    Route::prefix('auth')->group(base_path('routes/auth.php'));
});
```

Create `routes/auth.php`:
```php
<?php

use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login']);
Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('me', [AuthController::class, 'me']);
});
```

- [ ] **Step 7: Run test to confirm it passes**
```bash
php artisan test tests/Feature/Central/TenantIdentificationTest.php
```
Expected: PASS

- [ ] **Step 8: Commit**
```bash
git add .
git commit -m "feat: configure stancl/tenancy with subdomain+header identification"
```

---

## Task 4: Create Tenant and Domain models (central)

**Files:** `app/Models/Central/Tenant.php`, `app/Models/Central/Domain.php`

- [ ] **Step 1: Create Tenant model**

Create `app/Models/Central/Tenant.php`:
```php
<?php

namespace App\Models\Central;

use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public static function getCustomColumns(): array
    {
        return ['id', 'name'];
    }
}
```

- [ ] **Step 2: Create Domain model**

Create `app/Models/Central/Domain.php`:
```php
<?php

namespace App\Models\Central;

use Stancl\Tenancy\Database\Models\Domain as BaseDomain;

class Domain extends BaseDomain {}
```

- [ ] **Step 3: Update `app/Providers/TenancyServiceProvider.php`**
```php
<?php

namespace App\Providers;

use App\Models\Central\Tenant;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;

class TenancyServiceProvider extends ServiceProvider
{
    public array $events = [
        Events\TenantCreated::class => [
            Jobs\CreateDatabase::class,
            Jobs\MigrateDatabase::class,
            Jobs\SeedDatabase::class,
        ],
        Events\TenantDeleted::class => [
            Jobs\DeleteDatabase::class,
        ],
    ];

    public function register(): void {}

    public function boot(): void
    {
        $this->bootEvents();
        $this->mapRelations();
    }

    protected function bootEvents(): void
    {
        foreach ($this->events as $event => $listeners) {
            foreach ($listeners as $listener) {
                if (is_string($listener)) {
                    \Illuminate\Support\Facades\Event::listen($event, $listener);
                }
            }
        }
    }

    protected function mapRelations(): void
    {
        Tenant::resolveRelationUsing('domains', function ($tenantModel) {
            return $tenantModel->hasMany(\App\Models\Central\Domain::class, 'tenant_id');
        });
    }
}
```

- [ ] **Step 4: Commit**
```bash
git add .
git commit -m "feat: add Tenant and Domain central models"
```

---

## Task 5: Central database migrations

**Files:** `database/migrations/central/` (stancl publishes these; verify/update)

- [ ] **Step 1: Verify stancl central migrations exist**
```bash
ls database/migrations/
```
Expected: `*_create_tenants_table.php` and `*_create_domains_table.php` present.

- [ ] **Step 2: Update tenants migration to include `name` column**

Edit the existing `*_create_tenants_table.php`:
```php
public function up(): void
{
    Schema::create('tenants', function (Blueprint $table) {
        $table->string('id')->primary();
        $table->string('name');
        $table->json('data')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Run central migrations**
```bash
php artisan migrate
```
Expected: `tenants` and `domains` tables created in central DB.

- [ ] **Step 4: Commit**
```bash
git add .
git commit -m "feat: central migrations for tenants and domains"
```

---

## Task 6: Tenant migrations — lookup tables

**Files:** 10 migration files in `database/migrations/`

- [ ] **Step 1: Create lookup migrations**
```bash
php artisan make:migration create_roles_table
php artisan make:migration create_legal_forms_table
php artisan make:migration create_shift_types_table
php artisan make:migration create_shift_states_table
php artisan make:migration create_goods_in_statuses_table
php artisan make:migration create_goods_out_statuses_table
php artisan make:migration create_pallet_types_table
php artisan make:migration create_work_step_types_table
php artisan make:migration create_shift_item_weighting_types_table
php artisan make:migration create_shift_item_documentation_employee_types_table
php artisan make:migration create_shift_item_documentation_comment_types_table
```

- [ ] **Step 2: Fill `create_roles_table`**
```php
public function up(): void
{
    Schema::create('roles', function (Blueprint $table) {
        $table->id();
        $table->string('code')->unique(); // admin, manager, pro, worker
        $table->string('name');
        $table->string('description')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill `create_legal_forms_table`**
```php
public function up(): void
{
    Schema::create('legal_forms', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Fill `create_shift_types_table`**
```php
public function up(): void
{
    Schema::create('shift_types', function (Blueprint $table) {
        $table->id();
        $table->string('code')->unique(); // early, late, night
        $table->string('name');
        $table->time('start_time');
        $table->time('end_time');
        $table->unsignedSmallInteger('break_minutes');
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Fill `create_shift_states_table`**
```php
public function up(): void
{
    Schema::create('shift_states', function (Blueprint $table) {
        $table->id();
        $table->string('code')->unique(); // scheduled, production, prove, completed
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 6: Fill `create_goods_in_statuses_table`**
```php
public function up(): void
{
    Schema::create('goods_in_statuses', function (Blueprint $table) {
        $table->id();
        $table->string('code')->unique(); // open, warehoused, completed
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 7: Fill `create_goods_out_statuses_table`**
```php
public function up(): void
{
    Schema::create('goods_out_statuses', function (Blueprint $table) {
        $table->id();
        $table->string('code')->unique(); // open, packed, completed
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 8: Fill `create_pallet_types_table`**
```php
public function up(): void
{
    Schema::create('pallet_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->boolean('is_mixable')->default(false);
        $table->string('color')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 9: Fill `create_work_step_types_table`**
```php
public function up(): void
{
    Schema::create('work_step_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 10: Fill `create_shift_item_weighting_types_table`**
```php
public function up(): void
{
    Schema::create('shift_item_weighting_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 11: Fill `create_shift_item_documentation_employee_types_table`**
```php
public function up(): void
{
    Schema::create('shift_item_documentation_employee_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 12: Fill `create_shift_item_documentation_comment_types_table`**
```php
public function up(): void
{
    Schema::create('shift_item_documentation_comment_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 13: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for lookup tables"
```

---

## Task 7: Tenant migrations — users, roles, employees

**Files:** 4 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_users_table
php artisan make:migration create_role_user_table
php artisan make:migration create_employee_positions_table
php artisan make:migration create_employees_table
```

- [ ] **Step 2: Fill `create_users_table`**
```php
public function up(): void
{
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->string('password');
        $table->boolean('is_active')->default(true);
        $table->rememberToken();
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill `create_role_user_table`**
```php
public function up(): void
{
    Schema::create('role_user', function (Blueprint $table) {
        $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        $table->foreignId('role_id')->constrained()->cascadeOnDelete();
        $table->primary(['user_id', 'role_id']);
    });
}
```

- [ ] **Step 4: Fill `create_employee_positions_table`**
```php
public function up(): void
{
    Schema::create('employee_positions', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->unsignedInteger('hourly_rate'); // stored in cents
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Fill `create_employees_table`**
```php
public function up(): void
{
    Schema::create('employees', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->foreignId('shift_position_id')
              ->constrained('employee_positions')
              ->restrictOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 6: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for users, roles, employees"
```

---

## Task 8: Tenant migrations — article taxonomy and articles

**Files:** 9 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_article_base_types_table
php artisan make:migration create_article_types_table
php artisan make:migration create_article_sub_types_table
php artisan make:migration create_article_packaging_names_table
php artisan make:migration create_article_names_table
php artisan make:migration create_articles_table
php artisan make:migration create_article_prices_table
php artisan make:migration create_article_nutritions_table
php artisan make:migration create_suppliers_table
```

- [ ] **Step 2: Fill `create_article_base_types_table`**
```php
public function up(): void
{
    Schema::create('article_base_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill `create_article_types_table`**
```php
public function up(): void
{
    Schema::create('article_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->foreignId('base_type_id')->constrained('article_base_types')->cascadeOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Fill `create_article_sub_types_table`**
```php
public function up(): void
{
    Schema::create('article_sub_types', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->foreignId('type_id')->constrained('article_types')->cascadeOnDelete();
        $table->boolean('is_brine')->default(false);
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Fill `create_article_packaging_names_table`**
```php
public function up(): void
{
    Schema::create('article_packaging_names', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 6: Fill `create_suppliers_table`** (needed before articles)
```php
public function up(): void
{
    Schema::create('suppliers', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('order_email')->nullable();
        $table->foreignId('legal_form_id')->nullable()->constrained('legal_forms')->nullOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 7: Fill `create_article_names_table`**
```php
public function up(): void
{
    Schema::create('article_names', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('weight_unit')->default('kg');
        $table->boolean('is_rework')->default(false);
        $table->foreignId('sub_type_id')->constrained('article_sub_types')->restrictOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 8: Fill `create_articles_table`**
```php
public function up(): void
{
    Schema::create('articles', function (Blueprint $table) {
        $table->id();
        $table->string('article_number')->unique();
        $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('packaging_name_id')->nullable()->constrained('article_packaging_names')->nullOnDelete();
        $table->foreignId('sub_type_id')->constrained('article_sub_types')->restrictOnDelete();
        $table->decimal('weight_primary', 10, 3)->default(0);
        $table->string('weight_unit')->default('kg');
        $table->decimal('weight_conversion', 10, 6)->default(1);
        $table->json('allergenics')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 9: Fill `create_article_prices_table`**
```php
public function up(): void
{
    Schema::create('article_prices', function (Blueprint $table) {
        $table->id();
        $table->foreignId('article_id')->constrained()->cascadeOnDelete();
        $table->unsignedInteger('price_in_cent')->default(0);
        $table->date('valid_from');
        $table->timestamps();
    });
}
```

- [ ] **Step 10: Fill `create_article_nutritions_table`**
```php
public function up(): void
{
    Schema::create('article_nutritions', function (Blueprint $table) {
        $table->id();
        $table->foreignId('article_id')->unique()->constrained()->cascadeOnDelete();
        $table->decimal('energy_kj', 8, 2)->nullable();
        $table->decimal('energy_kcal', 8, 2)->nullable();
        $table->decimal('fat', 8, 2)->nullable();
        $table->decimal('saturated_fat', 8, 2)->nullable();
        $table->decimal('carbohydrates', 8, 2)->nullable();
        $table->decimal('sugar', 8, 2)->nullable();
        $table->decimal('fiber', 8, 2)->nullable();
        $table->decimal('protein', 8, 2)->nullable();
        $table->decimal('salt', 8, 2)->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 11: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for article taxonomy and articles"
```

---

## Task 9: Tenant migrations — customers, forwarders

**Files:** 4 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_customers_table
php artisan make:migration create_customer_addresses_table
php artisan make:migration create_ht_sender_names_table
php artisan make:migration create_forwarders_table
```

- [ ] **Step 2: Fill `create_customers_table`**
```php
public function up(): void
{
    Schema::create('customers', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('contact_name')->nullable();
        $table->foreignId('legal_form_id')->nullable()->constrained('legal_forms')->nullOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill `create_customer_addresses_table`**
```php
public function up(): void
{
    Schema::create('customer_addresses', function (Blueprint $table) {
        $table->id();
        $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
        $table->string('name')->nullable();
        $table->string('street')->nullable();
        $table->string('city')->nullable();
        $table->string('postal_code')->nullable();
        $table->string('country')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Fill `create_ht_sender_names_table`**
```php
public function up(): void
{
    Schema::create('ht_sender_names', function (Blueprint $table) {
        $table->id();
        $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Fill `create_forwarders_table`**
```php
public function up(): void
{
    Schema::create('forwarders', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 6: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for customers and forwarders"
```

---

## Task 10: Tenant migrations — products and recipes

**Files:** 9 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_production_lines_table
php artisan make:migration create_work_steps_table
php artisan make:migration create_recipes_table
php artisan make:migration create_recipe_articles_table
php artisan make:migration create_recipe_products_table
php artisan make:migration create_products_table
php artisan make:migration create_product_haccps_table
php artisan make:migration create_product_work_steps_table
php artisan make:migration create_product_packaging_articles_table
php artisan make:migration create_product_default_losses_table
php artisan make:migration create_specifications_table
php artisan make:migration create_specification_templates_table
```

- [ ] **Step 2: Fill `create_production_lines_table`**
```php
public function up(): void
{
    Schema::create('production_lines', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill `create_work_steps_table`**
```php
public function up(): void
{
    Schema::create('work_steps', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->foreignId('work_step_type_id')->constrained()->restrictOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Fill `create_recipes_table`**
```php
public function up(): void
{
    Schema::create('recipes', function (Blueprint $table) {
        $table->id();
        $table->string('recipe_number')->unique();
        $table->string('name');
        $table->string('unit_type')->default('kg');
        $table->text('comment')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Fill `create_recipe_articles_table`**
```php
public function up(): void
{
    Schema::create('recipe_articles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        $table->string('usage_type'); // ingredients, fill-fruits, brines
        $table->unsignedSmallInteger('sort_number')->default(0);
        $table->decimal('planned_amount_units', 10, 3)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 6: Fill `create_recipe_products_table`**
```php
public function up(): void
{
    Schema::create('recipe_products', function (Blueprint $table) {
        $table->id();
        $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
        $table->foreignId('product_id')->constrained()->restrictOnDelete();
        $table->decimal('planned_amount_units', 10, 3)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 7: Fill `create_products_table`**
```php
public function up(): void
{
    Schema::create('products', function (Blueprint $table) {
        $table->id();
        $table->string('product_number')->unique();
        $table->string('name');
        $table->foreignId('recipe_id')->nullable()->constrained()->nullOnDelete();
        $table->foreignId('production_line_id')->nullable()->constrained('production_lines')->nullOnDelete();
        $table->foreignId('pallet_type_id')->nullable()->constrained('pallet_types')->nullOnDelete();
        $table->foreignId('article_sub_type_id')->nullable()->constrained('article_sub_types')->nullOnDelete();
        $table->unsignedSmallInteger('mhd_days')->default(0);
        $table->unsignedSmallInteger('work_shift_capacity')->default(100);
        $table->decimal('weight_primary', 10, 3)->default(0);
        $table->unsignedInteger('price_per_kg_in_cent')->default(0);
        $table->boolean('is_archived')->default(false);
        $table->string('photo_path')->nullable();
        $table->decimal('default_loss_mixture', 5, 2)->default(0);
        $table->decimal('default_loss_fruits', 5, 2)->default(0);
        $table->decimal('default_loss_packaging', 5, 2)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 8: Fill `create_product_haccps_table`**
```php
public function up(): void
{
    Schema::create('product_haccps', function (Blueprint $table) {
        $table->id();
        $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
        // Weighing
        $table->boolean('weighing_show')->default(false);
        $table->decimal('weighing_target', 8, 3)->nullable();
        $table->decimal('weighing_tolerance_from', 8, 3)->nullable();
        $table->decimal('weighing_tolerance_to', 8, 3)->nullable();
        $table->string('weighing_unit')->nullable();
        $table->boolean('weighing_packaging_show')->default(false);
        $table->decimal('weighing_packaging_target', 8, 3)->nullable();
        $table->decimal('weighing_packaging_tolerance_from', 8, 3)->nullable();
        $table->decimal('weighing_packaging_tolerance_to', 8, 3)->nullable();
        $table->boolean('weighing_breading_show')->default(false);
        $table->decimal('weighing_breading_target', 8, 3)->nullable();
        $table->decimal('weighing_breading_tolerance_from', 8, 3)->nullable();
        $table->decimal('weighing_breading_tolerance_to', 8, 3)->nullable();
        $table->boolean('weighing_cheese_show')->default(false);
        $table->decimal('weighing_cheese_target', 8, 3)->nullable();
        $table->decimal('weighing_cheese_tolerance_from', 8, 3)->nullable();
        $table->decimal('weighing_cheese_tolerance_to', 8, 3)->nullable();
        $table->boolean('weighing_fruit_show')->default(false);
        $table->decimal('weighing_fruit_target', 8, 3)->nullable();
        $table->decimal('weighing_fruit_tolerance_from', 8, 3)->nullable();
        $table->decimal('weighing_fruit_tolerance_to', 8, 3)->nullable();
        // Temperature
        $table->boolean('temperature_show')->default(false);
        $table->decimal('temperature_from', 5, 2)->nullable();
        $table->decimal('temperature_to', 5, 2)->nullable();
        $table->string('temperature_container1')->nullable();
        $table->string('temperature_container2')->nullable();
        $table->string('temperature_container3')->nullable();
        $table->boolean('fritteuse_temperature_show')->default(false);
        $table->decimal('fritteuse_temperature_from', 5, 2)->nullable();
        $table->decimal('fritteuse_temperature_to', 5, 2)->nullable();
        $table->boolean('froster_temperature_show')->default(false);
        $table->decimal('froster_temperature_from', 5, 2)->nullable();
        $table->decimal('froster_temperature_to', 5, 2)->nullable();
        // Metal detection
        $table->boolean('metal_show')->default(false);
        $table->string('metal_fe')->nullable();
        $table->string('metal_fe2')->nullable();
        $table->string('metal_nonfe')->nullable();
        $table->string('metal_sis')->nullable();
        $table->decimal('metal_fe_weight', 6, 3)->nullable();
        $table->decimal('metal_fe2_weight', 6, 3)->nullable();
        $table->decimal('metal_nonfe_weight', 6, 3)->nullable();
        $table->decimal('metal_sis_weight', 6, 3)->nullable();
        // Dimensions
        $table->boolean('length_show')->default(false);
        $table->decimal('length_target', 8, 2)->nullable();
        $table->decimal('length_from', 8, 2)->nullable();
        $table->decimal('length_to', 8, 2)->nullable();
        $table->boolean('width_show')->default(false);
        $table->decimal('width_target', 8, 2)->nullable();
        $table->decimal('width_from', 8, 2)->nullable();
        $table->decimal('width_to', 8, 2)->nullable();
        $table->boolean('height_show')->default(false);
        $table->decimal('height_target', 8, 2)->nullable();
        $table->decimal('height_from', 8, 2)->nullable();
        $table->decimal('height_to', 8, 2)->nullable();
        $table->boolean('diameter_show')->default(false);
        $table->decimal('diameter_target', 8, 2)->nullable();
        $table->decimal('diameter_from', 8, 2)->nullable();
        $table->decimal('diameter_to', 8, 2)->nullable();
        // Chemical/physical
        $table->boolean('ph_show')->default(false);
        $table->decimal('ph_target', 4, 2)->nullable();
        $table->decimal('ph_from', 4, 2)->nullable();
        $table->decimal('ph_to', 4, 2)->nullable();
        $table->boolean('rest_oxigen_show')->default(false);
        $table->decimal('rest_oxigen_to', 5, 2)->nullable();
        $table->boolean('deep_fryer_polarity_show')->default(false);
        $table->decimal('deep_fryer_polarity_max', 5, 2)->nullable();
        // Hygiene flags
        $table->boolean('machine_hygiene_show')->default(false);
        $table->boolean('employee_hygiene_show')->default(false);
        $table->boolean('allergenic_management_show')->default(false);
        $table->boolean('foreign_body_management_show')->default(false);
        $table->boolean('labeling_show')->default(false);
        $table->boolean('sieve_show')->default(false);
        $table->boolean('eject_checkweighter_show')->default(false);
        $table->boolean('bandstop_metal_show')->default(false);
        // Sampling
        $table->boolean('is_sample_optional')->default(true);
        $table->timestamps();
    });
}
```

- [ ] **Step 9: Fill `create_product_work_steps_table`**
```php
public function up(): void
{
    Schema::create('product_work_steps', function (Blueprint $table) {
        $table->id();
        $table->foreignId('product_id')->constrained()->cascadeOnDelete();
        $table->foreignId('work_step_id')->constrained()->restrictOnDelete();
        $table->unsignedSmallInteger('sort_number')->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 10: Fill `create_product_packaging_articles_table`**
```php
public function up(): void
{
    Schema::create('product_packaging_articles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('product_id')->constrained()->cascadeOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 11: Fill `create_product_default_losses_table`**
```php
public function up(): void
{
    Schema::create('product_default_losses', function (Blueprint $table) {
        $table->id();
        $table->foreignId('product_id')->constrained()->cascadeOnDelete();
        $table->decimal('loss_percentage', 5, 2)->default(0);
        $table->date('valid_from');
        $table->date('valid_to')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 12: Fill `create_specifications_table`**
```php
public function up(): void
{
    Schema::create('specifications', function (Blueprint $table) {
        $table->id();
        $table->foreignId('product_id')->constrained()->cascadeOnDelete();
        $table->unsignedSmallInteger('version')->default(1);
        $table->json('details')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 13: Fill `create_specification_templates_table`**
```php
public function up(): void
{
    Schema::create('specification_templates', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->json('details')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 14: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for products and recipes"
```

---

## Task 11: Tenant migrations — orders and shifts

**Files:** 6 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_orders_table
php artisan make:migration create_shift_items_table
php artisan make:migration create_shift_employees_table
php artisan make:migration create_order_products_table
php artisan make:migration create_production_reworks_table
php artisan make:migration create_gas_deliveries_table
```

- [ ] **Step 2: Fill `create_orders_table`**
```php
public function up(): void
{
    Schema::create('orders', function (Blueprint $table) {
        $table->id();
        $table->string('order_number')->unique();
        $table->foreignId('product_id')->constrained()->restrictOnDelete();
        $table->foreignId('production_line_id')->nullable()->constrained('production_lines')->nullOnDelete();
        $table->foreignId('pallet_type_id')->nullable()->constrained('pallet_types')->nullOnDelete();
        $table->unsignedInteger('planned_quantity_units')->default(0);
        $table->decimal('planned_quantity_kg', 10, 3)->default(0);
        $table->date('completion_date')->nullable();
        $table->boolean('confirmed')->default(false);
        $table->string('customer_order_number')->nullable();
        $table->unsignedTinyInteger('current_order_state')->default(1); // 1=planned,2=production,3=done,4=edited
        $table->unsignedSmallInteger('sort_number')->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill `create_shift_items_table`**
```php
public function up(): void
{
    Schema::create('shift_items', function (Blueprint $table) {
        $table->id();
        $table->foreignId('order_id')->constrained()->cascadeOnDelete();
        $table->foreignId('shift_type_id')->constrained('shift_types')->restrictOnDelete();
        $table->foreignId('shift_state_id')->constrained('shift_states')->restrictOnDelete();
        $table->date('shift_date');
        $table->date('mhd')->nullable();
        $table->string('charge')->nullable();
        $table->decimal('amount', 10, 3)->default(0); // produced kg
        $table->unsignedInteger('planned_quantity_units')->default(0);
        $table->decimal('planned_quantity_kg', 10, 3)->default(0);
        $table->decimal('waste_mixture', 10, 3)->default(0);
        $table->decimal('waste_fruits', 10, 3)->default(0);
        $table->decimal('gas', 8, 2)->default(0);
        $table->time('start_time')->nullable();
        $table->json('total_costs')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Fill `create_shift_employees_table`**
```php
public function up(): void
{
    Schema::create('shift_employees', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('employee_id')->constrained()->restrictOnDelete();
        $table->foreignId('work_step_id')->constrained()->restrictOnDelete();
        $table->time('start_time')->nullable();
        $table->time('end_time')->nullable();
        $table->unsignedSmallInteger('break_minutes')->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Fill `create_order_products_table`**
```php
public function up(): void
{
    Schema::create('order_products', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('pallet_type_id')->nullable()->constrained('pallet_types')->nullOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 6: Fill `create_production_reworks_table`**
```php
public function up(): void
{
    Schema::create('production_reworks', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_id')->constrained('shift_items')->cascadeOnDelete();
        $table->foreignId('product_id')->constrained()->restrictOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('original_weight', 10, 3)->default(0);
        $table->decimal('new_weight', 10, 3)->default(0);
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 7: Fill `create_gas_deliveries_table`**
```php
public function up(): void
{
    Schema::create('gas_deliveries', function (Blueprint $table) {
        $table->id();
        $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
        $table->decimal('amount', 10, 3);
        $table->date('delivered_at');
        $table->timestamps();
    });
}
```

- [ ] **Step 8: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for orders, shifts, and order products"
```

---

## Task 12: Tenant migrations — shift item detail tables

**Files:** 16 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_shift_item_mixtures_table
php artisan make:migration create_shift_item_mixture_entries_table
php artisan make:migration create_shift_item_fruits_table
php artisan make:migration create_shift_item_fruit_entries_table
php artisan make:migration create_shift_item_brines_table
php artisan make:migration create_shift_item_packagings_table
php artisan make:migration create_shift_item_semi_finished_product_mixtures_table
php artisan make:migration create_shift_item_semi_finished_product_mixture_entries_table
php artisan make:migration create_shift_item_weightings_table
php artisan make:migration create_shift_item_samples_table
php artisan make:migration create_shift_item_reworks_table
php artisan make:migration create_shift_item_product_haccps_table
php artisan make:migration create_shift_item_product_haccp_reviews_table
php artisan make:migration create_shift_item_visual_controls_table
php artisan make:migration create_shift_item_quality_managements_table
php artisan make:migration create_shift_item_documentation_comment_type_shift_item_table
php artisan make:migration create_shift_item_documentations_table
php artisan make:migration create_shift_item_documentation_articles_table
php artisan make:migration create_shift_item_documentation_article_goods_in_articles_table
php artisan make:migration create_shift_item_documentation_employees_table
```

- [ ] **Step 2: Fill mixture tables**
```php
// create_shift_item_mixtures_table
public function up(): void
{
    Schema::create('shift_item_mixtures', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_shift_item_mixture_entries_table
public function up(): void
{
    Schema::create('shift_item_mixture_entries', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_mixture_id')->constrained()->cascadeOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('planned_amount_per_mixture', 10, 3)->default(0);
        $table->boolean('is_auto_generated')->default(false);
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill fruit tables**
```php
// create_shift_item_fruits_table
public function up(): void
{
    Schema::create('shift_item_fruits', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_shift_item_fruit_entries_table
public function up(): void
{
    Schema::create('shift_item_fruit_entries', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_fruit_id')->constrained('shift_item_fruits')->cascadeOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('planned_amount_per_mixture', 10, 3)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Fill brine and packaging tables**
```php
// create_shift_item_brines_table
public function up(): void
{
    Schema::create('shift_item_brines', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_shift_item_packagings_table
public function up(): void
{
    Schema::create('shift_item_packagings', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        $table->foreignId('article_id')->nullable()->constrained()->nullOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Fill semi-finished product tables**
```php
// create_shift_item_semi_finished_product_mixtures_table
public function up(): void
{
    Schema::create('shift_item_semi_finished_product_mixtures', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_shift_item_semi_finished_product_mixture_entries_table
public function up(): void
{
    Schema::create('shift_item_semi_finished_product_mixture_entries', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_semi_finished_product_mixture_id')
              ->constrained('shift_item_semi_finished_product_mixtures')
              ->cascadeOnDelete();
        $table->foreignId('product_id')->constrained()->restrictOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 6: Fill weighting, sample, rework tables**
```php
// create_shift_item_weightings_table
public function up(): void
{
    Schema::create('shift_item_weightings', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('shift_item_weighting_type_id')
              ->constrained('shift_item_weighting_types')
              ->restrictOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('value', 10, 3);
        $table->timestamp('measured_at')->nullable();
        $table->timestamps();
    });
}

// create_shift_item_samples_table
public function up(): void
{
    Schema::create('shift_item_samples', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_shift_item_reworks_table
public function up(): void
{
    Schema::create('shift_item_reworks', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->unsignedBigInteger('warehouse_item_id'); // FK added after warehouse migration
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('amount', 10, 3)->default(0);
        $table->timestamps();
    });
}
```

- [ ] **Step 7: Fill HACCP measurement tables**
```php
// create_shift_item_product_haccps_table
public function up(): void
{
    Schema::create('shift_item_product_haccps', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->foreignId('approved_by_id')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('approved_time')->nullable();
        $table->decimal('weighing_amount', 10, 3)->nullable();
        $table->decimal('weighing_value', 10, 3)->nullable();
        $table->decimal('weighing_packaging', 10, 3)->nullable();
        $table->decimal('weighing_breading', 10, 3)->nullable();
        $table->decimal('weighing_cheese', 10, 3)->nullable();
        $table->decimal('weighing_fruit', 10, 3)->nullable();
        $table->decimal('temperature', 5, 2)->nullable();
        $table->decimal('fritteuse_temperature', 5, 2)->nullable();
        $table->decimal('froster_temperature', 5, 2)->nullable();
        $table->boolean('is_damaged')->default(false);
        $table->string('metal_fe')->nullable();
        $table->string('metal_fe2')->nullable();
        $table->string('metal_nonfe')->nullable();
        $table->string('metal_sis')->nullable();
        $table->decimal('ph', 4, 2)->nullable();
        $table->decimal('oxigen', 5, 2)->nullable();
        $table->decimal('length', 8, 2)->nullable();
        $table->decimal('width', 8, 2)->nullable();
        $table->decimal('height', 8, 2)->nullable();
        $table->decimal('diameter', 8, 2)->nullable();
        $table->decimal('deep_fryer_polarity', 5, 2)->nullable();
        $table->timestamp('time')->nullable();
        $table->text('comment')->nullable();
        $table->timestamps();
    });
}

// create_shift_item_product_haccp_reviews_table
public function up(): void
{
    Schema::create('shift_item_product_haccp_reviews', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->unique()->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->boolean('is_reviewed')->default(false);
        $table->timestamp('reviewed_at')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 8: Fill visual control and quality management**
```php
// create_shift_item_visual_controls_table
public function up(): void
{
    Schema::create('shift_item_visual_controls', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->string('type'); // begin, end
        $table->timestamp('time')->nullable();
        $table->boolean('parts_without_damage')->default(false);
        $table->boolean('knifes_without_damage')->default(false);
        $table->boolean('hygiene_acceptable')->default(false);
        $table->boolean('sieve_control')->default(false);
        $table->timestamps();
    });
}

// create_shift_item_quality_managements_table
public function up(): void
{
    Schema::create('shift_item_quality_managements', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->unique()->constrained()->cascadeOnDelete();
        $table->boolean('machine_hygiene')->default(false);
        $table->boolean('employee_hygiene')->default(false);
        $table->boolean('allergenic_management')->default(false);
        $table->boolean('foreign_body_management')->default(false);
        $table->boolean('labeling')->default(false);
        $table->boolean('sieve')->default(false);
        $table->boolean('eject_checkweighter')->default(false);
        $table->boolean('bandstop_metal')->default(false);
        $table->timestamps();
    });
}
```

- [ ] **Step 9: Fill documentation tables**
```php
// create_shift_item_documentation_comment_type_shift_item_table (pivot)
public function up(): void
{
    Schema::create('shift_item_documentation_comment_type_shift_item', function (Blueprint $table) {
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('shift_item_documentation_comment_type_id')
              ->constrained('shift_item_documentation_comment_types')
              ->cascadeOnDelete();
        $table->timestamps();
        $table->primary(['shift_item_id', 'shift_item_documentation_comment_type_id']);
    });
}

// create_shift_item_documentations_table
public function up(): void
{
    Schema::create('shift_item_documentations', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->unique()->constrained()->cascadeOnDelete();
        $table->boolean('completed')->default(false);
        $table->timestamps();
    });
}

// create_shift_item_documentation_articles_table
public function up(): void
{
    Schema::create('shift_item_documentation_articles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('article_name_id')->constrained('article_names')->restrictOnDelete();
        $table->timestamps();
    });
}

// create_shift_item_documentation_article_goods_in_articles_table
public function up(): void
{
    Schema::create('shift_item_documentation_article_goods_in_articles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_documentation_article_id')
              ->constrained('shift_item_documentation_articles')
              ->cascadeOnDelete();
        $table->unsignedBigInteger('goods_in_article_id'); // FK added after goods_in_articles migration
        $table->timestamps();
    });
}

// create_shift_item_documentation_employees_table
public function up(): void
{
    Schema::create('shift_item_documentation_employees', function (Blueprint $table) {
        $table->id();
        $table->foreignId('shift_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('employee_id')->constrained()->restrictOnDelete();
        $table->foreignId('shift_item_documentation_employee_type_id')
              ->constrained('shift_item_documentation_employee_types')
              ->restrictOnDelete();
        $table->foreignId('work_step_id')->nullable()->constrained()->nullOnDelete();
        $table->timestamps();
    });
}
```

- [ ] **Step 10: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for shift item detail tables"
```

---

## Task 13: Tenant migrations — goods in and goods out

**Files:** 12 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_goods_ins_table
php artisan make:migration create_goods_in_articles_table
php artisan make:migration create_goods_in_haccps_table
php artisan make:migration create_goods_in_logs_table
php artisan make:migration create_goods_outs_table
php artisan make:migration create_goods_out_products_table
php artisan make:migration create_goods_out_haccps_table
php artisan make:migration create_goods_out_logs_table
php artisan make:migration create_collective_pickups_table
php artisan make:migration create_collective_pickup_items_table
php artisan make:migration create_collective_pickup_haccps_table
```

- [ ] **Step 2: Fill goods in tables**
```php
// create_goods_ins_table
public function up(): void
{
    Schema::create('goods_ins', function (Blueprint $table) {
        $table->id();
        $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
        $table->foreignId('status_id')->constrained('goods_in_statuses')->restrictOnDelete();
        $table->date('delivery_date')->nullable();
        $table->date('planned_delivery_date')->nullable();
        $table->string('delivery_slip')->nullable();
        $table->text('comment')->nullable();
        $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
        $table->timestamps();
    });
}

// create_goods_in_articles_table
public function up(): void
{
    Schema::create('goods_in_articles', function (Blueprint $table) {
        $table->id();
        $table->foreignId('goods_in_id')->constrained()->cascadeOnDelete();
        $table->foreignId('article_id')->constrained()->restrictOnDelete();
        $table->decimal('delivered_quantity', 10, 3)->default(0);
        $table->unsignedInteger('amount_of_units')->default(0);
        $table->date('mhd')->nullable();
        $table->unsignedSmallInteger('units_per_storage_area')->default(1);
        $table->boolean('is_warehoused')->default(false);
        $table->timestamps();
    });
}

// create_goods_in_haccps_table
public function up(): void
{
    Schema::create('goods_in_haccps', function (Blueprint $table) {
        $table->id();
        $table->foreignId('goods_in_id')->constrained()->cascadeOnDelete();
        $table->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->string('delivery_slip')->nullable();
        $table->json('view_control')->nullable();
        $table->decimal('temperature_cargo', 5, 2)->nullable();
        $table->decimal('temperature_between_goods', 5, 2)->nullable();
        $table->json('bio')->nullable();
        $table->timestamps();
    });
}

// create_goods_in_logs_table
public function up(): void
{
    Schema::create('goods_in_logs', function (Blueprint $table) {
        $table->id();
        $table->foreignId('goods_in_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->string('action');
        $table->text('description')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill goods out tables**
```php
// create_goods_outs_table
public function up(): void
{
    Schema::create('goods_outs', function (Blueprint $table) {
        $table->id();
        $table->foreignId('customer_address_id')->constrained()->restrictOnDelete();
        $table->foreignId('forwarder_id')->nullable()->constrained()->nullOnDelete();
        $table->foreignId('goods_out_status_id')->constrained('goods_out_statuses')->restrictOnDelete();
        $table->foreignId('ht_sender_name_id')->nullable()->constrained('ht_sender_names')->nullOnDelete();
        $table->string('delivery_slip')->nullable();
        $table->datetime('collection_at')->nullable();
        $table->datetime('delivery_at')->nullable();
        $table->string('customer_order_number')->nullable();
        $table->timestamps();
    });
}

// create_goods_out_products_table
public function up(): void
{
    Schema::create('goods_out_products', function (Blueprint $table) {
        $table->id();
        $table->foreignId('goods_out_id')->constrained()->cascadeOnDelete();
        $table->morphs('saleable'); // saleable_id, saleable_type
        $table->foreignId('pallet_type_id')->nullable()->constrained('pallet_types')->nullOnDelete();
        $table->decimal('ordered_amount', 10, 3)->default(0);
        $table->unsignedSmallInteger('units_per_pallet')->default(0);
        $table->boolean('is_external')->default(false);
        $table->unsignedSmallInteger('sequence_number')->default(0);
        $table->timestamps();
    });
}

// create_goods_out_haccps_table
public function up(): void
{
    Schema::create('goods_out_haccps', function (Blueprint $table) {
        $table->id();
        $table->foreignId('goods_out_id')->unique()->constrained()->cascadeOnDelete();
        $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->string('delivery_slip')->nullable();
        $table->json('view_control')->nullable();
        $table->decimal('temperature_cargo', 5, 2)->nullable();
        $table->json('bio')->nullable();
        $table->timestamps();
    });
}

// create_goods_out_logs_table
public function up(): void
{
    Schema::create('goods_out_logs', function (Blueprint $table) {
        $table->id();
        $table->foreignId('goods_out_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->string('action');
        $table->text('description')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Fill collective pickup tables**
```php
// create_collective_pickups_table
public function up(): void
{
    Schema::create('collective_pickups', function (Blueprint $table) {
        $table->id();
        $table->foreignId('forwarder_id')->nullable()->constrained()->nullOnDelete();
        $table->datetime('collection_at')->nullable();
        $table->string('status')->default('open'); // open, completed
        $table->timestamps();
    });
}

// create_collective_pickup_items_table
public function up(): void
{
    Schema::create('collective_pickup_items', function (Blueprint $table) {
        $table->id();
        $table->foreignId('collective_pickup_id')->constrained()->cascadeOnDelete();
        $table->foreignId('goods_out_id')->constrained()->restrictOnDelete();
        $table->timestamps();
    });
}

// create_collective_pickup_haccps_table
public function up(): void
{
    Schema::create('collective_pickup_haccps', function (Blueprint $table) {
        $table->id();
        $table->foreignId('collective_pickup_id')->unique()->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->json('view_control')->nullable();
        $table->decimal('temperature_cargo', 5, 2)->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for goods in and goods out"
```

---

## Task 14: Tenant migrations — warehouse and evaluation

**Files:** 10 migration files

- [ ] **Step 1: Create migrations**
```bash
php artisan make:migration create_warehouses_table
php artisan make:migration create_warehouse_rows_table
php artisan make:migration create_warehouse_columns_table
php artisan make:migration create_warehouse_slots_table
php artisan make:migration create_warehouse_items_table
php artisan make:migration create_warehouse_item_allocations_table
php artisan make:migration create_warehouse_item_blocks_table
php artisan make:migration create_warehouse_log_entries_table
php artisan make:migration create_warehouse_removals_table
php artisan make:migration create_fixed_costs_table
php artisan make:migration create_evaluation_fixed_costs_table
php artisan make:migration create_mhd_tastings_table
php artisan make:migration create_download_logs_table
```

- [ ] **Step 2: Fill warehouse tables**
```php
// create_warehouses_table
public function up(): void
{
    Schema::create('warehouses', function (Blueprint $table) {
        $table->id();
        $table->string('slug')->unique();
        $table->string('name');
        $table->unsignedSmallInteger('sort_number')->default(0);
        $table->boolean('is_external')->default(false);
        $table->timestamps();
    });
}

// create_warehouse_rows_table
public function up(): void
{
    Schema::create('warehouse_rows', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
        $table->string('name');
        $table->unsignedSmallInteger('sort_number')->default(0);
        $table->timestamps();
    });
}

// create_warehouse_columns_table
public function up(): void
{
    Schema::create('warehouse_columns', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_row_id')->constrained()->cascadeOnDelete();
        $table->string('name');
        $table->unsignedSmallInteger('sort_number')->default(0);
        $table->timestamps();
    });
}

// create_warehouse_slots_table
public function up(): void
{
    Schema::create('warehouse_slots', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_column_id')->constrained()->cascadeOnDelete();
        $table->string('name');
        $table->timestamps();
    });
}

// create_warehouse_items_table
public function up(): void
{
    Schema::create('warehouse_items', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_slot_id')->nullable()->constrained()->nullOnDelete();
        $table->morphs('item'); // item_id, item_type
        $table->decimal('amount', 10, 3)->default(0);
        $table->decimal('reserved', 10, 3)->default(0);
        $table->decimal('blocked', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_warehouse_item_allocations_table
public function up(): void
{
    Schema::create('warehouse_item_allocations', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_item_id')->constrained()->cascadeOnDelete();
        $table->morphs('allocator'); // allocator_id, allocator_type
        $table->decimal('amount', 10, 3)->default(0);
        $table->decimal('old_amount', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_warehouse_item_blocks_table
public function up(): void
{
    Schema::create('warehouse_item_blocks', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_slot_id')->unique()->constrained()->cascadeOnDelete();
        $table->text('reason')->nullable();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->timestamps();
    });
}

// create_warehouse_log_entries_table
public function up(): void
{
    Schema::create('warehouse_log_entries', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->string('action');
        $table->decimal('amount_before', 10, 3)->default(0);
        $table->decimal('amount_after', 10, 3)->default(0);
        $table->timestamps();
    });
}

// create_warehouse_removals_table
public function up(): void
{
    Schema::create('warehouse_removals', function (Blueprint $table) {
        $table->id();
        $table->foreignId('warehouse_item_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->decimal('amount', 10, 3);
        $table->text('reason')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 3: Fill evaluation and misc tables**
```php
// create_fixed_costs_table
public function up(): void
{
    Schema::create('fixed_costs', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->unsignedInteger('amount_in_cent')->default(0);
        $table->date('date_from');
        $table->date('date_to')->nullable();
        $table->timestamps();
    });
}

// create_evaluation_fixed_costs_table
public function up(): void
{
    Schema::create('evaluation_fixed_costs', function (Blueprint $table) {
        $table->id();
        $table->unsignedInteger('price_in_cent')->default(0);
        $table->timestamps();
    });
}

// create_mhd_tastings_table
public function up(): void
{
    Schema::create('mhd_tastings', function (Blueprint $table) {
        $table->id();
        $table->foreignId('product_id')->constrained()->cascadeOnDelete();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->date('tasted_at');
        $table->text('notes')->nullable();
        $table->timestamps();
    });
}

// create_download_logs_table
public function up(): void
{
    Schema::create('download_logs', function (Blueprint $table) {
        $table->id();
        $table->morphs('entity');
        $table->morphs('user');
        $table->timestamps();
    });
}
```

- [ ] **Step 4: Add Sanctum migration to tenant DB**

Create `database/migrations/XXXX_create_personal_access_tokens_table.php`:
```php
public function up(): void
{
    Schema::create('personal_access_tokens', function (Blueprint $table) {
        $table->id();
        $table->morphs('tokenable');
        $table->string('name');
        $table->string('token', 64)->unique();
        $table->text('abilities')->nullable();
        $table->timestamp('last_used_at')->nullable();
        $table->timestamp('expires_at')->nullable();
        $table->timestamps();
    });
}
```

- [ ] **Step 5: Commit**
```bash
git add .
git commit -m "feat: tenant migrations for warehouse, evaluation, and misc tables"
```

---

## Task 15: Core Eloquent models

**Files:** `app/Models/*.php` (User, Role, and key tenant models)

- [ ] **Step 1: Update `app/Models/User.php`**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $fillable = ['name', 'email', 'password', 'is_active'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = ['is_active' => 'boolean', 'password' => 'hashed'];

    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }

    public function hasRole(string $code): bool
    {
        return $this->roles->contains('code', $code);
    }

    public function hasRoleIn(array $codes): bool
    {
        return $this->roles->whereIn('code', $codes)->isNotEmpty();
    }

    public function isAdmin(): bool        { return $this->hasRole('admin'); }
    public function isManager(): bool      { return $this->hasRole('manager'); }
    public function isManagerOrHigher(): bool { return $this->hasRoleIn(['manager', 'admin']); }
}
```

- [ ] **Step 2: Create `app/Models/Role.php`**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    protected $fillable = ['code', 'name', 'description'];

    public function users()
    {
        return $this->belongsToMany(User::class);
    }
}
```

- [ ] **Step 3: Commit**
```bash
git add .
git commit -m "feat: User and Role models with role helpers"
```

---

## Task 16: Role middleware and central key middleware

**Files:** `app/Http/Middleware/CheckRole.php`, `app/Http/Middleware/CheckCentralKey.php`

- [ ] **Step 1: Write failing test for role middleware**

Create `tests/Feature/Auth/RoleMiddlewareTest.php`:
```php
<?php

namespace Tests\Feature\Auth;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);
    }

    public function test_manager_can_access_manager_route(): void
    {
        $this->tenant->run(function () {
            $role = Role::create(['code' => 'manager', 'name' => 'Manager']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $token = $user->createToken('test')->plainTextToken;

            $response = $this->withHeader('X-Tenant', 'test')
                ->withHeader('Authorization', "Bearer $token")
                ->getJson('/api/settings/users');

            $response->assertStatus(200);
        });
    }

    public function test_worker_cannot_access_manager_route(): void
    {
        $this->tenant->run(function () {
            $role = Role::create(['code' => 'worker', 'name' => 'Worker']);
            $user = User::factory()->create();
            $user->roles()->attach($role);
            $token = $user->createToken('test')->plainTextToken;

            $response = $this->withHeader('X-Tenant', 'test')
                ->withHeader('Authorization', "Bearer $token")
                ->getJson('/api/settings/users');

            $response->assertStatus(403);
        });
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**
```bash
php artisan test tests/Feature/Auth/RoleMiddlewareTest.php
```
Expected: FAIL

- [ ] **Step 3: Create `app/Http/Middleware/CheckRole.php`**
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckRole
{
    public function handle(Request $request, Closure $next, string ...$roles): mixed
    {
        $user = $request->user();

        if (!$user || !$user->hasRoleIn($roles)) {
            abort(403, 'Insufficient permissions.');
        }

        return $next($request);
    }
}
```

- [ ] **Step 4: Create `app/Http/Middleware/CheckCentralKey.php`**
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CheckCentralKey
{
    public function handle(Request $request, Closure $next): mixed
    {
        $key = config('app.central_api_key');

        if (!$key || $request->header('X-Central-Key') !== $key) {
            abort(401, 'Invalid central API key.');
        }

        return $next($request);
    }
}
```

- [ ] **Step 5: Add `CENTRAL_API_KEY` to `.env.example` and `config/app.php`**

In `.env.example`:
```
CENTRAL_API_KEY=your-secret-key-here
```

In `config/app.php`, add to the array:
```php
'central_api_key' => env('CENTRAL_API_KEY'),
```

- [ ] **Step 6: Run role middleware test — expect it still fails (route not created yet)**

That is expected — the test will pass after Task 17 wires up the routes.

- [ ] **Step 7: Commit**
```bash
git add .
git commit -m "feat: CheckRole and CheckCentralKey middleware"
```

---

## Task 17: Central routes — tenant CRUD

**Files:** `routes/central.php`, `app/Http/Controllers/Central/TenantController.php`

- [ ] **Step 1: Write failing test for tenant creation**

Create `tests/Feature/Central/TenantProvisioningTest.php`:
```php
<?php

namespace Tests\Feature\Central;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantProvisioningTest extends TestCase
{
    use RefreshDatabase;

    private string $centralKey = 'test-central-key';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.central_api_key' => $this->centralKey]);
    }

    public function test_can_create_tenant(): void
    {
        $response = $this->withHeader('X-Central-Key', $this->centralKey)
            ->postJson('/central/tenants', [
                'id'       => 'acme',
                'name'     => 'Acme Foods',
                'subdomain'=> 'acme',
                'admin_email'    => 'admin@acme.com',
                'admin_password' => 'password123',
            ]);

        $response->assertStatus(201)
                 ->assertJsonPath('data.id', 'acme');

        $this->assertDatabaseHas('tenants', ['id' => 'acme']);
    }

    public function test_cannot_create_tenant_without_central_key(): void
    {
        $response = $this->postJson('/central/tenants', [
            'id' => 'acme', 'name' => 'Acme',
        ]);

        $response->assertStatus(401);
    }

    public function test_can_list_tenants(): void
    {
        $this->withHeader('X-Central-Key', $this->centralKey)
             ->postJson('/central/tenants', [
                 'id' => 'acme', 'name' => 'Acme Foods', 'subdomain' => 'acme',
                 'admin_email' => 'admin@acme.com', 'admin_password' => 'password',
             ]);

        $response = $this->withHeader('X-Central-Key', $this->centralKey)
            ->getJson('/central/tenants');

        $response->assertStatus(200)
                 ->assertJsonCount(1, 'data');
    }

    public function test_can_delete_tenant(): void
    {
        $this->withHeader('X-Central-Key', $this->centralKey)
             ->postJson('/central/tenants', [
                 'id' => 'acme', 'name' => 'Acme', 'subdomain' => 'acme',
                 'admin_email' => 'admin@acme.com', 'admin_password' => 'password',
             ]);

        $response = $this->withHeader('X-Central-Key', $this->centralKey)
            ->deleteJson('/central/tenants/acme');

        $response->assertStatus(204);
        $this->assertDatabaseMissing('tenants', ['id' => 'acme']);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**
```bash
php artisan test tests/Feature/Central/TenantProvisioningTest.php
```
Expected: FAIL

- [ ] **Step 3: Create `routes/central.php`**
```php
<?php

use App\Http\Controllers\Central\TenantController;
use Illuminate\Support\Facades\Route;

Route::middleware('central')->prefix('central')->group(function () {
    Route::get('tenants', [TenantController::class, 'index']);
    Route::post('tenants', [TenantController::class, 'store']);
    Route::delete('tenants/{tenant}', [TenantController::class, 'destroy']);
});
```

- [ ] **Step 4: Create `app/Http/Controllers/Central/TenantController.php`**
```php
<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Tenant::with('domains')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'             => 'required|string|unique:tenants,id|alpha_dash',
            'name'           => 'required|string|max:255',
            'subdomain'      => 'required|string|alpha_dash',
            'admin_email'    => 'required|email',
            'admin_password' => 'required|string|min:8',
        ]);

        $tenant = Tenant::create([
            'id'   => $validated['id'],
            'name' => $validated['name'],
        ]);

        $tenant->domains()->create([
            'domain' => $validated['subdomain'] . '.' . config('app.domain', 'localhost'),
        ]);

        // Store admin credentials to seed into the tenant DB
        $tenant->update([
            'data' => [
                'admin_email'    => $validated['admin_email'],
                'admin_password' => $validated['admin_password'],
            ],
        ]);

        return response()->json(['data' => $tenant->fresh('domains')], 201);
    }

    public function destroy(Tenant $tenant): JsonResponse
    {
        $tenant->delete();
        return response()->json(null, 204);
    }
}
```

- [ ] **Step 5: Run tests**
```bash
php artisan test tests/Feature/Central/TenantProvisioningTest.php
```
Expected: PASS (all 4 tests)

- [ ] **Step 6: Commit**
```bash
git add .
git commit -m "feat: central tenant CRUD routes and controller"
```

---

## Task 18: Tenant auth routes — login, logout, me

**Files:** `app/Http/Controllers/Auth/AuthController.php`

- [ ] **Step 1: Write failing test**

Create `tests/Feature/Auth/AuthenticationTest.php`:
```php
<?php

namespace Tests\Feature\Auth;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::create(['id' => 'test', 'name' => 'Test']);
        $this->tenant->domains()->create(['domain' => 'test.localhost']);
    }

    public function test_user_can_login(): void
    {
        $this->tenant->run(function () {
            User::factory()->create([
                'email'    => 'admin@test.com',
                'password' => bcrypt('password'),
            ]);
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->postJson('/api/auth/login', [
                'email'    => 'admin@test.com',
                'password' => 'password',
            ]);

        $response->assertStatus(200)
                 ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->tenant->run(function () {
            User::factory()->create(['email' => 'admin@test.com', 'password' => bcrypt('correct')]);
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->postJson('/api/auth/login', [
                'email'    => 'admin@test.com',
                'password' => 'wrong',
            ]);

        $response->assertStatus(401);
    }

    public function test_authenticated_user_can_fetch_me(): void
    {
        $token = null;
        $this->tenant->run(function () use (&$token) {
            $user  = User::factory()->create();
            $token = $user->createToken('test')->plainTextToken;
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer $token")
            ->getJson('/api/auth/me');

        $response->assertStatus(200)->assertJsonStructure(['data' => ['id', 'email']]);
    }

    public function test_user_can_logout(): void
    {
        $token = null;
        $this->tenant->run(function () use (&$token) {
            $user  = User::factory()->create();
            $token = $user->createToken('test')->plainTextToken;
        });

        $response = $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer $token")
            ->postJson('/api/auth/logout');

        $response->assertStatus(200);
    }
}
```

- [ ] **Step 2: Run test to confirm it fails**
```bash
php artisan test tests/Feature/Auth/AuthenticationTest.php
```
Expected: FAIL

- [ ] **Step 3: Create `app/Http/Controllers/Auth/AuthController.php`**
```php
<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $user  = Auth::user();
        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'data' => [
                'token' => $token,
                'user'  => [
                    'id'    => $user->id,
                    'name'  => $user->name,
                    'email' => $user->email,
                    'roles' => $user->roles->pluck('code'),
                ],
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('roles');

        return response()->json([
            'data' => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('code'),
            ],
        ]);
    }
}
```

- [ ] **Step 4: Run tests**
```bash
php artisan test tests/Feature/Auth/AuthenticationTest.php
```
Expected: PASS (all 4 tests)

- [ ] **Step 5: Commit**
```bash
git add .
git commit -m "feat: tenant auth routes — login, logout, me"
```

---

## Task 19: TenantDatabaseSeeder

**Files:** `database/seeders/TenantDatabaseSeeder.php`

- [ ] **Step 1: Create seeder**
```bash
php artisan make:seeder TenantDatabaseSeeder
```

- [ ] **Step 2: Fill `database/seeders/TenantDatabaseSeeder.php`**
```php
<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TenantDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedRoles();
        $this->seedLookups();
        $this->seedAdminUser();
    }

    private function seedRoles(): void
    {
        $roles = [
            ['code' => 'admin',   'name' => 'Administrator', 'description' => 'Full system access'],
            ['code' => 'manager', 'name' => 'Manager',       'description' => 'All modules including evaluation and settings'],
            ['code' => 'pro',     'name' => 'Professional',  'description' => 'Production, goods, warehouse operations'],
            ['code' => 'worker',  'name' => 'Worker',        'description' => 'Shift operations, tablet interface'],
        ];

        foreach ($roles as $role) {
            Role::firstOrCreate(['code' => $role['code']], $role);
        }
    }

    private function seedLookups(): void
    {
        $shiftTypes = [
            ['code' => 'early', 'name' => 'Early',  'start_time' => '06:00', 'end_time' => '13:00', 'break_minutes' => 90],
            ['code' => 'late',  'name' => 'Late',   'start_time' => '13:00', 'end_time' => '20:00', 'break_minutes' => 90],
            ['code' => 'night', 'name' => 'Night',  'start_time' => '20:00', 'end_time' => '05:00', 'break_minutes' => 90],
        ];
        foreach ($shiftTypes as $type) {
            \App\Models\ShiftType::firstOrCreate(['code' => $type['code']], $type);
        }

        $shiftStates = [
            ['code' => 'scheduled',  'name' => 'Scheduled'],
            ['code' => 'production', 'name' => 'In Production'],
            ['code' => 'prove',      'name' => 'Prove'],
            ['code' => 'completed',  'name' => 'Completed'],
        ];
        foreach ($shiftStates as $state) {
            \App\Models\ShiftState::firstOrCreate(['code' => $state['code']], $state);
        }

        $goodsInStatuses = [
            ['code' => 'open',       'name' => 'Open'],
            ['code' => 'warehoused', 'name' => 'Warehoused'],
            ['code' => 'completed',  'name' => 'Completed'],
        ];
        foreach ($goodsInStatuses as $status) {
            \App\Models\GoodsInStatus::firstOrCreate(['code' => $status['code']], $status);
        }

        $goodsOutStatuses = [
            ['code' => 'open',      'name' => 'Open'],
            ['code' => 'packed',    'name' => 'Packed'],
            ['code' => 'completed', 'name' => 'Completed'],
        ];
        foreach ($goodsOutStatuses as $status) {
            \App\Models\GoodsOutStatus::firstOrCreate(['code' => $status['code']], $status);
        }
    }

    private function seedAdminUser(): void
    {
        $tenantData = tenant('data') ?? [];
        $email      = $tenantData['admin_email']    ?? 'admin@example.com';
        $password   = $tenantData['admin_password'] ?? 'password';

        $admin = User::firstOrCreate(
            ['email' => $email],
            ['name' => 'Admin', 'password' => Hash::make($password), 'is_active' => true]
        );

        $adminRole = Role::where('code', 'admin')->first();
        if ($adminRole && !$admin->roles->contains($adminRole)) {
            $admin->roles()->attach($adminRole);
        }
    }
}
```

- [ ] **Step 3: Commit**
```bash
git add .
git commit -m "feat: TenantDatabaseSeeder with roles, lookups, and admin user"
```

---

## Task 20: Swagger base configuration

**Files:** `config/l5-swagger.php`, `app/Http/Controllers/Controller.php`

- [ ] **Step 1: Update `config/l5-swagger.php`** (key sections)
```php
'defaults' => [
    'routes' => [
        'api' => '/api/documentation',
    ],
    'paths' => [
        'annotations' => base_path('app'),
    ],
],
```

- [ ] **Step 2: Add OpenAPI base annotation to `app/Http/Controllers/Controller.php`**
```php
<?php

namespace App\Http\Controllers;

/**
 * @OA\Info(
 *     title="Clever OS v2 API",
 *     version="2.0.0",
 *     description="Multi-tenant ERP API for food manufacturing"
 * )
 *
 * @OA\SecurityScheme(
 *     securityScheme="sanctum",
 *     type="http",
 *     scheme="bearer"
 * )
 *
 * @OA\Parameter(
 *     parameter="X-Tenant",
 *     name="X-Tenant",
 *     in="header",
 *     required=false,
 *     description="Tenant ID — required when not using subdomain routing",
 *     @OA\Schema(type="string", example="acme")
 * )
 */
abstract class Controller {}
```

- [ ] **Step 3: Add swagger route to `routes/api.php` outside tenancy middleware**
```php
// At top of routes/api.php, before the tenancy middleware group:
Route::get('documentation', function () {
    return redirect('/api/documentation');
});
```

- [ ] **Step 4: Generate swagger docs**
```bash
php artisan l5-swagger:generate
```
Expected: `public/api-docs/api-docs.json` created.

- [ ] **Step 5: Commit**
```bash
git add .
git commit -m "feat: Swagger/OpenAPI base configuration"
```

---

## Task 21: Run full test suite

- [ ] **Step 1: Run all tests**
```bash
php artisan test
```
Expected: All tests pass.

- [ ] **Step 2: Verify tenant lifecycle end-to-end**
```bash
php artisan tinker
```
```php
$tenant = App\Models\Central\Tenant::create(['id' => 'demo', 'name' => 'Demo']);
$tenant->domains()->create(['domain' => 'demo.localhost']);
// stancl/tenancy fires TenantCreated → CreateDatabase → MigrateDatabase → SeedDatabase
// Verify tenant DB was created:
tenancy()->initialize($tenant);
App\Models\Role::all()->pluck('code'); // ['admin', 'manager', 'pro', 'worker']
tenancy()->end();
```
Expected: Roles seeded in tenant DB.

- [ ] **Step 3: Final commit**
```bash
git add .
git commit -m "chore: foundation phase complete — all tests passing"
```

---

## Phase 1 Complete

The foundation is in place:
- Laravel 12 project at `/projects/clever-os-v2`
- stancl/tenancy v3 with subdomain + header identification
- All ~80 tenant database migrations
- TenantDatabaseSeeder (roles, lookups, admin user)
- Central tenant CRUD (X-Central-Key protected)
- Tenant auth (login/logout/me via Sanctum)
- Role middleware
- Swagger base

**Next:** Write Plan 2 — Settings & Master Data (users, employees, articles, work steps, forwarders, pallet types, warehouse structure). That plan will add all CRUD endpoints to the working foundation.
