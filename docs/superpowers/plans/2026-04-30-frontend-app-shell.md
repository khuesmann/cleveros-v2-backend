# Frontend App Shell Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace per-page headers with a global app shell — dark top nav for module switching, contextual left sidebar for sub-pages — while keeping all existing page logic intact.

**Architecture:** A Nuxt `default` layout wraps all authenticated pages: `AppTopNav` (module switcher) + `AppSidebar` (contextual, data-driven via `useModuleSidebar` composable) + `<slot />`. Login/register use a bare `auth` layout. `app.vue` is updated to use `<NuxtLayout>`. Existing pages lose their `<header>` block; their content is otherwise untouched.

**Tech Stack:** Nuxt 4, Vue 3, Tailwind CSS, `useState` (Nuxt built-in for cross-component reactive state)

---

## File Map

| Action | File | Purpose |
|--------|------|---------|
| Create | `app/composables/useModuleSidebar.ts` | Register/read sidebar sections via Nuxt `useState` |
| Create | `app/components/AppSidebar.vue` | Renders sidebar sections; hidden when none registered |
| Create | `app/components/AppTopNav.vue` | Logo + module nav links + user/logout |
| Create | `app/layouts/auth.vue` | Bare wrapper for login/register |
| Create | `app/layouts/default.vue` | Full shell: top nav + sidebar + slot |
| Modify | `app/app.vue` | Wrap `<NuxtPage />` with `<NuxtLayout>` |
| Modify | `app/pages/login.vue` | Add `layout: 'auth'` to `definePageMeta` |
| Modify | `app/pages/register.vue` | Add `layout: 'auth'` to `definePageMeta` |
| Modify | `app/pages/index.vue` | Remove header block, remove user fetch (layout handles it), adapt root div |
| Modify | `app/pages/articles/index.vue` | Remove header block, adapt root div |
| Modify | `app/pages/suppliers/index.vue` | Remove header block, adapt root div |
| Modify | `app/pages/warehouses/index.vue` | Remove header block, adapt root div |
| Create | `app/pages/goods-in/index.vue` | Stub page |
| Create | `app/pages/goods-out/index.vue` | Stub page |
| Create | `app/pages/orders/index.vue` | Stub page |
| Create | `app/pages/production/index.vue` | Stub page |
| Create | `app/pages/settings/index.vue` | Stub page |

---

## Task 1: `useModuleSidebar` composable

**Files:**
- Create: `app/composables/useModuleSidebar.ts`

- [ ] **Step 1: Create the composable**

```typescript
// app/composables/useModuleSidebar.ts

export interface SidebarItem {
  label: string
  to: string
}

export interface SidebarSection {
  label: string
  items: SidebarItem[]
}

const SIDEBAR_KEY = 'app-sidebar-sections'

export function useModuleSidebar(sections: SidebarSection[]) {
  const state = useState<SidebarSection[]>(SIDEBAR_KEY, () => [])
  state.value = sections
  onUnmounted(() => { state.value = [] })
}

export function useSidebarSections() {
  return useState<SidebarSection[]>(SIDEBAR_KEY, () => [])
}
```

- [ ] **Step 2: Commit**

```bash
git -C frontend add app/composables/useModuleSidebar.ts
git -C frontend commit -m "feat: useModuleSidebar composable"
```

---

## Task 2: `AppSidebar` component

**Files:**
- Create: `app/components/AppSidebar.vue`

- [ ] **Step 1: Create the component**

