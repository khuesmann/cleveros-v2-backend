# Template Variables Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add a global key/value template variable system with a settings CRUD UI and automatic `{{key}}` → value substitution in delivery note PDF generation.

**Architecture:** A `template_variables` tenant table stores `key`/`value` pairs. A static `TemplateVariable::resolve()` method handles substitution and is called in both the preview and download PDF controllers. The frontend follows the existing slide-over panel pattern from `delivery-note-templates.vue`.

**Tech Stack:** Laravel 12 (Eloquent, Form Requests, API Resources), Nuxt 4 (Vue 3 Composition API, `useApi` composable), DomPDF via `barryvdh/laravel-dompdf`.

---

### Task 1: Migration and Model

**Files:**
- Create: `database/migrations/tenant/2026_06_03_000001_create_template_variables_table.php`
- Create: `app/Models/TemplateVariable.php`

- [ ] **Step 1: Create the migration**

Create `database/migrations/tenant/2026_06_03_000001_create_template_variables_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('template_variables', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->text('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('template_variables');
    }
};
```

- [ ] **Step 2: Create the model**

Create `app/Models/TemplateVariable.php`:

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TemplateVariable extends Model
{
    protected $fillable = ['key', 'value'];

    public static function resolve(string $text): string
    {
        if (trim($text) === '') return $text;

        $map = static::pluck('value', 'key')->all();
        if (empty($map)) return $text;

        $search  = array_map(fn ($k) => '{{'.$k.'}}', array_keys($map));
        $replace = array_values($map);

        return str_replace($search, $replace, $text);
    }
}
```

- [ ] **Step 3: Commit**

```bash
git add database/migrations/tenant/2026_06_03_000001_create_template_variables_table.php \
        app/Models/TemplateVariable.php
git commit -m "feat: add TemplateVariable model and migration"
```

---

### Task 2: API Resource and Controller

**Files:**
- Create: `app/Http/Resources/Settings/TemplateVariableResource.php`
- Create: `app/Http/Controllers/Settings/TemplateVariableController.php`
- Modify: `routes/settings.php`

- [ ] **Step 1: Create the resource**

Create `app/Http/Resources/Settings/TemplateVariableResource.php`:

```php
<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Resources\Json\JsonResource;

class TemplateVariableResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'    => $this->id,
            'key'   => $this->key,
            'value' => $this->value,
        ];
    }
}
```

- [ ] **Step 2: Create the controller**

Create `app/Http/Controllers/Settings/TemplateVariableController.php`:

```php
<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\TemplateVariableResource;
use App\Models\TemplateVariable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TemplateVariableController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return TemplateVariableResource::collection(
            TemplateVariable::orderBy('key')
                ->paginate(min((int) request()->query('per_page', 25), 2000))
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key'   => 'required|regex:/^[a-z0-9_]+$/|max:100|unique:template_variables',
            'value' => 'required|string',
        ]);

        $variable = TemplateVariable::create($validated);

        return response()->json(['data' => new TemplateVariableResource($variable)], 201);
    }

    public function update(Request $request, TemplateVariable $templateVariable): JsonResponse
    {
        $validated = $request->validate([
            'key'   => 'required|regex:/^[a-z0-9_]+$/|max:100|unique:template_variables,key,'.$templateVariable->id,
            'value' => 'required|string',
        ]);

        $templateVariable->update($validated);

        return response()->json(['data' => new TemplateVariableResource($templateVariable->fresh())]);
    }

    public function destroy(TemplateVariable $templateVariable): JsonResponse
    {
        $templateVariable->delete();

        return response()->json(null, 204);
    }
}
```

- [ ] **Step 3: Register the route**

In `routes/settings.php`, add the import at the top with the other `use` statements:

```php
use App\Http\Controllers\Settings\TemplateVariableController;
```

Then add the route inside the `Route::middleware(...)->group(...)` block, after the `delivery-note-templates` line:

```php
Route::apiResource('template-variables', TemplateVariableController::class)->except(['show']);
```

- [ ] **Step 4: Commit**

```bash
git add app/Http/Resources/Settings/TemplateVariableResource.php \
        app/Http/Controllers/Settings/TemplateVariableController.php \
        routes/settings.php
git commit -m "feat: add TemplateVariable resource, controller and routes"
```

---

### Task 3: Backend Tests

**Files:**
- Create: `tests/Feature/Settings/TemplateVariableTest.php`

- [ ] **Step 1: Create the test class**

Create `tests/Feature/Settings/TemplateVariableTest.php`:

```php
<?php

namespace Tests\Feature\Settings;

