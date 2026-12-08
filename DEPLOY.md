# Deploy — topzlab.com/hr-budget (Plesk + Git)

Runbook for deploying this app to a Plesk host under the subdirectory
`httpdocs/hr-budget`, served at **`https://topzlab.com/hr-budget/public/app/`**.

The app is a PHP 8.3 JSON API + a compiled Vue SPA. Plesk pulls `main` from
GitHub; two things Git does NOT carry (`vendor/`, `.env`) are supplied on the
server.

---

## 1. Plesk Git — pull + deployment action

Websites & Domains → `topzlab.com` → **Git**:

- **Repository**: `https://github.com/Arnutt-N/hr-budget.git`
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

## 3. Database

Create a MySQL database in Plesk, then load the schema + a safe seed.

### Migration order before promoting a build

The app and the schema must ship the same contract. For every release that
changes the schema, run the migration **before** promoting the matching app
build (the new bundle calls columns the old schema lacks, and the old bundle
fails against the new API):

1. Run the runner with the same `.env` the app uses — it resolves the target
   from exported `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` /
   `DB_PASSWORD` first, then from the app `.env` when those are not exported:

   ```
   CONFIRM=yes php scripts/apply_migrations.php
   ```

   Every release prints the resolved target (`host:port user=... schema=...`)
   before any database write, and refuses to run when host, port, schema, or
   user is unresolved. Check it is the database you mean before continuing.
2. Then pull the matching `main` (and let the Composer deployment action run).

The runner records applied files in `schema_migrations` with an LF-canonical
SHA-256 checksum, so the same migration hashes identically on Windows and
Linux checkouts. Re-running is a no-op.

A target with no ledger is baselined (pre-094 migrations recorded as applied)
only when it proves the shipped snapshot's lineage: the representative tables,
the 093 folder column, and the `schema_snapshot_lineage` row matching the
lineage constant in the runner. Import the current `database/hr_budget_only.sql`
for a fresh schema, or set `BASELINE_SNAPSHOT` to the lineage being imported.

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


## Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| HTTP 500, log: `Failed opening ... vendor/autoload.php` | `vendor/` missing | run `composer install` (deployment action) |
| HTTP 500, log: `Invalid command 'Order'` | Apache 2.4 without mod_access_compat | already guarded with `<IfModule>` in `public/.htaccess` — pull latest |
| Login fails / 401 everywhere | `JWT_SECRET` empty in `.env` | set a long random `JWT_SECRET` |
| SPA loads blank, assets 404 at `/Program Files/Git/...` | SPA built in Git Bash (MSYS mangling) | rebuild in PowerShell (above), commit `public/app/` |
| API calls 404 / hit the domain root | SPA built without `VITE_API_BASE_URL` | rebuild with `VITE_API_BASE_URL=/hr-budget/public` |
| `No matching DirectoryIndex` at domain root | hitting `/` not `/hr-budget/public/app/` | use the full app URL |
