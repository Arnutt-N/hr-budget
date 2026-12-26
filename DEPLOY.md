# Deploy — topzlab.com/hr-budget (Plesk + Git)

Runbook for deploying this app to a Plesk host under the subdirectory
`httpdocs/hr-budget`, served at **`https://topzlab.com/hr-budget/public/app/`**.

The app is a PHP 8.3 JSON API + a compiled Vue SPA. Plesk pulls `main` from
GitHub; two things Git does NOT carry (`vendor/`, `.env`) are supplied on the
server.

---

## 1. Plesk Git — pull + deployment action

Websites & Domains → `topzlab.com` → **Git**:

- **Repository**: `https://github.com/Arnutt-N/hr-budget.git` (repo `Arnutt-N/hr-budget`)
- **Branch**: `main`
- **Deployment path**: `httpdocs/hr-budget`
- **Enable additional deployment actions** → run after every pull:

  ```
  composer install --no-dev --optimize-autoloader
  ```

  `vendor/` is git-ignored, so without this the app dies at
  `require vendor/autoload.php` → **HTTP 500**. This action rebuilds it on the
  server each pull.

> If Plesk has no Composer, use the prebuilt fallback ZIP (ships with `vendor/`):
> upload + extract into `httpdocs/hr-budget`. Then you can skip the action.

## 2. `.env` on the server (once — survives Git pulls)

File Manager → `httpdocs/hr-budget/` → copy `.env.production.example` → `.env`,
then fill:

- `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` — from Plesk → Databases
- `JWT_SECRET` — a long random string (login signs/verifies JWT with it). Generate:
  `powershell -c "$b=New-Object byte[] 32;[Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b);-join($b|%{$_.ToString('x2')})"`
- Keep `APP_DEBUG=false`, `COOKIE_SECURE=true`, `SESSION_SECURE=true` (HTTPS).
- Set `TRUST_PROXY=true` behind Plesk nginx — the app then trusts
  `X-Forwarded-Proto`/`X-Forwarded-For` for secure-cookie and HSTS decisions.

## 3. Database

Create a MySQL database in Plesk, then load the schema + a safe seed.

### Migration order before promoting a build

The runner loads the app `.env` through Dotenv from `vendor/`, so it needs
Composer dependencies installed first. Run, in order:

1. Record the live SHA (`git rev-parse HEAD`) for rollback, and put the site
   in a brief maintenance window — steps 2 to 4 must stay inside it.
2. Pull the matching `main` on Plesk and let the Composer deployment action
   finish (`composer install --no-dev --optimize-autoloader`). Without
   `vendor/`, the site returns HTTP 500 and the runner cannot load Dotenv;
   the runner now falls back to a plain `KEY=value` parser for `DB_*` keys
   when `vendor/` is absent, or export `DB_*` in the shell first.
3. Run the migration with the same `.env` the app uses — it resolves the
   target from exported `DB_HOST` / `DB_PORT` / `DB_DATABASE` /
   `DB_USERNAME` / `DB_PASSWORD` first, then from the app `.env` when those
   are not exported. The manifest currently lists 112 files, through
   `126_assign_line_item_divisions.sql` (`111_...` is gated, not listed):

   ```
   CONFIRM=yes php scripts/apply_migrations.php
   ```

   Every release prints the resolved target (`host:port user=... schema=...`)
   before any database write, and refuses to run when host, port, schema, or
   user is unresolved. Check it is the database you mean before continuing.
4. Close the maintenance window only after the runner finishes clean
   (re-running is a no-op) and a smoke check passes.

The runner records applied files in `schema_migrations` with an LF-canonical
SHA-256 checksum, so the same migration hashes identically on Windows and
Linux checkouts. Re-running is a no-op.

