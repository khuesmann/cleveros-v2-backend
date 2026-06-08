# Company Settings Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a tenant-scoped Company settings page where users can enter company info and upload a logo, with the logo used in non-delivery-note PDFs (starting with GoodsIn Bestellung).

**Architecture:** Singleton `company_settings` table with `CompanySetting::getInstance()` as the access point. Controller exposes `GET /api/settings/company` and `POST /api/settings/company`. `GoodsInBestellungController` is updated to pull the logo from `CompanySetting` instead of the delivery note template. Frontend is a single-form page (no slide-over) at `/settings/company`.

**Tech Stack:** Laravel 12, Stancl Tenancy, DomPDF, Nuxt 4, Tailwind CSS

---

## File Map

| Action | Path |
|---|---|
| Create | `database/migrations/tenant/2026_06_08_000001_create_company_settings_table.php` |
| Create | `app/Models/CompanySetting.php` |
| Create | `app/Http/Resources/Settings/CompanySettingResource.php` |
| Create | `app/Http/Controllers/Settings/CompanySettingController.php` |
| Create | `tests/Feature/Settings/CompanySettingTest.php` |
| Modify | `routes/settings.php` |
| Modify | `app/Http/Controllers/GoodsIn/GoodsInBestellungController.php` |
| Modify | `tests/Feature/GoodsIn/GoodsInBestellungTest.php` |
| Create | `frontend/app/pages/settings/company.vue` |
| Modify | `frontend/app/components/SettingsSidebar.vue` |

---

## Task 1: Feature Tests

Write all backend feature tests first so they define the contract.

**Files:**
- Create: `tests/Feature/Settings/CompanySettingTest.php`

- [ ] **Step 1: Write the test file**

```php
<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\CompanySetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanySettingTest extends TestCase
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

    public function test_show_returns_empty_settings(): void
    {
        $this->asManager()->getJson('/api/settings/company')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'company_name', 'street', 'city', 'zip', 'country',
                    'phone', 'email', 'vat_number', 'website', 'logo_url',
                ],
            ])
            ->assertJsonPath('data.company_name', null)
            ->assertJsonPath('data.logo_url', null);
    }

    public function test_can_update_text_fields(): void
    {
        $this->asManager()->postJson('/api/settings/company', [
            'company_name' => 'Musterfirma GmbH',
            'street'       => 'Musterstraße 1',
            'city'         => 'Musterstadt',
            'zip'          => '12345',
            'country'      => 'Deutschland',
            'phone'        => '+49 123 456789',
            'email'        => 'info@musterfirma.de',
            'vat_number'   => 'DE123456789',
            'website'      => 'https://musterfirma.de',
        ])->assertStatus(200)
          ->assertJsonPath('data.company_name', 'Musterfirma GmbH')
          ->assertJsonPath('data.street', 'Musterstraße 1')
          ->assertJsonPath('data.email', 'info@musterfirma.de')
          ->assertJsonPath('data.logo_url', null);
    }

    public function test_update_is_idempotent(): void
    {
        $this->asManager()->postJson('/api/settings/company', ['company_name' => 'First GmbH']);
        $this->asManager()->postJson('/api/settings/company', ['company_name' => 'Second GmbH'])
            ->assertStatus(200)
            ->assertJsonPath('data.company_name', 'Second GmbH');

        $this->tenant->run(fn () =>
            $this->assertSame(1, CompanySetting::count())
        );
    }

    public function test_can_upload_logo(): void
    {
        Storage::fake('public');

        $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->post('/api/settings/company', [
                'logo' => UploadedFile::fake()->image('logo.png'),
            ])->assertStatus(200);

        $this->tenant->run(function () {
            $setting = CompanySetting::getInstance();
            $this->assertNotNull($setting->logo_path);
            Storage::disk('public')->assertExists($setting->logo_path);
        });
    }

    public function test_replaces_old_logo_on_upload(): void
    {
        Storage::fake('public');

        $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->post('/api/settings/company', [
                'logo' => UploadedFile::fake()->image('first.png'),
            ]);

        $firstPath = $this->tenant->run(fn () => CompanySetting::getInstance()->logo_path);
        $this->assertNotNull($firstPath);

        $this->withHeader('X-Tenant', 'test')
            ->withHeader('Authorization', "Bearer {$this->token}")
            ->post('/api/settings/company', [
                'logo' => UploadedFile::fake()->image('second.png'),
            ]);

        Storage::disk('public')->assertMissing($firstPath);

        $this->tenant->run(function () {
            $setting = CompanySetting::getInstance();
            $this->assertNotNull($setting->logo_path);
            Storage::disk('public')->assertExists($setting->logo_path);
        });
    }
}
```