use App\Models\Central\Tenant;
use App\Models\Role;
use App\Models\TemplateVariable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateVariableTest extends TestCase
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

    public function test_can_list_variables(): void
    {
        $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'company_name', 'value' => 'Musterfirma GmbH'])
        );

        $this->asManager()->getJson('/api/settings/template-variables')
            ->assertStatus(200)
            ->assertJsonStructure(['data', 'meta', 'links'])
            ->assertJsonPath('data.0.key', 'company_name')
            ->assertJsonPath('data.0.value', 'Musterfirma GmbH');
    }

    public function test_can_create_variable(): void
    {
        $this->asManager()->postJson('/api/settings/template-variables', [
            'key'   => 'phone',
            'value' => '+49 30 12345678',
        ])->assertStatus(201)
          ->assertJsonPath('data.key', 'phone')
          ->assertJsonPath('data.value', '+49 30 12345678');
    }

    public function test_key_must_be_slug(): void
    {
        $this->asManager()->postJson('/api/settings/template-variables', [
            'key'   => 'Invalid Key!',
            'value' => 'some value',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['key']);
    }

    public function test_key_must_be_unique(): void
    {
        $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'phone', 'value' => 'old'])
        );

        $this->asManager()->postJson('/api/settings/template-variables', [
            'key'   => 'phone',
            'value' => 'new',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['key']);
    }

    public function test_can_update_variable(): void
    {
        $id = $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'city', 'value' => 'Berlin'])->id
        );

        $this->asManager()->patchJson("/api/settings/template-variables/{$id}", [
            'key'   => 'city',
            'value' => 'Hamburg',
        ])->assertStatus(200)
          ->assertJsonPath('data.value', 'Hamburg');
    }

    public function test_update_allows_same_key_on_own_record(): void
    {
        $id = $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'street', 'value' => 'Musterstr. 1'])->id
        );

        $this->asManager()->patchJson("/api/settings/template-variables/{$id}", [
            'key'   => 'street',
            'value' => 'Neue Str. 5',
        ])->assertStatus(200)
          ->assertJsonPath('data.value', 'Neue Str. 5');
    }

    public function test_can_delete_variable(): void
    {
        $id = $this->tenant->run(fn () =>
            TemplateVariable::create(['key' => 'zip_code', 'value' => '12345'])->id
        );

        $this->asManager()->deleteJson("/api/settings/template-variables/{$id}")
            ->assertStatus(204);

        $this->tenant->run(fn () =>
            $this->assertNull(TemplateVariable::find($id))
        );
    }

    public function test_resolve_replaces_known_variables(): void
    {
        $this->tenant->run(function () {
            TemplateVariable::create(['key' => 'company_name', 'value' => 'Musterfirma GmbH']);
            TemplateVariable::create(['key' => 'phone', 'value' => '+49 30 999888']);

            $result = TemplateVariable::resolve('Name: {{company_name}}, Tel.: {{phone}}');
            $this->assertSame('Name: Musterfirma GmbH, Tel.: +49 30 999888', $result);
        });
    }

    public function test_resolve_leaves_unknown_variables_intact(): void
    {
        $this->tenant->run(function () {
            $result = TemplateVariable::resolve('Hello {{unknown_key}}');
            $this->assertSame('Hello {{unknown_key}}', $result);
        });
    }

    public function test_resolve_returns_empty_string_unchanged(): void
    {
        $this->tenant->run(function () {
            $this->assertSame('', TemplateVariable::resolve(''));
        });
    }
}
```

- [ ] **Step 2: Run the tests — expect all to pass**

```bash
php artisan test tests/Feature/Settings/TemplateVariableTest.php --testdox
```

Expected: all 10 tests pass.

- [ ] **Step 3: Commit**

```bash
git add tests/Feature/Settings/TemplateVariableTest.php
git commit -m "test: add TemplateVariable CRUD and resolve() tests"
```

---

### Task 4: Wire Variable Resolution into PDF Generation

**Files:**
- Modify: `app/Http/Controllers/Settings/DeliveryNoteTemplateController.php`
- Modify: `app/Http/Controllers/GoodsOut/GoodsOutController.php`

- [ ] **Step 1: Update the preview method in DeliveryNoteTemplateController**

In `app/Http/Controllers/Settings/DeliveryNoteTemplateController.php`, add the import after the existing `use` statements:

```php
use App\Models\TemplateVariable;
```

Then in `public function preview(...)`, replace the block that builds `$pdf` (currently starting with `$pdf = Pdf::loadView(...)`) with this updated version that resolves variables first:

```php
    public function preview(DeliveryNoteTemplate $deliveryNoteTemplate): \Symfony\Component\HttpFoundation\Response
    {
        $logoPath = $deliveryNoteTemplate->logo_path
            ? Storage::disk('public')->path($deliveryNoteTemplate->logo_path)
            : null;

        $today = Carbon::today();

        $fake = [
            'delivery_slip'     => 'LS-2026-0001',
            'collection_at'     => $today->format('d.m.Y'),
            'delivery_at'       => $today->copy()->addDays(3)->format('d.m.Y'),
            'recipient_name'    => 'Max Mustermann GmbH',
            'recipient_street'  => 'Musterstraße 1',
            'recipient_city'    => '12345 Musterstadt',
            'recipient_country' => 'Deutschland',
            'products'          => [
                ['pos' => 1, 'name' => 'Erdbeer-Konfitüre 380g',   'units' => 48, 'weight' => 96.00],
                ['pos' => 2, 'name' => 'Himbeer-Konfitüre 380g',   'units' => 24, 'weight' => 48.00],
                ['pos' => 3, 'name' => 'Aprikosen-Konfitüre 450g', 'units' => 36, 'weight' => 81.00],
            ],
            'total_weight' => 225.00,
            'pallets'      => 1,
        ];

        $deliveryNoteTemplate->sender_address_line  = TemplateVariable::resolve($deliveryNoteTemplate->sender_address_line  ?? '');
        $deliveryNoteTemplate->right_column_content = TemplateVariable::resolve($deliveryNoteTemplate->right_column_content ?? '');
        $deliveryNoteTemplate->info_text            = TemplateVariable::resolve($deliveryNoteTemplate->info_text            ?? '');

        $pdf = Pdf::loadView('print.delivery-note-preview.index', [
            'template' => $deliveryNoteTemplate,
            'logoPath' => $logoPath,
            'fake'     => $fake,
        ]);

        return $pdf->stream('delivery-note-preview.pdf');
    }