```vue
<!-- app/components/AppSidebar.vue -->
<script setup lang="ts">
import { useSidebarSections } from '~/composables/useModuleSidebar'

const sections = useSidebarSections()
const route = useRoute()
</script>

<template>
  <aside
    v-if="sections.length > 0"
    class="w-52 bg-white border-r border-slate-200 shrink-0 overflow-y-auto"
  >
    <nav class="py-3">
      <template v-for="section in sections" :key="section.label">
        <p class="px-4 pt-3 pb-1 text-xs font-semibold text-slate-400 uppercase tracking-wider">
          {{ section.label }}
        </p>
        <NuxtLink
          v-for="item in section.items"
          :key="item.to"
          :to="item.to"
          class="flex items-center px-4 py-1.5 text-sm transition-colors border-r-2"
          :class="route.path === item.to
            ? 'text-blue-600 bg-blue-50 border-blue-600 font-medium'
            : 'text-slate-600 border-transparent hover:text-slate-900 hover:bg-slate-50'"
        >
          {{ item.label }}
        </NuxtLink>
      </template>
    </nav>
  </aside>
</template>
```

- [ ] **Step 2: Commit**

```bash
git -C frontend add app/components/AppSidebar.vue
git -C frontend commit -m "feat: AppSidebar component"
```

---

## Task 3: `AppTopNav` component

**Files:**
- Create: `app/components/AppTopNav.vue`

- [ ] **Step 1: Create the component**

```vue
<!-- app/components/AppTopNav.vue -->
<script setup lang="ts">
const route = useRoute()
const auth = useAuth()

const navItems = [
  { label: 'Dashboard', to: '/' },
  { label: 'Goods In', to: '/goods-in' },
  { label: 'Goods Out', to: '/goods-out' },
  { label: 'Orders', to: '/orders' },
  { label: 'Production', to: '/production' },
  { label: 'Settings', to: '/settings' },
]

function isActive(to: string): boolean {
  if (to === '/') return route.path === '/'
  if (to === '/settings') {
    return route.path.startsWith('/settings')
      || route.path.startsWith('/articles')
      || route.path.startsWith('/suppliers')
      || route.path.startsWith('/warehouses')
  }
  return route.path.startsWith(to)
}
</script>

<template>
  <nav class="bg-slate-800 flex items-stretch shrink-0 h-12">
    <NuxtLink
      to="/"
      class="flex items-center px-5 font-bold text-white text-sm tracking-tight border-r border-slate-700 mr-1 hover:bg-slate-700 transition-colors"
    >
      Clever<span class="text-blue-400">OS</span>
    </NuxtLink>

    <div class="flex items-stretch">
      <NuxtLink
        v-for="item in navItems"
        :key="item.to"
        :to="item.to"
        class="flex items-center px-4 text-sm font-medium border-b-2 transition-colors"
        :class="isActive(item.to)
          ? 'text-white border-blue-400'
          : 'text-slate-400 border-transparent hover:text-slate-200'"
      >
        {{ item.label }}
      </NuxtLink>
    </div>

    <div class="ml-auto flex items-center gap-4 px-5">
      <span class="text-sm text-slate-400">{{ auth.user.value?.email }}</span>
      <button
        class="text-sm text-slate-400 hover:text-slate-200 transition-colors"
        @click="auth.logout()"
      >
        Sign out
      </button>
    </div>
  </nav>
</template>
```

- [ ] **Step 2: Commit**

```bash
git -C frontend add app/components/AppTopNav.vue
git -C frontend commit -m "feat: AppTopNav component"
```

---

## Task 4: Layouts

**Files:**
- Create: `app/layouts/auth.vue`
- Create: `app/layouts/default.vue`

- [ ] **Step 1: Create `app/layouts/auth.vue`**

```vue
<!-- app/layouts/auth.vue -->
<template>
  <slot />
</template>
```

- [ ] **Step 2: Create `app/layouts/default.vue`**

The layout fetches the user if not yet loaded (so every authenticated page has `auth.user` available), then renders the top nav, optional sidebar, and slot.

```vue
<!-- app/layouts/default.vue -->
<script setup lang="ts">
const auth = useAuth()
if (!auth.user.value) await auth.fetchUser()
</script>

<template>
  <div class="h-screen flex flex-col overflow-hidden">
    <AppTopNav />
    <div class="flex flex-1 min-h-0">
      <AppSidebar />
      <div class="flex-1 min-h-0 flex flex-col">
        <slot />
      </div>
    </div>
  </div>
</template>
```