A target with no ledger is baselined (pre-094 migrations recorded as applied)
only when it proves the shipped snapshot's lineage: the representative tables,
the 093 folder column, and the `schema_snapshot_lineage` row matching the
lineage constant in the runner. Import the current `database/hr_budget_only.sql`
for a fresh schema, or set `BASELINE_SNAPSHOT` to the lineage being imported.
For rollback, pull the live SHA recorded in step 1 of "Migration order" above
(and re-run the Composer deployment action).

### Checks around migrations 120–124

They cover data that a development copy cannot show. All of them only read.
Run 1–5 on the target **before** the maintenance window:

```sql
-- 1) Units that neither menu would list: give each one a parent. Expect no rows.
SELECT id, code, name_th, org_type, is_active FROM organizations
 WHERE parent_id IS NULL AND (org_type IS NULL OR org_type NOT IN ('ministry', 'department'));

-- 2) Units that exist only in the old divisions table. The new menu will not show them.
SELECT d.code, d.name_th FROM divisions d
  LEFT JOIN organizations o ON o.code = d.code WHERE o.id IS NULL;

-- 3) Provincial offices whose type was changed: 121 would leave them under a closed
--    region. Set org_type back to 'province' first. Expect no rows.
SELECT id, code, org_type FROM organizations
 WHERE code REGEXP '^JP-[0-9]{2}$' AND NOT (org_type <=> 'province');

-- 4) Access that changes. OPS-PROV and PROV-RGN-* grants stop covering the provincial
--    offices; MOJ-OPS grants stop covering OPS-MIN. Decide the new grants first.
SELECT g.user_id, o.code FROM user_access_grants g
  JOIN organizations o ON o.id = g.scope_ref_id
 WHERE g.scope_type = 'organization'
   AND (o.code IN ('OPS-PROV', 'MOJ-OPS') OR o.code LIKE 'PROV-RGN-%');

-- 5) The foreign key that stops deleting a unit with budget requests. Expect one row.
SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'budget_requests'
   AND COLUMN_NAME = 'org_id' AND REFERENCED_TABLE_NAME = 'organizations';
```

After the migration, before closing the window, all 76 provincial offices must
sit directly under สป.ยธ.:

```sql
SELECT COUNT(*) FROM organizations o JOIN organizations p ON p.id = o.parent_id
 WHERE p.code = 'MOJ-OPS' AND o.code REGEXP '^OPS-JP-[A-Z]{3}$';
```

The runner has no down command. To undo, run the rollback files by hand in
reverse order, 126 down to 120.

### Checks around migrations 125–126

125 moves budget rows from the four closed placeholder units to the active ones, and 126
gives 59 reviewed FY 2569 line items a unit. Reports hide closed units, so moved rows
become visible. Run 1–3 on the target **before** the maintenance window; all only read:

```sql
-- 1) Line items that become visible, per year. Check that every amount is meant to show.
SELECT b.fiscal_year, COUNT(*), SUM(b.allocated_pba), SUM(b.allocated_received), SUM(b.disbursed)
  FROM budget_line_items b
  JOIN organizations o ON o.id = COALESCE(b.section_id, b.division_id, b.department_id, b.ministry_id)
 WHERE o.code IN ('MN-2044', 'DP-0869', 'DV-5bc1', 'SC-ff2b') GROUP BY b.fiscal_year;

-- 2) Disbursements left on the closed units. 125 does not move them: the shipped snapshot has only test figures.
--    If the target holds real ones, stop and decide where they belong first.
SELECT o.code, t.fiscal_year, COUNT(*), SUM(t.allocated), SUM(t.disbursed)
  FROM budget_trackings t JOIN organizations o ON o.id = t.organization_id
 WHERE o.code IN ('MN-2044', 'DP-0869', 'DV-5bc1', 'SC-ff2b') GROUP BY o.code, t.fiscal_year;

-- 3) Other tables that may point at the closed units. Run the statements it prints.
--    125 covers only budget_line_items, budget_requests, folders and source_of_truth_mappings.
SELECT CONCAT('SELECT ''', TABLE_NAME, '.', COLUMN_NAME, ''', COUNT(*) FROM `', TABLE_NAME,
              '` t JOIN organizations o ON o.id = t.`', COLUMN_NAME,
              '` WHERE o.code IN (''MN-2044'', ''DP-0869'', ''DV-5bc1'', ''SC-ff2b'');')
  FROM information_schema.KEY_COLUMN_USAGE
 WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = 'organizations'
   AND TABLE_NAME <> 'organizations';
