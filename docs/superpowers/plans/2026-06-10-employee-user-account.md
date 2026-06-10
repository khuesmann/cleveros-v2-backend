# Employee User Account Management Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let admins see a linked user's email on the employees list and create or update a login account from the employee edit panel.

**Architecture:** Extend the existing `EmployeeController` store/update endpoints to accept optional `user_email` / `user_password` fields that create or update the linked `User` inline. The `EmployeeResource` is updated to expose `user_email`. The frontend adds an email column to the table and a "Login account" section to the side panel.

**Tech Stack:** Laravel 12 (PHP), PHPUnit, Nuxt 4 (Vue 3, TypeScript)

---

## File Map

| File | Change |
|---|---|
| `app/Http/Resources/Settings/EmployeeResource.php` | Add `user_email` field |
| `app/Http/Controllers/Settings/EmployeeController.php` | Eager-load `user`; handle user create/update in store/update |
| `tests/Feature/Settings/EmployeeTest.php` | Add tests for user account scenarios |
| `frontend/app/pages/settings/employees.vue` | Email column + login account section in panel |

---

### Task 1: Write failing tests for user account behavior

**Files:**
- Modify: `tests/Feature/Settings/EmployeeTest.php`

- [ ] **Step 1: Add four failing tests to `EmployeeTest.php`**

Append these methods inside the `EmployeeTest` class (after `test_can_delete_employee`):

```php
public function test_employee_list_includes_user_email(): void
{
    $this->tenant->run(function () {
        $position = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
        $user     = User::factory()->create(['email' => 'alice@example.com']);
        Employee::create(['name' => 'Alice', 'shift_position_id' => $position->id, 'user_id' => $user->id]);
    });

    $this->asManager()->getJson('/api/settings/employees')
        ->assertStatus(200)
        ->assertJsonPath('data.0.user_email', 'alice@example.com');
}

public function test_creating_employee_with_user_email_creates_linked_user(): void
{
    $positionId = null;
    $this->tenant->run(function () use (&$positionId) {
        $positionId = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200])->id;
    });

    $this->asManager()->postJson('/api/settings/employees', [
        'name'                => 'Bob',
        'employee_position_id'=> $positionId,
        'user_email'          => 'bob@example.com',
        'user_password'       => 'secret123',
    ])->assertStatus(201)
      ->assertJsonPath('data.user_email', 'bob@example.com');

    $this->tenant->run(function () {
        $this->assertDatabaseHas('users', ['email' => 'bob@example.com']);
    });
}

public function test_creating_employee_with_email_but_no_password_fails(): void
{
    $positionId = null;
    $this->tenant->run(function () use (&$positionId) {
        $positionId = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200])->id;
    });

    $this->asManager()->postJson('/api/settings/employees', [
        'name'                => 'Bob',
        'employee_position_id'=> $positionId,
        'user_email'          => 'bob@example.com',
    ])->assertStatus(422)
      ->assertJsonValidationErrors(['user_password']);
}

public function test_updating_employee_can_reset_password(): void
{
    $employeeId = null;
    $positionId = null;
    $this->tenant->run(function () use (&$employeeId, &$positionId) {
        $position   = EmployeePosition::create(['name' => 'Worker', 'hourly_rate' => 1200]);
        $positionId = $position->id;
        $user       = User::factory()->create(['email' => 'carol@example.com']);
        $employeeId = Employee::create([
            'name'             => 'Carol',
            'shift_position_id'=> $position->id,
            'user_id'          => $user->id,
        ])->id;
    });

    $this->asManager()->putJson("/api/settings/employees/{$employeeId}", [
        'name'                => 'Carol',
        'employee_position_id'=> $positionId,
        'user_email'          => 'carol@example.com',
        'user_password'       => 'newpassword123',
    ])->assertStatus(200)
      ->assertJsonPath('data.user_email', 'carol@example.com');
}
```

- [ ] **Step 2: Run the new tests and confirm they all fail**

```bash
cd /projects/clever-os-v2 && php artisan test --filter="test_employee_list_includes_user_email|test_creating_employee_with_user_email|test_creating_employee_with_email_but_no_password|test_updating_employee_can_reset_password" 2>&1 | tail -20
```

