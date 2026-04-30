# Production Products CRUD — Design Spec

> **For agentic workers:** Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Build a Products CRUD under the Production section of the frontend, backed by the existing `/api/settings/products` and `/api/settings/products/{id}/work-steps` endpoints.

**Architecture:** Two pages — a list page and a detail page — following the established goods-in pattern. Work steps are managed (add/remove) on the detail page. No reordering for now.

**Tech Stack:** Nuxt 4, Vue 3, TypeScript, Tailwind CSS, existing `useApi()` composable, existing `SearchableSelect` component.

---

## Scope

This spec covers the frontend only. All required backend endpoints already exist:

| Method | Endpoint | Purpose |
|--------|----------|---------|
| GET | `/api/settings/products?per_page=500` | List all products |
| POST | `/api/settings/products` | Create product |
| GET | `/api/settings/products/{id}` | Load product detail |
| PUT | `/api/settings/products/{id}` | Update product |
| DELETE | `/api/settings/products/{id}` | Delete product |
| POST | `/api/settings/products/{id}/work-steps` | Add a work step |
| DELETE | `/api/settings/products/{id}/work-steps/{wsId}` | Remove a work step |

Supporting data endpoints (already exist):
- `GET /api/settings/recipes?per_page=500`
- `GET /api/settings/production-lines?per_page=500`
- `GET /api/settings/pallet-types?per_page=500`
- `GET /api/settings/article-sub-types?per_page=500`
- `GET /api/settings/work-steps?per_page=500`

---

## Data Model (API shape)

### Product (from `ProductResource`)
```typescript
interface Product {
  id: number
  product_number: string
  name: string
  recipe_id: number | null
  production_line_id: number | null
  pallet_type_id: number | null
  article_sub_type_id: number | null
  mhd_days: number | null
  work_shift_capacity: number | null
  weight_primary: number | null
  price_per_kg_in_cent: number | null   // stored as cent×1000 (i.e. €/kg × 100000)
  is_archived: boolean
  default_loss_mixture: number | null   // decimal, e.g. 0.05 = 5%
  default_loss_fruits: number | null
  default_loss_packaging: number | null
  recipe?: { id: number; name: string }
  production_line?: { id: number; name: string }
  pallet_type?: { id: number; name: string }
  work_steps?: ProductWorkStep[]
}

interface ProductWorkStep {
  id: number
  product_id: number
  work_step_id: number
  sort_number: number
  work_step?: { id: number; name: string; work_step_type_id: number; type?: { id: number; name: string } }
}
```

**Price note:** `price_per_kg_in_cent` is an integer representing €/kg × 100000 (i.e. 5 cent precision per kg). Display as `(value / 100000).toFixed(5)` € or simply as a raw integer input labelled "Price (€/kg ×100000)" — confirm with user before detail implementation. Simpler: just show/store the raw integer and label it clearly.

---

## Files to Create / Modify

| Action | Path |
|--------|------|
| Create | `frontend/app/pages/production/products/index.vue` |
| Create | `frontend/app/pages/production/products/[id].vue` |
| Modify | `frontend/app/components/AppSidebar.vue` |
| Modify | `frontend/app/components/AppTopNav.vue` (isActive for `/production`) |

---

## Page 1 — List: `production/products/index.vue`

### Layout
`<div class="flex flex-1 overflow-hidden bg-slate-50">` with main content area + optional right side panel (same root structure as `goods-in/index.vue`).

### Main area
- **Toolbar:** search input (filters by name or product_number) + "New product" button (ml-auto, blue).
- **Table** columns: `#` (product_number, mono), `Name`, `Recipe`, `Production line`, `Archived` (badge).
- Clicking a row navigates to `/production/products/{id}`.
- Empty state: "No products yet" or "No results match your search."

### "New product" side panel
Opens on "New product" click. Width `w-96`. Fields:
- `product_number` (required, text, max 100)
- `name` (required, text, max 255)

Save calls `POST /api/settings/products`. On success, `navigateTo('/production/products/' + res.data.id)`. On error, shows inline error message.

Save button disabled until both fields are filled.

### Data loading
```typescript
await useAsyncData('products-list', async () => {
  const res = await api.get<{ data: Product[] }>('/api/settings/products?per_page=500')
  products.value = res.data ?? []
})
```

---

## Page 2 — Detail: `production/products/[id].vue`

### Layout
Full-height page (no flex sidebar), `min-h-screen bg-slate-50`. Header bar + main content with `max-w-4xl mx-auto p-8 space-y-6`.

### Header bar
`bg-white border-b border-slate-200 px-6 py-4 flex items-center gap-4`

- Back arrow → `/production/products`
- Product number (mono, small) + name (bold)
- Archived badge (`bg-slate-100 text-slate-500`) if `is_archived`
- Right side: error message (if save error) + Edit / Save / Cancel buttons + Delete icon button