- [ ] **Step 2: Run the tests to verify they fail**

```bash
php artisan test tests/Feature/Settings/CompanySettingTest.php
```

Expected: FAIL — `Class "App\Models\CompanySetting" not found` or similar. If you see a different error, that is fine as long as tests are not passing.

---

## Task 2: Migration

**Files:**
- Create: `database/migrations/tenant/2026_06_08_000001_create_company_settings_table.php`

- [ ] **Step 1: Write the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->nullable();
            $table->string('street')->nullable();
            $table->string('city')->nullable();
            $table->string('zip', 20)->nullable();
            $table->string('country')->nullable();
            $table->string('phone', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('vat_number', 100)->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
```

- [ ] **Step 2: Commit**

```bash
git add database/migrations/tenant/2026_06_08_000001_create_company_settings_table.php
git commit -m "feat: add company_settings migration"
```

---

## Task 3: Model

**Files:**
- Create: `app/Models/CompanySetting.php`

- [ ] **Step 1: Write the model**

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'company_name',
        'street',
        'city',
        'zip',
        'country',
        'phone',
        'email',
        'vat_number',
        'website',
    ];

    public static function getInstance(): static
    {
        return static::firstOrCreate([]);
    }
}
```

Note: `logo_path` is intentionally absent from `$fillable` — it is set explicitly in the controller after the file is stored, matching the pattern in `DeliveryNoteTemplate`.

- [ ] **Step 2: Commit**

```bash
git add app/Models/CompanySetting.php
git commit -m "feat: add CompanySetting model"
```

---

## Task 4: Resource

**Files:**
- Create: `app/Http/Resources/Settings/CompanySettingResource.php`

- [ ] **Step 1: Write the resource**

```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CompanySettingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'company_name' => $this->company_name,
            'street'       => $this->street,
            'city'         => $this->city,
            'zip'          => $this->zip,
            'country'      => $this->country,
            'phone'        => $this->phone,
            'email'        => $this->email,
            'vat_number'   => $this->vat_number,
            'website'      => $this->website,
            'logo_url'     => $this->logo_path
                ? Storage::disk('public')->url($this->logo_path)
                : null,
        ];
    }
}
```

- [ ] **Step 2: Commit**

```bash
git add app/Http/Resources/Settings/CompanySettingResource.php
git commit -m "feat: add CompanySettingResource"
```

---

## Task 5: Controller + Routes

**Files:**
- Create: `app/Http/Controllers/Settings/CompanySettingController.php`
- Modify: `routes/settings.php`

- [ ] **Step 1: Write the controller**

```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\CompanySettingResource;
use App\Models\CompanySetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CompanySettingController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => new CompanySettingResource(CompanySetting::getInstance())]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => 'nullable|string|max:255',
            'street'       => 'nullable|string|max:255',
            'city'         => 'nullable|string|max:255',
            'zip'          => 'nullable|string|max:20',
            'country'      => 'nullable|string|max:255',
            'phone'        => 'nullable|string|max:100',
            'email'        => 'nullable|string|max:255',
            'vat_number'   => 'nullable|string|max:100',
            'website'      => 'nullable|string|max:255',
            'logo'         => 'nullable|file|mimes:jpg,jpeg,png,svg|max:2048',
        ]);

        $setting = CompanySetting::getInstance();
        $setting->update(collect($validated)->except('logo')->all());

        if ($request->hasFile('logo')) {
            if ($setting->logo_path) {
                Storage::disk('public')->delete($setting->logo_path);
            }
            $ext  = $request->file('logo')->getClientOriginalExtension();
            $dir  = 'tenants/' . tenant('id') . '/company';
            $path = Storage::disk('public')->putFileAs($dir, $request->file('logo'), "logo.{$ext}");
            $setting->update(['logo_path' => $path]);
        }

        return response()->json(['data' => new CompanySettingResource($setting->fresh())]);
    }
}
```

- [ ] **Step 2: Register the routes in `routes/settings.php`**

Add the import at the top with the other `use` statements:

```php
use App\Http\Controllers\Settings\CompanySettingController;
```

Add these two lines inside the `Route::middleware(...)->prefix('settings')->group(...)` closure, after the existing routes (before the closing `}`):

```php
    Route::get('company',  [CompanySettingController::class, 'show']);
    Route::post('company', [CompanySettingController::class, 'update']);
```

- [ ] **Step 3: Run the feature tests**

```bash
php artisan test tests/Feature/Settings/CompanySettingTest.php
```

Expected: all 5 tests pass.

- [ ] **Step 4: Commit**

```bash
git add app/Http/Controllers/Settings/CompanySettingController.php routes/settings.php tests/Feature/Settings/CompanySettingTest.php
git commit -m "feat: add CompanySetting controller, resource and routes"
```

---

## Task 6: GoodsIn Bestellung Integration

Update `GoodsInBestellungController` to load the logo from `CompanySetting` instead of from the delivery note template's `logo_path`. Add a test verifying the PDF is still generated when a company logo is set.

**Files:**
- Modify: `app/Http/Controllers/GoodsIn/GoodsInBestellungController.php`
- Modify: `tests/Feature/GoodsIn/GoodsInBestellungTest.php`

- [ ] **Step 1: Add the test to `GoodsInBestellungTest.php`**

Add the following imports at the top of the file (after the existing `use` statements):

```php
use App\Models\CompanySetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
```

Add this test method to the class:

```php
public function test_uses_company_logo_when_set(): void
{
    Storage::fake('public');

    $goodsInId = null;
    $this->tenant->run(function () use (&$goodsInId) {
        $logo = UploadedFile::fake()->image('company-logo.png');
        $path = Storage::disk('public')->putFileAs('tenants/test/company', $logo, 'logo.png');
        CompanySetting::firstOrCreate([])->update(['logo_path' => $path]);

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
```

- [ ] **Step 2: Run the new test to verify it passes with current code**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInBestellungTest.php::test_uses_company_logo_when_set
```

Expected: PASS (the test only checks PDF output, not which logo source is used — it verifies the new code path doesn't break).

- [ ] **Step 3: Update `GoodsInBestellungController::print()`**

In `app/Http/Controllers/GoodsIn/GoodsInBestellungController.php`, add the import after the existing `use` statements:

```php
use App\Models\CompanySetting;
```

Replace:

```php
        $logoPath = $template->logo_path
            ? Storage::disk('public')->path($template->logo_path)
            : null;
```

With:

```php
        $companySetting = CompanySetting::getInstance();
        $logoPath = $companySetting->logo_path
            ? Storage::disk('public')->path($companySetting->logo_path)
            : null;
```

- [ ] **Step 4: Run all GoodsIn Bestellung tests**

```bash
php artisan test tests/Feature/GoodsIn/GoodsInBestellungTest.php
```

Expected: all tests pass.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/GoodsIn/GoodsInBestellungController.php tests/Feature/GoodsIn/GoodsInBestellungTest.php
git commit -m "feat: use company logo in GoodsIn Bestellung PDF"
```

---

## Task 7: Frontend — Company Settings Page

**Files:**
- Create: `frontend/app/pages/settings/company.vue`

- [ ] **Step 1: Write `company.vue`**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Company' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface CompanySetting {
  company_name: string | null
  street:       string | null
  city:         string | null
  zip:          string | null
  country:      string | null
  phone:        string | null
  email:        string | null
  vat_number:   string | null
  website:      string | null
  logo_url:     string | null
}