Expected: 4 failures (field not in response / validation not wired).

---

### Task 2: Extend EmployeeResource and eager-load user

**Files:**
- Modify: `app/Http/Resources/Settings/EmployeeResource.php`
- Modify: `app/Http/Controllers/Settings/EmployeeController.php` (index and show only)

- [ ] **Step 1: Add `user_email` to `EmployeeResource`**

Replace the entire `toArray` method in `app/Http/Resources/Settings/EmployeeResource.php`:

```php
public function toArray($request): array
{
    return [
        'id'                  => $this->id,
        'name'                => $this->name,
        'employee_position_id'=> $this->shift_position_id,
        'user_id'             => $this->user_id,
        'user_email'          => $this->whenLoaded('user', fn () => $this->user->email),
        'position'            => EmployeePositionResource::make($this->whenLoaded('position')),
    ];
}
```

- [ ] **Step 2: Eager-load `user` in `index()` and `show()`**

In `app/Http/Controllers/Settings/EmployeeController.php`, replace the `index` method:

```php
public function index(): AnonymousResourceCollection
{
    return EmployeeResource::collection(
        Employee::with('position', 'user')->paginate(min((int) request()->query('per_page', 25), 2000))
    );
}
```

Replace the `show` method:

```php
public function show(Employee $employee): JsonResponse
{
    return response()->json(['data' => new EmployeeResource($employee->load('position', 'user'))]);
}
```

- [ ] **Step 3: Run the list test**

```bash
cd /projects/clever-os-v2 && php artisan test --filter="test_employee_list_includes_user_email" 2>&1 | tail -10
```

Expected: PASS.

- [ ] **Step 4: Commit**

```bash
cd /projects/clever-os-v2 && git add app/Http/Resources/Settings/EmployeeResource.php app/Http/Controllers/Settings/EmployeeController.php && git commit -m "feat: expose user_email in EmployeeResource"
```

---

### Task 3: Extend `store()` to create a linked user account

**Files:**
- Modify: `app/Http/Controllers/Settings/EmployeeController.php`

- [ ] **Step 1: Replace the `store()` method**

```php
public function store(Request $request): JsonResponse
{
    $validated = $request->validate([
        'name'                => 'required|string|max:255',
        'employee_position_id'=> 'required|integer|exists:employee_positions,id',
        'user_id'             => 'nullable|integer|exists:users,id',
        'user_email'          => 'nullable|email|unique:users,email',
        'user_password'       => 'nullable|string|min:8|required_with:user_email',
    ]);

    $employee = Employee::create([
        'name'             => $validated['name'],
        'shift_position_id'=> $validated['employee_position_id'],
        'user_id'          => $validated['user_id'] ?? null,
    ]);

    if (!empty($validated['user_email'])) {
        $user = \App\Models\User::create([
            'name'      => $validated['name'],
            'email'     => $validated['user_email'],
            'password'  => $validated['user_password'],
            'is_active' => true,
        ]);
        $employee->update(['user_id' => $user->id]);
        $employee->setRelation('user', $user);
    }

    return response()->json(['data' => new EmployeeResource($employee->load('position'))], 201);
}
```

- [ ] **Step 2: Run the store tests**

```bash
cd /projects/clever-os-v2 && php artisan test --filter="test_creating_employee_with_user_email|test_creating_employee_with_email_but_no_password|test_can_create_employee" 2>&1 | tail -15
```

Expected: all 3 PASS.

- [ ] **Step 3: Commit**

```bash
cd /projects/clever-os-v2 && git add app/Http/Controllers/Settings/EmployeeController.php && git commit -m "feat: create linked user account when storing employee"
```

---

### Task 4: Extend `update()` to create or update a linked user account

**Files:**
- Modify: `app/Http/Controllers/Settings/EmployeeController.php`

- [ ] **Step 1: Add `use Illuminate\Validation\Rule;` to the controller imports**

At the top of `app/Http/Controllers/Settings/EmployeeController.php`, the existing imports are:

```php
use App\Http\Controllers\Controller;
use App\Http\Resources\Settings\EmployeeResource;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
```

Add `use Illuminate\Validation\Rule;` after the last `use` statement.