```

After the migration, expect `125` rows for every column that held a closed unit and 59 rows for
`126`. Fewer than 59 means some line items differ from the reviewed ones and kept no unit:

```sql
SELECT migration, table_name, column_name, COUNT(*) FROM organization_remap_log
 GROUP BY migration, table_name, column_name;
```

### Checks around migrations 127–130

125 and 126 skip a target unit that is closed. 127 and 128 finish the same reviewed list for
closed units and open none, so their line items stay hidden in reports until the unit is reopened.
Where 125 and 126 moved everything, both do nothing.

129 adds columns to `budget_monthly_snapshots` and changes no figure; 130 creates
`report_settings`. Deploy the code only after both, because the reports read the new columns.
Money moved to other units appears only after the reports of that year are imported again:

```sql
-- One row per report date. A year imported again has transfer_total = 0 on every date.
SELECT fiscal_year, snapshot_date, SUM(snapshot_scope = 'transfer_recipient') AS recipient_rows,
       SUM(allocated_pba) AS act_budget, SUM(act_returned) AS returned, SUM(transfer) AS transfer_total
  FROM budget_monthly_snapshots WHERE snapshot_scope IN ('org_total', 'transfer_recipient')
 GROUP BY fiscal_year, snapshot_date ORDER BY snapshot_date;
```

The rollback of 129 deletes the `transfer_recipient` rows, so keep the import file.

### Checks around migration 131

131 only widens the `snapshot_scope` list and changes no figure. The dashboard shows the split by
expense type after the year is imported again with a file that has `expense_type` rows; until then
the section says that the year has no split. Compare the split with the totals it repeats:

```sql
-- untyped_net is what the reports give no type; every other gap means a wrong import.
SELECT snapshot_date,
       SUM(IF(snapshot_scope = 'expense_type', 0, net)) AS total_net,
       SUM(IF(snapshot_scope = 'expense_type', net, 0)) AS typed_net,
       SUM(IF(snapshot_scope = 'expense_type', -net, net)) AS untyped_net
  FROM (SELECT snapshot_date, snapshot_scope, allocated_received + act_returned + transfer AS net
          FROM budget_monthly_snapshots
         WHERE fiscal_year = 2569
           AND snapshot_scope IN ('org_total', 'transfer_recipient', 'expense_type')) report
 GROUP BY snapshot_date ORDER BY snapshot_date;
```

The rollback of 131 deletes the `expense_type` rows.

### Checks around migration 132

132 adds two name columns and the table `capital_line_items`, and changes no figure. Run it before
the new code is pulled: the dashboard reads the new columns. Then, for each fiscal year:

1. Import the year again with a file that has `report_line` rows. A full year is about 6,000 rows
   and takes over 45 seconds in one request, so use one file per three months.
2. On รายจ่ายประจำ/ลงทุน (`/capital-items`) pick the items the plan book counts as capital
   spending and enter its total. The page says "ตรงกับเล่มแผน" when nothing is missing. Until then
   the dashboard counts only งบลงทุน and says so.

```sql
-- Items to pick from, integrated plans and choices of each year.
SELECT s.fiscal_year, SUM(s.expense_type_id IS NOT NULL) AS item_rows, SUM(s.expense_type_id IS NULL) AS plan_rows,
       (SELECT COUNT(*) FROM capital_line_items c WHERE c.fiscal_year = s.fiscal_year) AS chosen
  FROM budget_monthly_snapshots s WHERE s.snapshot_scope = 'report_line' GROUP BY s.fiscal_year;
