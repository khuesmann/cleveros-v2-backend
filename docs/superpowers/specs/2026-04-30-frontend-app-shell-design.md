# Frontend App Shell — Design Spec

**Date:** 2026-04-30
**Scope:** Global layout (top nav + contextual sidebar) for all authenticated pages.

---

## Goal

Replace the per-page header pattern with a shared app shell. Every authenticated page gets a persistent top navigation bar and an optional contextual sidebar. Login and register keep a bare layout with no nav.

---

## Architecture

A single Nuxt layout (`default.vue`) wraps all authenticated pages. It renders:
1. `AppTopNav` — module switcher across the top
2. `AppSidebar` — contextual sub-navigation on the left, hidden when empty
3. `<slot />` — page content

The sidebar is data-driven via a `useModuleSidebar` composable. Pages that need a sidebar call it with their items; pages that don't call it get a full-width content area with no sidebar rendered.

A separate `auth.vue` layout is used by login and register — no nav, no sidebar.

---

## Top Navigation

**Items (left to right):** CleverOS logo (links to `/`) · Dashboard · Goods In · Goods Out · Orders · Production · Settings

**Right side:** user email + Sign out button

**Active state:** determined by route prefix match:

| Route | Active item |
|---|---|
| `/` | Dashboard |
| `/goods-in/*` | Goods In |
| `/goods-out/*` | Goods Out |
| `/orders/*` | Orders |
| `/production/*` | Production |
| `/settings/*` | Settings |
| `/articles`, `/suppliers`, `/warehouses` | Settings |

---

## Sidebar

`AppSidebar` receives an array of section groups. Each group has a label and a list of items (`{ label, to }`). Active item is highlighted based on exact route match.

If no items are registered (the page didn't call `useModuleSidebar`), `AppSidebar` renders nothing and the main content area takes full width.

**`useModuleSidebar` signature:**
```ts
useModuleSidebar(sections: Array<{
  label: string
  items: Array<{ label: string; to: string }>
}>)
```

The composable uses `provide` so `AppSidebar` can `inject` the sections. It must be called synchronously in `<script setup>`.

---

## File Map

```
app/
  layouts/
    default.vue              ← top nav + optional sidebar + slot
    auth.vue                 ← bare layout, no nav (login/register)
  components/
    AppTopNav.vue            ← logo, module links, user/logout
    AppSidebar.vue           ← renders sidebar sections; hidden if empty
  composables/
    useModuleSidebar.ts      ← provide sidebar items from a page
  pages/
    index.vue                ← remove old header, add definePageMeta layout:'default'
    login.vue                ← add definePageMeta layout:'auth'
    register.vue             ← add definePageMeta layout:'auth'
    articles/index.vue       ← remove old header
    suppliers/index.vue      ← remove old header
    warehouses/index.vue     ← remove old header
    goods-in/index.vue       ← new stub
    goods-out/index.vue      ← new stub
    orders/index.vue         ← new stub
    production/index.vue     ← new stub
    settings/index.vue       ← new stub
```

---

## Existing Pages

`articles/index.vue`, `suppliers/index.vue`, `warehouses/index.vue`, and `index.vue` each have a self-contained `<header>` that must be removed. The page content (main area, side panel) stays exactly as-is. No sidebar items are registered on these pages yet — that comes when the Settings sidebar is defined in a later phase.

---

## Stub Pages

Goods In, Goods Out, Orders, Production, and Settings each get a minimal placeholder:
- Page title in the content area
- "Coming soon" message
- No sidebar items registered

Same visual style as the existing `suppliers/index.vue` placeholder.

---

## Design Constraints

- No component library — custom Tailwind only
- Slate/blue palette consistent with existing pages
- Top nav background: `bg-slate-800` (dark, matches existing page headers in spirit)
- Sidebar background: `bg-white` with `border-r border-slate-200`
- Active sidebar item: `bg-blue-50 text-blue-600 border-r-2 border-blue-600`
- Layout must not break the existing side-panel pattern in `articles/index.vue` (flex row, panel slides in from right)

---

## Out of Scope

- Settings sidebar content (defined in a later phase)
- Goods In / Goods Out / Orders / Production sub-pages
- Moving articles, suppliers, warehouses under `/settings/*`