- [ ] **Step 2: Replace the `update()` method**

```php
public function update(Request $request, Employee $employee): JsonResponse
{
    $validated = $request->validate([
        'name'                => 'required|string|max:255',
        'employee_position_id'=> 'required|integer|exists:employee_positions,id',
        'user_id'             => 'nullable|integer|exists:users,id',
        'user_email'          => [
            'nullable', 'email',
            Rule::unique('users', 'email')->ignore($employee->user_id),
        ],
        'user_password'       => 'nullable|string|min:8',
    ]);

    $employee->update([
        'name'             => $validated['name'],
        'shift_position_id'=> $validated['employee_position_id'],
        'user_id'          => $validated['user_id'] ?? $employee->user_id,
    ]);

    if (!empty($validated['user_email'])) {
        if ($employee->user_id) {
            $employee->user->update(array_filter([
                'email'    => $validated['user_email'],
                'password' => $validated['user_password'] ?? null,
            ], fn ($v) => $v !== null));
        } else {
            $validated['user_password'] ?? abort(422, 'Password required when creating a login account.');
            $user = \App\Models\User::create([
                'name'      => $validated['name'],
                'email'     => $validated['user_email'],
                'password'  => $validated['user_password'],
                'is_active' => true,
            ]);
            $employee->update(['user_id' => $user->id]);
            $employee->setRelation('user', $user);
        }
    }

    return response()->json(['data' => new EmployeeResource($employee->load('position', 'user'))]);
}
```

- [ ] **Step 3: Run all employee tests**

```bash
cd /projects/clever-os-v2 && php artisan test --filter="EmployeeTest" 2>&1 | tail -20
```

Expected: all tests PASS.

- [ ] **Step 4: Commit**

```bash
cd /projects/clever-os-v2 && git add app/Http/Controllers/Settings/EmployeeController.php && git commit -m "feat: create or update linked user account when updating employee"
```

---

### Task 5: Update the employees frontend

**Files:**
- Modify: `frontend/app/pages/settings/employees.vue`

This is a single-file component. Replace its entire contents with the version below. Changes from the current file:
1. `Employee` interface gains `user_id` and `user_email`
2. `form` gains `user_email` and `user_password`
3. `openEdit` populates the new fields; `closePanel` clears them
4. `canSave` blocks partial user-account entry
5. `save()` sends `user_email` / `user_password` when non-empty
6. Table gets an **Email** column
7. Panel gets a **Login account** section

- [ ] **Step 1: Replace `frontend/app/pages/settings/employees.vue`**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Employees' })

// ─── Types ────────────────────────────────────────────────────────────────────

interface EmployeePosition {
  id: number
  name: string
}

interface Employee {
  id: number
  name: string
  employee_position_id: number | null
  user_id: number | null
  user_email: string | null
  position?: EmployeePosition
}

// ─── Data ─────────────────────────────────────────────────────────────────────

const api = useApi()

const employees  = ref<Employee[]>([])
const positions  = ref<EmployeePosition[]>([])

await useAsyncData('employees-page', async () => {
  const [emp, pos] = await Promise.all([
    api.get<{ data: Employee[] }>('/api/settings/employees?per_page=500'),
    api.get<{ data: EmployeePosition[] }>('/api/settings/employee-positions?per_page=500'),
  ])
  employees.value = emp.data ?? []
  positions.value = pos.data ?? []
})

// ─── Search ───────────────────────────────────────────────────────────────────

const search = ref('')
const filtered = computed(() => {
  const q = search.value.toLowerCase()
  if (!q) return employees.value
  return employees.value.filter(e =>
    e.name.toLowerCase().includes(q) ||
    (e.position?.name ?? '').toLowerCase().includes(q) ||
    (e.user_email ?? '').toLowerCase().includes(q)
  )
})

// ─── Panel ────────────────────────────────────────────────────────────────────

const panelOpen = ref(false)
const editingId = ref<number | null>(null)
const editingUserId = ref<number | null>(null)
const saving    = ref(false)
const saveError = ref('')

const form = reactive({
  name:                 '',
  employee_position_id: null as number | null,
  user_email:           '',
  user_password:        '',
})

