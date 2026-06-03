# Importing Master Data from v1

Imports articles, suppliers, employees, warehouses, and related master data from the v1 `clever_os` database into a v2 tenant.

## Prerequisites

- The v1 SQL dump (e.g. `29.04.2026_11:00:01.sql`)
- A running MySQL instance with the v2 app already set up
- A tenant already created in v2 (via `POST /api/register` or directly)

---

## Step 1 — Create the staging database

```bash
sudo mysql -e "CREATE DATABASE clever_os_v1"
```

If `sudo mysql` doesn't work without a password, try:

```bash
sudo mysql -u root -e "CREATE DATABASE clever_os_v1"
```

## Step 2 — Load the dump

```bash
sudo mysql clever_os_v1 < "/path/to/dump.sql"
```

## Step 3 — Grant access to the app user

```bash
sudo mysql -e "GRANT ALL PRIVILEGES ON clever_os_v1.* TO 'cleveros'@'%'; FLUSH PRIVILEGES;"
```

The app user (`cleveros`) needs read access to the staging database during import.

## Step 4 — Configure `.env`

Add the following to `.env` (only `V1_DB_DATABASE` is required if the host/user/password are the same as the main DB):

```env
V1_DB_DATABASE=clever_os_v1
# V1_DB_HOST=127.0.0.1     # defaults to DB_HOST
# V1_DB_PORT=3306           # defaults to DB_PORT
# V1_DB_USERNAME=cleveros   # defaults to DB_USERNAME
# V1_DB_PASSWORD=...        # defaults to DB_PASSWORD
```

## Step 5 — Run the import

```bash
php artisan tenant:import-v1 <tenant-id>
```

The `tenant-id` is the subdomain slug used when registering the tenant (e.g. `acme` for `acme.clever-os.test`).

The command is **idempotent** — re-running it skips rows that already exist.

---

## What gets imported

| Table | Notes |
|---|---|
| `legal_forms` | direct |
| `article_base_types` | direct |
| `article_types` | direct |
| `article_sub_types` | v1 `color` column dropped |
| `article_packaging_names` | direct |
| `suppliers` | keeps `name`, `order_email`, `legal_form_id`; address fields dropped |
| `article_names` | rows with no `sub_type_id` skipped; `weight_unit` imported as `'kg'` |
| `articles` | `ht_article_id` → `article_number`; `allergenics` text → JSON; rows with no `sub_type_id` or empty `article_number` skipped |
| `article_nutritions` | only rows whose article was imported |
| `forwarders` | direct |
| `employee_positions` | `hourly_rate` converted from float (€) to integer (cents) |
| `employees` | `firstname + lastname` merged into `name` |
| `work_step_types` | direct |
| `work_steps` | direct |
| `warehouses` | direct (slug and sort_number preserved) |
| `warehouse_rows` | v1 `label` → `name` |
| `warehouse_columns` | no name in v1 — generated from `sort_number` |
| `warehouse_slots` | direct; `code` set to null |

### Known manual follow-ups

- **`weight_unit`** on article names is imported as `'kg'` for all records because the v1 database stores it as an unmapped integer. Update individual articles in Settings → Articles after import.
- **Warehouse column names** are generated numerically (`"1"`, `"2"`, …). Rename them in Settings → Warehouses if needed.

---

## Cleanup (optional)

Once the import is verified, drop the staging database:

```bash
sudo mysql -e "DROP DATABASE clever_os_v1"
```