Edit mode toggle: same pattern as `goods-in/[id].vue` — `editing` ref, `startEdit()` copies values into a `form` reactive object, `saveEdit()` calls `PUT`, `cancelEdit()` resets.

### Details card
`bg-white border border-slate-200 rounded-xl overflow-hidden`

Header row: "Details" label + Edit / Save / Cancel controls.

Two-column grid (`grid grid-cols-2 gap-x-8 gap-y-4`) with these fields:

| Field | Input type | Notes |
|-------|-----------|-------|
| Product # | text | read-only always (shown as label even in edit mode) |
| Name | text | |
| Recipe | SearchableSelect | options from `/api/settings/recipes` |
| Production line | SearchableSelect | options from `/api/settings/production-lines` |
| Pallet type | SearchableSelect | options from `/api/settings/pallet-types` |
| Article sub-type | SearchableSelect | options from `/api/settings/article-sub-types` |
| MHD days | number (min 0) | |
| Work shift capacity | number (min 0) | |
| Weight (primary) | number (min 0, step 0.001) | |
| Price (ct/kg) | number (integer) | label "Price per kg (in cent)" |
| Default loss mixture | number (0–1, step 0.001) | |
| Default loss fruits | number (0–1, step 0.001) | |
| Default loss packaging | number (0–1, step 0.001) | |
| Archived | checkbox | shown as toggle in edit mode, badge in view mode |

### Work steps card
`bg-white border border-slate-200 rounded-xl overflow-hidden`

Header: "Work steps" + "Add work step" button (small, blue text).

**List:** table with columns: `Step` (name) | `Type` (work_step.type.name). Remove button (trash icon) per row — only enabled, no confirmation needed for work steps. Empty state: "No work steps configured."

**Add form** (shown when adding): single `SearchableSelect` from available work steps (filtered to exclude already-added ones). "Add" button calls `POST /api/settings/products/{id}/work-steps` with `{ work_step_id }`. On success, refreshes the product.

### Delete product
Inline confirm bar (same red `bg-red-50` pattern as other pages). "Delete this product? This cannot be undone." — Yes/Cancel. Calls `DELETE /api/settings/products/{id}`, then `navigateTo('/production/products')`. 

Backend returns 422 if product is referenced by orders — show the error message inline.

### Data loading
```typescript
const { error } = await useAsyncData(`product-${id}`, async () => {
  const [pRes, recipesRes, linesRes, palletsRes, subTypesRes, workStepsRes] = await Promise.all([
    api.get<{ data: Product }>(`/api/settings/products/${id}`),
    api.get<{ data: Recipe[] }>('/api/settings/recipes?per_page=500'),
    api.get<{ data: Line[] }>('/api/settings/production-lines?per_page=500'),
    api.get<{ data: Pallet[] }>('/api/settings/pallet-types?per_page=500'),
    api.get<{ data: SubType[] }>('/api/settings/article-sub-types?per_page=500'),
    api.get<{ data: WorkStep[] }>('/api/settings/work-steps?per_page=500'),
  ])
  product.value    = pRes.data
  recipes.value    = recipesRes.data ?? []
  lines.value      = linesRes.data ?? []
  pallets.value    = palletsRes.data ?? []
  subTypes.value   = subTypesRes.data ?? []
  workSteps.value  = workStepsRes.data ?? []
})
if (error.value || !product.value) throw createError({ statusCode: 404 })
```

---

## Sidebar & Nav Changes

### `AppSidebar.vue`
Add a "Production" section before "Goods In":

```typescript
{
  label: 'Production',
  items: [
    { label: 'Products', to: '/production/products' },
  ],
},
```

`isActive` must handle sub-paths: add a case for `/production/products`:
```typescript
if (to === '/production/products') return route.path === to || route.path.startsWith(to + '/')
```

### `AppTopNav.vue`
The existing `isActive` default branch already handles `/production/products` correctly:
```typescript
return route.path === to || route.path.startsWith(to + '/')
```
No change needed.

---

## Error Handling

- 404 on detail page: throw `createError({ statusCode: 404, message: 'Product not found' })`
- Save errors: inline `saveError` ref shown above Save button
- Delete blocked by orders: show the 422 message from the API inline

---

## Patterns to Follow

- All existing pages in `frontend/app/pages/` use `useApi()` composable
- `SearchableSelect` component is auto-imported, takes `v-model`, `:options` (array of `{ id, name }`), and `placeholder`
- Side panels use `w-96 bg-white border-l border-slate-200 flex flex-col shrink-0`
- Detail page headers follow `goods-in/[id].vue` exactly
- Spinner SVG for loading states follows the existing pattern