function openNew() {
  editingId.value              = null
  editingUserId.value          = null
  form.name                    = ''
  form.employee_position_id    = null
  form.user_email              = ''
  form.user_password           = ''
  saveError.value              = ''
  panelOpen.value              = true
}

function openEdit(item: Employee) {
  editingId.value              = item.id
  editingUserId.value          = item.user_id
  form.name                    = item.name
  form.employee_position_id    = item.employee_position_id
  form.user_email              = item.user_email ?? ''
  form.user_password           = ''
  saveError.value              = ''
  panelOpen.value              = true
}

function closePanel() {
  panelOpen.value     = false
  editingId.value     = null
  editingUserId.value = null
}

// Partial account entry (email without password on create, or vice versa) blocks save.
const userAccountError = computed(() => {
  const hasEmail    = form.user_email.trim().length > 0
  const hasPassword = form.user_password.trim().length > 0
  if (!editingUserId.value && hasEmail && !hasPassword) return 'Password is required to create a login account.'
  if (!editingUserId.value && !hasEmail && hasPassword) return 'Email is required to create a login account.'
  return ''
})

const canSave = computed(() =>
  form.name.trim().length > 0 &&
  form.employee_position_id !== null &&
  userAccountError.value === ''
)

async function save() {
  saving.value    = true
  saveError.value = ''
  try {
    const body: Record<string, unknown> = {
      name:                 form.name.trim(),
      employee_position_id: form.employee_position_id,
    }
    if (form.user_email.trim()) body.user_email = form.user_email.trim()
    if (form.user_password.trim()) body.user_password = form.user_password.trim()

    if (editingId.value) {
      const res = await api.put<{ data: Employee }>(`/api/settings/employees/${editingId.value}`, body)
      const idx = employees.value.findIndex(e => e.id === editingId.value)
      if (idx !== -1) employees.value[idx] = res.data
    } else {
      const res = await api.post<{ data: Employee }>('/api/settings/employees', body)
      employees.value.push(res.data)
    }
    closePanel()
  } catch (e: any) {
    const errors = e.data?.errors
    if (errors) {
      const first = Object.values(errors)[0] as string[]
      saveError.value = first[0] ?? 'Failed to save.'
    } else {
      saveError.value = e.data?.message ?? 'Failed to save.'
    }
  } finally {
    saving.value = false
  }
}

// ─── Delete ───────────────────────────────────────────────────────────────────

const confirmDeleteId = ref<number | null>(null)