// ─── State ────────────────────────────────────────────────────────────────────

const api    = useApi()
const saving = ref(false)

const form = reactive({
  company_name: '',
  street:       '',
  city:         '',
  zip:          '',
  country:      '',
  phone:        '',
  email:        '',
  vat_number:   '',
  website:      '',
})

const logoFile    = ref<File | null>(null)
const logoPreview = ref<string | null>(null)

// ─── Fetch ────────────────────────────────────────────────────────────────────

async function fetchSettings() {
  const res = await api.get<{ data: CompanySetting }>('/api/settings/company')
  const d = res.data
  form.company_name = d.company_name ?? ''
  form.street       = d.street       ?? ''
  form.city         = d.city         ?? ''
  form.zip          = d.zip          ?? ''
  form.country      = d.country      ?? ''
  form.phone        = d.phone        ?? ''
  form.email        = d.email        ?? ''
  form.vat_number   = d.vat_number   ?? ''
  form.website      = d.website      ?? ''
  logoPreview.value = d.logo_url
}

await useAsyncData('company-settings', fetchSettings)

// ─── Logo ─────────────────────────────────────────────────────────────────────

function onLogoChange(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0] ?? null
  logoFile.value = file
  if (file) {
    logoPreview.value = URL.createObjectURL(file)
  }
}