- [ ] **Step 3: Commit**

```bash
git -C frontend add app/layouts/
git -C frontend commit -m "feat: default and auth layouts"
```

---

## Task 5: Wire up `app.vue`, login, register (atomic)

These three files must be changed together — enabling `<NuxtLayout>` in `app.vue` immediately applies the default layout to all pages, so login and register must opt out in the same commit.

**Files:**
- Modify: `app/app.vue`
- Modify: `app/pages/login.vue`
- Modify: `app/pages/register.vue`

- [ ] **Step 1: Update `app/app.vue`**

Replace the entire file:

```vue
<!-- app/app.vue -->
<template>
  <div>
    <NuxtRouteAnnouncer />
    <NuxtLayout>
      <NuxtPage />
    </NuxtLayout>
  </div>
</template>
```

- [ ] **Step 2: Update `login.vue` — add auth layout**

Change the `definePageMeta` call (line 1 of `<script setup>`):

```typescript
definePageMeta({ middleware: 'guest', layout: 'auth' })
```

- [ ] **Step 3: Update `register.vue` — add auth layout**

Add `definePageMeta` as the first line of `<script setup>` (it has none currently):

```typescript
definePageMeta({ layout: 'auth' })
```

- [ ] **Step 4: Start the dev server and verify login page still works**

```bash
cd /projects/clever-os-v2/frontend && npm run dev
```

Open `http://localhost:3000/login`. Expected: login form appears without the app shell (no top nav). The default layout should not be visible on this page.

- [ ] **Step 5: Commit**

```bash
git -C frontend add app/app.vue app/pages/login.vue app/pages/register.vue
git -C frontend commit -m "feat: wire NuxtLayout — auth pages opt out"
```

---

## Task 6: Update `index.vue` (Dashboard)

**Files:**
- Modify: `app/pages/index.vue`

The current page has its own `<header>` (logo, email, sign out) and fetches the user itself. Both move to the layout. Remove them.

- [ ] **Step 1: Update `<script setup>` — remove auth lines**

Remove these two lines from `<script setup>`:

```typescript
// REMOVE these two lines:
const auth = useAuth()
if (!auth.user.value) await auth.fetchUser()
```

The `auth` variable is only used in the header (email display + logout button), which gets removed next.

- [ ] **Step 2: Update `<template>` — remove header, adapt root div**

Replace the opening of the template — from this:

```html
<template>
  <div class="min-h-screen bg-slate-50">
    <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center justify-between">
      <span class="font-semibold text-slate-800">CleverOS</span>
      <div class="flex items-center gap-4">
        <span class="text-sm text-slate-500">{{ auth.user.value?.email }}</span>
        <button @click="auth.logout()" class="text-sm text-slate-500 hover:text-slate-800 transition-colors">
          Sign out
        </button>
      </div>
    </header>

    <main class="max-w-4xl mx-auto p-8 space-y-8">
```

To this:

```html
<template>
  <div class="flex-1 overflow-auto bg-slate-50">
    <main class="max-w-4xl mx-auto p-8 space-y-8">
```

The closing `</div>` count stays the same (removed one `<header>` block, root div is still closed at the end).

- [ ] **Step 3: Verify in browser**

Open `http://localhost:3000/`. Expected: dashboard content visible inside the app shell — top nav shows, no duplicate header, setup wizard and overview cards render correctly.

- [ ] **Step 4: Commit**

```bash
git -C frontend add app/pages/index.vue
git -C frontend commit -m "feat: dashboard — use app shell layout"
```

---

## Task 7: Update `articles/index.vue`

**Files:**
- Modify: `app/pages/articles/index.vue`

- [ ] **Step 1: Remove header, adapt root div**

The current template opens with:

```html
<template>
  <div class="min-h-screen bg-slate-50 flex flex-col">

    <!-- Header -->
    <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center gap-4">
      <NuxtLink to="/" class="text-slate-400 hover:text-slate-700 transition-colors">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
      </NuxtLink>
      <h1 class="font-semibold text-slate-800">Articles</h1>
    </header>

    <div class="flex flex-1 overflow-hidden">
```

Replace all of the above (from `<template>` through the `<div class="flex flex-1 overflow-hidden">` line) with:

```html
<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">
```

Then remove the closing `</div>` that matched the old outer wrapper — that is the final `</div>` before `</template>`:

```html
    </div>   ← remove this line (was closing the outer min-h-screen div)
  </div>     ← keep this (closes flex flex-1 overflow-hidden, now the root)
</template>
```

- [ ] **Step 2: Verify in browser**

Open `http://localhost:3000/articles`. Expected: article table renders inside the app shell, side panel still slides in from the right, no duplicate header.

- [ ] **Step 3: Commit**

```bash
git -C frontend add app/pages/articles/index.vue
git -C frontend commit -m "feat: articles — use app shell layout"
```

---

## Task 8: Update `suppliers/index.vue`

**Files:**
- Modify: `app/pages/suppliers/index.vue`

The suppliers page is a placeholder. Replace the entire template:

- [ ] **Step 1: Replace template**

Current template:

```html
<template>
  <div class="min-h-screen bg-slate-50 flex flex-col">
    <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center gap-4">
      <NuxtLink to="/" class="text-slate-400 hover:text-slate-700 transition-colors">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
      </NuxtLink>
      <h1 class="font-semibold text-slate-800">Suppliers</h1>
    </header>

    <main class="flex-1 flex items-center justify-center p-8">
      <div class="text-center max-w-sm">
        <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
          <svg class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
          </svg>
        </div>
        <h2 class="text-lg font-semibold text-slate-800 mb-1">Suppliers</h2>
        <p class="text-sm text-slate-500">Supplier management is coming soon.</p>
      </div>
    </main>
  </div>
</template>
```

Replace with:

```html
<template>
  <div class="flex-1 flex items-center justify-center p-8 bg-slate-50">
    <div class="text-center max-w-sm">
      <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <svg class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
        </svg>
      </div>
      <h2 class="text-lg font-semibold text-slate-800 mb-1">Suppliers</h2>
      <p class="text-sm text-slate-500">Supplier management is coming soon.</p>
    </div>
  </div>
</template>
```

- [ ] **Step 2: Commit**

```bash
git -C frontend add app/pages/suppliers/index.vue
git -C frontend commit -m "feat: suppliers — use app shell layout"
```

---

## Task 9: Update `warehouses/index.vue`

**Files:**
- Modify: `app/pages/warehouses/index.vue`

The warehouses page has its own internal sidebar (warehouse list picker) — that stays. Only the top `<header>` block and the outer wrapper div are removed.

- [ ] **Step 1: Remove header, adapt root div**

The current template opens with:

```html
<template>
  <div class="min-h-screen bg-slate-50 flex flex-col">

    <!-- Header -->
    <header class="bg-white border-b border-slate-200 px-6 py-4 flex items-center gap-4">
      <NuxtLink to="/" class="text-slate-400 hover:text-slate-700 transition-colors">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
        </svg>
      </NuxtLink>
      <h1 class="font-semibold text-slate-800">Warehouses</h1>
    </header>

    <div class="flex flex-1 overflow-hidden">
```

Replace all of the above with:

```html
<template>
  <div class="flex flex-1 overflow-hidden bg-slate-50">
```

Then remove the closing `</div>` that matched the old outer `min-h-screen` wrapper — the final `</div>` before `</template>`:

```html
    </div>   ← remove this line (was closing the outer min-h-screen div)
  </div>     ← keep this (closes flex flex-1 overflow-hidden, now the root)
</template>
```

- [ ] **Step 2: Verify in browser**