```

The rollback of 132 deletes the `report_line` rows and the choices of every year.

### Vault access rollout

Migration 101 seeds a read-only `vault_reader` role and assigns it to nobody.
The vault stays closed to non-admin users until a `super_admin` grants it.

Two paths keep privileged vault access automatically after 101:

- a `super_admin` role (the legacy admin check in `VaultAccessPolicy`), and
- any role holding `vault.manage` at scope `all` for `vault.manage`, or
  `vault.view` at scope `all` for read access (the RBAC grant check).

Before release, enumerate **both** paths when reviewing existing permissions:
check every `super_admin` grant (the legacy path) and every `vault.view` /
`vault.manage` all-scope grant (the RBAC path), then decide who may read the
vault and assign `vault_reader` at scope `all` through the user access-grants
screen. Without an active `super_admin` or an all-scope vault grant, nobody can
open the vault after this migration.

> ⚠️ The production `hr_budget` DB holds **real MoJ budget figures**
> (`budget_allocations`, `budget_monthly_snapshots`). Do NOT export real
> financial data to this public host — ship **schema + reference/demo data only**
> (RBAC, organizations, provinces, fiscal years, chart of accounts, one demo
> admin). Transactional/financial tables stay empty.

PHP version: ensure the domain runs **PHP 8.3+** (Plesk → PHP Settings).

## 4. Open the app

`https://topzlab.com/hr-budget/public/app/` — the trailing **`/app/`** is
required: the Vue Router base equals the Vite build base
(`/hr-budget/public/app/`). Bookmark that URL.

---

## How it routes (why the paths look the way they do)

- Document root is `httpdocs`; the app lives in `httpdocs/hr-budget/`.
- `BASE_URL` (PHP) is derived from the script dir — no hardcoded path.
- SPA is built with `VITE_BASE=/hr-budget/public/app/` (asset base) and
  `VITE_API_BASE_URL=/hr-budget/public` (so `apiFetch` calls
  `/hr-budget/public/api/v1/*`, not the domain root). **Rebuild in PowerShell**,
  never Git Bash — MSYS path conversion mangles `/hr-budget/...` into
  `/Program Files/Git/...` and bakes it into `index.html`:

  ```powershell
  cd frontend
  $env:VITE_BASE='/hr-budget/public/app/'; $env:VITE_API_BASE_URL='/hr-budget/public'
  npm run build   # → ../public/app  (commit this artifact)
  cd ..
  node scripts/check-deploy-artifact.mjs
  node scripts/check-deploy-artifact.mjs --git (git rev-parse HEAD)
  ```


## Release acceptance

[`docs/release-acceptance-r01-r10.md`](docs/release-acceptance-r01-r10.md) holds the R01 to
R10 evidence matrix, the role access matrix, the three-part rollback
(code, database, documents), and the post-deploy smoke list for Plesk.
Run the acceptance pack at a pinned full SHA before promoting a build.
GitHub Actions is disabled in this repository, so record pass only from
a named local or Plesk run. Do not deploy from this file alone.

## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| HTTP 500, log: `Failed opening ... vendor/autoload.php` | `vendor/` missing | run `composer install` (deployment action) |
| HTTP 500, log: `Invalid command 'Order'` | Apache 2.4 without mod_access_compat | already guarded with `<IfModule>` in `public/.htaccess` — pull latest |
| Login fails / 401 everywhere | `JWT_SECRET` empty in `.env` | set a long random `JWT_SECRET` |
| SPA loads blank, assets 404 at `/Program Files/Git/...` | SPA built in Git Bash (MSYS mangling) | rebuild in PowerShell (above), commit `public/app/` |
| API calls 404 / hit the domain root | SPA built without `VITE_API_BASE_URL` | rebuild with `VITE_API_BASE_URL=/hr-budget/public` |
| `No matching DirectoryIndex` at domain root | hitting `/` not `/hr-budget/public/app/` | use the full app URL |