```

- [ ] **Step 2: Update downloadDeliveryNote in GoodsOutController**

In `app/Http/Controllers/GoodsOut/GoodsOutController.php`, add the import after the existing `use` statements:

```php
use App\Models\TemplateVariable;
```

Then in `public function downloadDeliveryNote(...)`, add the three resolution lines immediately after `$template = $goodsOut->deliveryNoteTemplate;`:

```php
        $template = $goodsOut->deliveryNoteTemplate;
        $template->sender_address_line  = TemplateVariable::resolve($template->sender_address_line  ?? '');
        $template->right_column_content = TemplateVariable::resolve($template->right_column_content ?? '');
        $template->info_text            = TemplateVariable::resolve($template->info_text            ?? '');
```

- [ ] **Step 3: Run the existing delivery note template tests to confirm nothing broke**

```bash
php artisan test tests/Feature/Settings/DeliveryNoteTemplateTest.php --testdox
```

Expected: all tests pass (the preview test still gets a 200 PDF response).

- [ ] **Step 4: Commit**

```bash
git add app/Http/Controllers/Settings/DeliveryNoteTemplateController.php \
        app/Http/Controllers/GoodsOut/GoodsOutController.php
git commit -m "feat: resolve template variables in delivery note PDF generation"
```

---

### Task 5: Frontend Page

**Files:**
- Create: `frontend/app/pages/settings/template-variables.vue`

- [ ] **Step 1: Create the page component**

Create `frontend/app/pages/settings/template-variables.vue`:

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Template Variables' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface TemplateVariable {
  id: number
  key: string
  value: string
}

// ─── State ────────────────────────────────────────────────────────────────────

const api       = useApi()
const variables = ref<TemplateVariable[]>([])

const panelOpen = ref(false)
const editingId = ref<number | null>(null)
const saving    = ref(false)
const deleting  = ref<number | null>(null)

const form = reactive({
  key:   '',
  value: '',
})

// ─── Fetch ────────────────────────────────────────────────────────────────────

async function fetchVariables() {
  const res = await api.get<{ data: TemplateVariable[] }>(
    '/api/settings/template-variables?per_page=2000'
  )
  variables.value = res.data ?? []
}

await useAsyncData('template-variables', fetchVariables)

// ─── Panel ────────────────────────────────────────────────────────────────────

function openCreate() {
  editingId.value = null
  form.key        = ''
  form.value      = ''
  panelOpen.value = true
}

function openEdit(v: TemplateVariable) {
  editingId.value = v.id
  form.key        = v.key
  form.value      = v.value
  panelOpen.value = true
}

function closePanel() {
  panelOpen.value = false
}

// ─── Save ─────────────────────────────────────────────────────────────────────

async function save() {
  saving.value = true
  try {
    if (editingId.value) {
      await api.patch(`/api/settings/template-variables/${editingId.value}`, form)
    } else {
      await api.post('/api/settings/template-variables', form)
    }
    await fetchVariables()
    closePanel()
  } finally {
    saving.value = false
  }
}

// ─── Delete ───────────────────────────────────────────────────────────────────

async function confirmDelete(id: number) {
  if (!confirm('Delete this variable?')) return
  deleting.value = id
  try {
    await api.delete(`/api/settings/template-variables/${id}`)
    variables.value = variables.value.filter(v => v.id !== id)
    if (editingId.value === id) closePanel()
  } finally {
    deleting.value = null
  }
}
</script>

<template>
  <div class="flex h-full">

    <!-- List -->
    <div class="flex-1 p-6">
      <div class="flex items-center justify-between mb-6">
        <h1 class="text-xl font-semibold text-slate-900">Template Variables</h1>
        <button
          class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700"
          @click="openCreate"
        >+ New Variable</button>
      </div>

      <div v-if="variables.length === 0" class="text-slate-400 text-sm">No variables yet.</div>

      <table v-else class="w-full text-sm">
        <thead>
          <tr class="border-b border-slate-200 text-left text-slate-500">
            <th class="pb-2 font-medium w-48">Variable</th>
            <th class="pb-2 font-medium">Value</th>
            <th class="pb-2"></th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="v in variables"
            :key="v.id"
            class="border-b border-slate-100 hover:bg-slate-50"
          >
            <td class="py-3 pr-4 font-mono text-indigo-600 text-xs">{{'{{' + v.key + '}}'}}</td>
            <td class="py-3 pr-4 text-slate-700">{{ v.value }}</td>
            <td class="py-3 text-right space-x-3">
              <button class="text-indigo-600 hover:underline" @click="openEdit(v)">Edit</button>
              <button
                class="text-red-500 hover:underline disabled:opacity-40"
                :disabled="deleting === v.id"
                @click="confirmDelete(v.id)"
              >Delete</button>
            </td>
          </tr>
        </tbody>
      </table>

      <p class="mt-4 text-xs text-slate-400">
        Use <code class="bg-slate-100 px-1 py-0.5 rounded">{{'{{variable_name}}'}}</code>
        in delivery note template fields — values are substituted when generating PDFs.
      </p>
    </div>

    <!-- Slide-over -->
    <transition name="slide">
      <div
        v-if="panelOpen"
        class="w-96 border-l border-slate-200 bg-white flex flex-col h-full overflow-y-auto"
      >
        <div class="p-6 border-b border-slate-200 flex items-center justify-between">
          <h2 class="font-semibold text-slate-900">{{ editingId ? 'Edit Variable' : 'New Variable' }}</h2>
          <button class="text-slate-400 hover:text-slate-600" @click="closePanel">✕</button>
        </div>

        <form class="p-6 flex flex-col gap-5 flex-1" @submit.prevent="save">

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Key <span class="text-red-500">*</span></label>
            <input
              v-model="form.key"
              required
              pattern="[a-z0-9_]+"
              class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm font-mono focus:outline-none focus:ring-2 focus:ring-indigo-500"
              placeholder="e.g. company_name"
            />
            <p class="text-xs text-slate-400 mt-1">
              Lowercase letters, numbers and underscores only.
              Used as <code class="bg-slate-100 px-1 rounded">{{'{{key}}'}}</code> in templates.
            </p>
          </div>

          <div>
            <label class="block text-sm font-medium text-slate-700 mb-1">Value <span class="text-red-500">*</span></label>
            <textarea
              v-model="form.value"
              required
              rows="4"
              class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500"
              placeholder="The actual text to insert"
            />
          </div>

          <div class="flex gap-3 pt-2">
            <button
              type="submit"
              :disabled="saving"
              class="flex-1 py-2 bg-indigo-600 text-white text-sm rounded-lg hover:bg-indigo-700 disabled:opacity-50"
            >{{ saving ? 'Saving…' : 'Save' }}</button>
            <button
              type="button"
              class="px-4 py-2 text-sm text-slate-600 hover:bg-slate-100 rounded-lg"
              @click="closePanel"
            >Cancel</button>
          </div>

        </form>
      </div>
    </transition>

  </div>
</template>

<style scoped>
.slide-enter-active, .slide-leave-active { transition: transform 0.2s ease; }
.slide-enter-from, .slide-leave-to { transform: translateX(100%); }
</style>
```

- [ ] **Step 2: Commit**

```bash
git add frontend/app/pages/settings/template-variables.vue
git commit -m "feat: add Template Variables settings page"
```

---

### Task 6: Sidebar Entry

**Files:**
- Modify: `frontend/app/components/SettingsSidebar.vue`

- [ ] **Step 1: Add the sidebar link**

In `frontend/app/components/SettingsSidebar.vue`, find the "Documents" section (around line 26) and add the new entry after `Delivery Note Templates`:

```js
{
  label: 'Documents',
  items: [
    { label: 'Delivery Note Templates', to: '/settings/delivery-note-templates' },
    { label: 'Template Variables',      to: '/settings/template-variables' },
  ],
},
```

- [ ] **Step 2: Commit**

```bash
git add frontend/app/components/SettingsSidebar.vue
git commit -m "feat: add Template Variables entry to settings sidebar"
```
