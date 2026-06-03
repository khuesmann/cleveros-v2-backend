# CLAUDE.md

Behavioral guidelines to reduce common LLM coding mistakes. Merge with project-specific instructions as needed.

**Tradeoff:** These guidelines bias toward caution over speed. For trivial tasks, use judgment.

## 1. Think Before Coding

**Don't assume. Don't hide confusion. Surface tradeoffs.**

Before implementing:
- State your assumptions explicitly. If uncertain, ask.
- If multiple interpretations exist, present them - don't pick silently.
- If a simpler approach exists, say so. Push back when warranted.
- If something is unclear, stop. Name what's confusing. Ask.


## 1.1 Obsidian use
- Use Obsidian to track the relations and dependencies of all modules
- Track all conceptual changes in the obsidian vault
- When building a new feature, gather information for it via obsidian vault
- Only extend the width of the graph if really needed and makes perfectly sense to do so

## 2. Simplicity First

**Minimum code that solves the problem. Nothing speculative.**

- No features beyond what was asked.
- No abstractions for single-use code.
- No "flexibility" or "configurability" that wasn't requested.
- No error handling for impossible scenarios.
- If you write 200 lines and it could be 50, rewrite it.

Ask yourself: "Would a senior engineer say this is overcomplicated?" If yes, simplify.

## 3. Surgical Changes

**Touch only what you must. Clean up only your own mess.**

When editing existing code:
- Don't "improve" adjacent code, comments, or formatting.
- Don't refactor things that aren't broken.
- Match existing style, even if you'd do it differently.
- If you notice unrelated dead code, mention it - don't delete it.

When your changes create orphans:
- Remove imports/variables/functions that YOUR changes made unused.
- Don't remove pre-existing dead code unless asked.

The test: Every changed line should trace directly to the user's request.

## 4. Goal-Driven Execution

**Define success criteria. Loop until verified.**

Transform tasks into verifiable goals:
- "Add validation" → "Write tests for invalid inputs, then make them pass"
- "Fix the bug" → "Write a test that reproduces it, then make it pass"
- "Refactor X" → "Ensure tests pass before and after"

For multi-step tasks, state a brief plan:
```
1. [Step] → verify: [check]
2. [Step] → verify: [check]
3. [Step] → verify: [check]
```

Strong success criteria let you loop independently. Weak criteria ("make it work") require constant clarification.

---

**These guidelines are working if:** fewer unnecessary changes in diffs, fewer rewrites due to overcomplication, and clarifying questions come before implementation rather than after mistakes.

---

## Project Structure

### Overview

Food manufacturing ERP (intake → production → shipment). Planned as SaaS for DE/AT/CH market. The system tracks batches ("Chargen") across the full supply chain with HACCP traceability.

- **v1 reference:** `/projects/clever-os` — the original monolith. Check it when implementing a module that also exists there.
- **v2 (this repo):** Laravel 12 API backend + Nuxt 4 SPA frontend, multi-tenant SaaS architecture.

### Backend (`/` — Laravel 12)

**Multi-tenancy:** `stancl/tenancy` with subdomain routing. Central routes handle tenant registration/management; all business routes run inside tenant context.

**Auth:** Laravel Sanctum (token-based). Roles: `admin`, `manager`, `pro`.

**Key packages:** `stancl/tenancy`, `laravel/sanctum`, `maatwebsite/excel`, `barryvdh/laravel-dompdf`, `darkaonline/l5-swagger`

**Route files** (`routes/`):

| File | Prefix | Description |
|---|---|---|
| `api.php` | `/api` | Entrypoint — registers all sub-route files under `tenancy` middleware |
| `auth.php` | `/api/auth` | Login, logout, user profile |
| `settings.php` | `/api/settings` | Master data CRUD (articles, recipes, customers, employees, …) |
| `goods-in.php` | `/api/goods-in` | Incoming deliveries + article traceability |
| `goods-out.php` | `/api/goods-out` + `/api/collective-pickups` | Outgoing deliveries and collective pickup bundles |
| `shifts.php` | `/api/shifts