// ─── Save ─────────────────────────────────────────────────────────────────────

async function save() {
  saving.value = true
  try {
    const body = new FormData()
    body.append('company_name', form.company_name)
    body.append('street',       form.street)
    body.append('city',         form.city)
    body.append('zip',          form.zip)
    body.append('country',      form.country)
    body.append('phone',        form.phone)
    body.append('email',        form.email)
    body.append('vat_number',   form.vat_number)
    body.append('website',      form.website)
    if (logoFile.value) body.append('logo', logoFile.value)
    await api.post('/api/settings/company', body)
    logoFile.value = null
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="p-6 max-w-2xl">
    <h1 class="text-xl font-semibold text-slate-900 mb-6">Company</h1>

    <form class="flex flex-col gap-5" @submit.prevent="save">

      <!-- Logo -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Logo</label>
        <div v-if="logoPreview" class="mb-2">
          <img :src="logoPreview" alt="Company logo" class="h-16 object-contain border border-slate-200 rounded p-1" />
        </div>
        <input
          type="file"
          accept=".jpg,.jpeg,.png,.svg"
          class="text-sm text-slate-500"
          @change="onLogoChange"
        />
      </div>

      <!-- Company Name -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Company Name</label>
        <input
          v-model="form.company_name"
          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
        />
      </div>

      <!-- Street -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Street</label>
        <input
          v-model="form.street"
          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
        />
      </div>

      <!-- City + ZIP -->
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">City</label>
          <input
            v-model="form.city"
            class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
          />
        </div>
        <div>
          <label class="block text-sm font-medium text-slate-700 mb-1">ZIP</label>
          <input
            v-model="form.zip"
            class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
          />
        </div>
      </div>

      <!-- Country -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Country</label>
        <input
          v-model="form.country"
          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
        />
      </div>

      <!-- Phone -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Phone</label>
        <input
          v-model="form.phone"
          type="tel"
          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
        />
      </div>

      <!-- Email -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Email</label>
        <input
          v-model="form.email"
          type="email"
          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
        />
      </div>

      <!-- VAT Number -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">VAT Number</label>
        <input
          v-model="form.vat_number"
          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
        />
      </div>

      <!-- Website -->
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Website</label>
        <input
          v-model="form.website"
          type="url"
          class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
        />
      </div>

      <div>
        <button
          type="submit"
          :disabled="saving"
          class="px-6 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700 disabled:opacity-50"
        >{{ saving ? 'Saving…' : 'Save' }}</button>
      </div>

    </form>
  </div>
</template>
```

- [ ] **Step 2: Commit**

```bash
git add frontend/app/pages/settings/company.vue
git commit -m "feat: add Company settings page"
```

---

## Task 8: Sidebar

Add the Company entry at the top of the settings sidebar, above the Setup section.

**Files:**
- Modify: `frontend/app/components/SettingsSidebar.vue`

- [ ] **Step 1: Update the `sections` array in `SettingsSidebar.vue`**

The current `sections` array starts with `Setup`. Insert a new section before it:

Replace the beginning of the `sections` array (the opening `[` through the end of the first `Setup` object) with:

```js
const sections = [
  {
    label: 'Company',
    items: [
      { label: 'Company', to: '/settings/company' },
    ],
  },
  {
    label: 'Setup',
    items: [
      { label: 'Warehouses',        to: '/settings/warehouses' },
      { label: 'Article Sub-Types', to: '/settings/article-sub-types' },
      { label: 'Article Names',     to: '/settings/article-names' },
    ],
  },
```

Leave the rest of the array (`Master Data`, `Documents`, `HR`) unchanged.

- [ ] **Step 2: Commit**

```bash
git add frontend/app/components/SettingsSidebar.vue
git commit -m "feat: add Company entry to settings sidebar"
```

---

## Task 9: Full Test Run

- [ ] **Step 1: Run all backend tests**

```bash
php artisan test
```

Expected: all tests pass, including `CompanySettingTest` (5 tests) and `GoodsInBestellungTest` (3 tests).

- [ ] **Step 2: Verify no regressions in delivery note tests**

```bash
php artisan test tests/Feature/Settings/DeliveryNoteTemplateTest.php
```

Expected: all existing delivery note template tests pass unchanged.