async function deleteItem(id: number) {
  saving.value = true
  try {
    await api.delete(`/api/settings/employees/${id}`)
    employees.value = employees.value.filter(e => e.id !== id)
    if (editingId.value === id) closePanel()
    confirmDeleteId.value = null
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">

    <!-- List -->
    <main class="flex-1 overflow-auto p-8">
      <div class="max-w-3xl mx-auto">

        <!-- Toolbar -->
        <div class="flex items-center gap-3 mb-6">
          <div class="relative flex-1 max-w-sm">
            <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              v-model="search"
              type="text"
              placeholder="Search employees…"
              class="w-full pl-9 pr-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
            />
          </div>
          <button
            @click="openNew"
            class="ml-auto flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition-colors"
          >
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
            </svg>
            Add employee
          </button>
        </div>

        <!-- No positions warning -->
        <div v-if="positions.length === 0" class="mb-4 bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-700">
          No employee positions configured yet. <NuxtLink to="/settings/employee-positions" class="underline font-medium">Add positions first.</NuxtLink>
        </div>

        <!-- Table -->
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
          <div v-if="filtered.length === 0" class="py-16 text-center text-sm text-slate-400">
            {{ employees.length === 0 ? 'No employees yet. Click "Add employee" to get started.' : 'No results match your search.' }}
          </div>

          <table v-else class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-100 text-left">
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Name</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Position</th>
                <th class="px-5 py-3 text-xs font-semibold text-slate-500 uppercase tracking-wide">Email</th>
                <th class="px-5 py-3" />
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr
                v-for="item in filtered" :key="item.id"
                class="hover:bg-slate-50 transition-colors cursor-pointer"
                @click="openEdit(item)"
              >
                <td class="px-5 py-3 font-medium text-slate-900">{{ item.name }}</td>
                <td class="px-5 py-3 text-slate-500">{{ item.position?.name ?? '—' }}</td>
                <td class="px-5 py-3 text-slate-500">{{ item.user_email ?? '—' }}</td>
                <td class="px-5 py-3 text-right">
                  <button
                    @click.stop="confirmDeleteId = item.id"
                    class="text-slate-300 hover:text-red-400 transition-colors"
                  >
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Delete confirm -->
        <div v-if="confirmDeleteId" class="mt-4 bg-red-50 border border-red-200 rounded-xl p-5 flex items-center justify-between">
          <p class="text-sm text-red-700">Delete this employee? This cannot be undone.</p>
          <div class="flex gap-3">
            <button @click="confirmDeleteId = null" class="text-sm text-slate-600 hover:text-slate-800">Cancel</button>
            <button @click="deleteItem(confirmDeleteId!)" :disabled="saving" class="text-sm font-medium text-red-600 hover:text-red-800">Yes, delete</button>
          </div>
        </div>

      </div>
    </main>

    <!-- Side panel -->
    <aside
      v-if="panelOpen"
      class="w-96 bg-white border-l border-slate-200 flex flex-col shrink-0"
    >
      <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
        <h2 class="font-semibold text-slate-800 text-sm">
          {{ editingId ? 'Edit employee' : 'New employee' }}
        </h2>
        <button @click="closePanel" class="text-slate-400 hover:text-slate-700">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>

      <div class="flex-1 p-6 space-y-4 overflow-auto">
        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Name</label>
          <input
            v-model="form.name"
            type="text"
            placeholder="e.g. Jane Smith"
            maxlength="255"
            class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
          />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-600 mb-1">Position</label>
          <SearchableSelect
            v-model="form.employee_position_id"
            :options="positions"
            placeholder="Select position…"
          />
        </div>

        <!-- Login account section -->
        <div class="pt-2 border-t border-slate-100">
          <p class="text-xs font-semibold text-slate-500 uppercase tracking-wide mb-3">Login account</p>

          <div class="space-y-3">
            <div>
              <label class="block text-xs font-medium text-slate-600 mb-1">Email</label>
              <input
                v-model="form.user_email"
                type="email"
                placeholder="e.g. jane@example.com"
                class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
              />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-600 mb-1">
                Password
                <span v-if="editingUserId" class="font-normal text-slate-400 ml-1">(leave blank to keep current)</span>
              </label>
              <input
                v-model="form.user_password"
                type="password"
                placeholder="Min. 8 characters"
                class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg outline-none focus:border-blue-500"
              />
            </div>
            <p v-if="userAccountError" class="text-xs text-amber-600">{{ userAccountError }}</p>
          </div>
        </div>
      </div>

      <div class="border-t border-slate-200 px-6 py-4 flex items-center justify-between">
        <p v-if="saveError" class="text-xs text-red-600">{{ saveError }}</p>
        <div v-else />
        <button
          @click="save"
          :disabled="saving || !canSave"
          class="flex items-center gap-2 text-sm font-medium bg-blue-600 text-white px-5 py-2 rounded-lg hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
        >
          <svg v-if="saving" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z" />
          </svg>
          {{ saving ? 'Saving…' : 'Save' }}
        </button>
      </div>
    </aside>

  </div>
</template>
```

- [ ] **Step 2: Run all employee backend tests to confirm no regression**

```bash
cd /projects/clever-os-v2 && php artisan test --filter="EmployeeTest" 2>&1 | tail -20
```

Expected: all PASS.

- [ ] **Step 3: Commit**

```bash
cd /projects/clever-os-v2 && git add frontend/app/pages/settings/employees.vue && git commit -m "feat: add email column and login account section to employees page"
```

---

### Task 6: Final test run and verification

- [ ] **Step 1: Run the full test suite**

```bash
cd /projects/clever-os-v2 && php artisan test 2>&1 | tail -30
```

Expected: all tests PASS, no regressions.

- [ ] **Step 2: Commit the plan document**

```bash
cd /projects/clever-os-v2 && git add docs/superpowers/plans/2026-06-10-employee-user-account.md && git commit -m "docs: add employee user account implementation plan"
```