Open `http://localhost:3000/warehouses`. Expected: the warehouse grid editor renders correctly inside the app shell. The warehouse list sidebar on the left is still present (it's internal to the page). No duplicate header.

- [ ] **Step 3: Commit**

```bash
git -C frontend add app/pages/warehouses/index.vue
git -C frontend commit -m "feat: warehouses — use app shell layout"
```

---

## Task 10: Create stub pages

**Files:**
- Create: `app/pages/goods-in/index.vue`
- Create: `app/pages/goods-out/index.vue`
- Create: `app/pages/orders/index.vue`
- Create: `app/pages/production/index.vue`
- Create: `app/pages/settings/index.vue`

Each stub is a placeholder with a centered message. Only the title and icon differ.

- [ ] **Step 1: Create `app/pages/goods-in/index.vue`**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Goods In' })
</script>

<template>
  <div class="flex-1 flex items-center justify-center p-8 bg-slate-50">
    <div class="text-center max-w-sm">
      <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <svg class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
        </svg>
      </div>
      <h2 class="text-lg font-semibold text-slate-800 mb-1">Goods In</h2>
      <p class="text-sm text-slate-500">Goods-in management is coming soon.</p>
    </div>
  </div>
</template>
```

- [ ] **Step 2: Create `app/pages/goods-out/index.vue`**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Goods Out' })
</script>

<template>
  <div class="flex-1 flex items-center justify-center p-8 bg-slate-50">
    <div class="text-center max-w-sm">
      <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <svg class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
        </svg>
      </div>
      <h2 class="text-lg font-semibold text-slate-800 mb-1">Goods Out</h2>
      <p class="text-sm text-slate-500">Goods-out management is coming soon.</p>
    </div>
  </div>
</template>
```

- [ ] **Step 3: Create `app/pages/orders/index.vue`**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Orders' })
</script>

<template>
  <div class="flex-1 flex items-center justify-center p-8 bg-slate-50">
    <div class="text-center max-w-sm">
      <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <svg class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
        </svg>
      </div>
      <h2 class="text-lg font-semibold text-slate-800 mb-1">Orders</h2>
      <p class="text-sm text-slate-500">Order management is coming soon.</p>
    </div>
  </div>
</template>
```

- [ ] **Step 4: Create `app/pages/production/index.vue`**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Production' })
</script>

<template>
  <div class="flex-1 flex items-center justify-center p-8 bg-slate-50">
    <div class="text-center max-w-sm">
      <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <svg class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z" />
        </svg>
      </div>
      <h2 class="text-lg font-semibold text-slate-800 mb-1">Production</h2>
      <p class="text-sm text-slate-500">Production management is coming soon.</p>
    </div>
  </div>
</template>
```

- [ ] **Step 5: Create `app/pages/settings/index.vue`**

```vue
<script setup lang="ts">
definePageMeta({ middleware: 'auth' })
useSeoMeta({ title: 'Settings' })
</script>

<template>
  <div class="flex-1 flex items-center justify-center p-8 bg-slate-50">
    <div class="text-center max-w-sm">
      <div class="w-12 h-12 bg-slate-100 rounded-2xl flex items-center justify-center mx-auto mb-4">
        <svg class="w-6 h-6 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
        </svg>
      </div>
      <h2 class="text-lg font-semibold text-slate-800 mb-1">Settings</h2>
      <p class="text-sm text-slate-500">Select a category from the sidebar.</p>
    </div>
  </div>
</template>
```

- [ ] **Step 6: Verify all stub pages in browser**

Navigate to `/goods-in`, `/goods-out`, `/orders`, `/production`, `/settings`. Expected: each shows its placeholder inside the app shell, with the correct top nav item highlighted. The Settings stub says "Select a category from the sidebar."

- [ ] **Step 7: Commit**

```bash
git -C frontend add app/pages/goods-in/ app/pages/goods-out/ app/pages/orders/ app/pages/production/ app/pages/settings/
git -C frontend commit -m "feat: stub pages for all top-nav modules"
```
