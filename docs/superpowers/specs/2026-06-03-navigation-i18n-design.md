# Navigation i18n Design

**Date:** 2026-06-03
**Scope:** Add English/German translation support to the top nav and all sidebar components.

## Overview

Install `@nuxtjs/i18n`, configure two locales (English default, German switchable), extract all hardcoded navigation labels into flat locale files, and add an EN/DE toggle button to the top nav.

## Setup

- Install `@nuxtjs/i18n`
- Add to `nuxt.config.ts`:
  - `defaultLocale: 'en'`
  - `strategy: 'no_prefix'` (no URL prefix — clean routes)
  - `locales: [{ code: 'en', file: 'en.json' }, { code: 'de', file: 'de.json' }]`
  - `langDir: 'locales/'`
- Locale persists via cookie (default `@nuxtjs/i18n` behaviour — no extra config needed)

## Locale Files

Location: `frontend/locales/en.json` and `frontend/locales/de.json`

Flat key structure with dot-separated namespacing by area:

```
nav.*          — top-level nav items + sign out
sidebar.goodsIn.*
sidebar.production.*
sidebar.warehouse.*
sidebar.goodsOut.*
sidebar.orders.*
sidebar.settings.*
```

Full key list:

| Key | EN | DE |
|-----|----|----|
| `nav.dashboard` | Dashboard | Dashboard |
| `nav.goodsIn` | Goods In | Wareneingang |
| `nav.goodsOut` | Goods Out | Warenausgang |
| `nav.warehouse` | Warehouse | Lager |
| `nav.orders` | Orders | Bestellungen |
| `nav.production` | Production | Produktion |
| `nav.evaluation` | Evaluation | Auswertung |
| `nav.settings` | Settings | Einstellungen |
| `nav.signOut` | Sign out | Abmelden |
| `sidebar.goodsIn.deliveries` | Deliveries | Lieferungen |
| `sidebar.goodsIn.openDeliveries` | Open Deliveries | Offene Lieferungen |
| `sidebar.goodsIn.allDeliveries` | All Deliveries | Alle Lieferungen |
| `sidebar.goodsIn.gasDeliveries` | Gas Deliveries | Gaslieferungen |
| `sidebar.goodsIn.newGasDelivery` | New Gas Delivery | Neue Gaslieferung |
| `sidebar.production.production` | Production | Produktion |
| `sidebar.production.products` | Products | Produkte |
| `sidebar.production.recipes` | Recipes | Rezepte |
| `sidebar.warehouse.warehouse` | Warehouse | Lager |
| `sidebar.warehouse.overview` | Overview | Übersicht |
| `sidebar.goodsOut.goodsOut` | Goods Out | Warenausgang |
| `sidebar.goodsOut.allRecords` | All Records | Alle Einträge |
| `sidebar.goodsOut.collectivePickups` | Collective Pickups | Sammelabholungen |
| `sidebar.goodsOut.masterData` | Master Data | Stammdaten |
| `sidebar.goodsOut.forwarders` | Forwarders | Spediteure |
| `sidebar.goodsOut.customers` | Customers | Kunden |
| `sidebar.orders.orders` | Orders | Bestellungen |
| `sidebar.orders.allOrders` | All Orders | Alle Bestellungen |
| `sidebar.settings.setup` | Setup | Einrichtung |
| `sidebar.settings.warehouses` | Warehouses | Lager |
| `sidebar.settings.articleSubTypes` | Article Sub-Types | Artikel-Untertypen |
| `sidebar.settings.articleNames` | Article Names | Artikelnamen |
| `sidebar.settings.masterData` | Master Data | Stammdaten |
| `sidebar.settings.articles` | Articles | Artikel |
| `sidebar.settings.articlePrices` | Article Prices | Artikelpreise |
| `sidebar.settings.suppliers` | Suppliers | Lieferanten |
| `sidebar.settings.legalForms` | Legal Forms | Rechtsformen |
| `sidebar.settings.packagingNames` | Packaging Names | Verpackungsnamen |
| `sidebar.settings.articleNutritions` | Article Nutritions | Nährwertangaben |
| `sidebar.settings.documents` | Documents | Dokumente |
| `sidebar.settings.deliveryNoteTemplates` | Delivery Note Templates | Lieferscheinvorlagen |
| `sidebar.settings.hr` | HR | Personal |
| `sidebar.settings.employees` | Employees | Mitarbeiter |
| `sidebar.settings.positions` | Positions | Positionen |

## Language Switcher

Shows the language you can switch **to** (standard convention). Same styling as "Sign out" (`text-sm text-slate-400 hover:text-slate-200`).

**Desktop (xl+):** rendered with `hidden xl:block` between the user email and "Sign out" in the top nav bar right side.

**Mobile:** rendered inside the hamburger dropdown's bottom user bar, next to the email and "Sign out" button (the `border-t` section at the bottom of the mobile dropdown).

```html
<button @click="locale = locale === 'en' ? 'de' : 'en'"
        class="text-sm text-slate-400 hover:text-slate-200 transition-colors">
  {{ locale === 'en' ? 'DE' : 'EN' }}
</button>
```

The desktop instance has `hidden xl:block`; the mobile instance has no visibility class (it lives inside the already-hidden dropdown).

## Components to Update

All label replacements are `$t('key')` calls — no logic changes, only string substitution.

1. `app/components/AppTopNav.vue` — `navItems` labels, `sidebarNav` section/item labels, "Sign out", add switcher + `useI18n()`
2. `app/components/GoodsInSidebar.vue`
3. `app/components/GoodsOutSidebar.vue`
4. `app/components/ProductionSidebar.vue`
5. `app/components/WarehouseSidebar.vue`
6. `app/components/OrdersSidebar.vue`
7. `app/components/SettingsSidebar.vue`

## Out of Scope

- Translating page content, form labels, or error messages (nav only)
- Adding more languages beyond EN/DE
- Persisting locale preference server-side
