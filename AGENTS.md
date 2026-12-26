# AGENTS.md

**Single source of truth for every coding agent working in this repo**, Claude Code, Kilo,
Codex, Cursor, or anything else. `CLAUDE.md` is a thin pointer to this file; do not
duplicate guidance there.

HR Budget Management System (ระบบจัดการงบประมาณทรัพยากรบุคคล), a Thai-language budgeting
app for a government HR division.

## Project Overview

Stack: **PHP 8.3 custom MVC** backend exposing a **JSON API (`/api/v1/*`)** + a **Vue 3 SPA**
(`frontend/`, PrimeVue + TanStack Query, JWT-cookie auth) as the only user-facing frontend.
MySQL/MariaDB. Deployed under Laragon at the subdirectory `/hr_budget/public/`.

> **Phase 6 cutover (2026-06-15):** the SPA replaced the server-rendered web/MVC pages. PHP
> now serves only `/api/v1/*` plus the compiled SPA shell (`public/app/index.html`, via the
> `Router::notFound()` catch-all). A single **legacy web remnant** is still wired up as a
> compatibility alias: ThaID login (`/thaid/login`, a 302 to the SPA-facing API flow, the
> SPA itself has the full ThaID flow).
> Budget-execution reporting (`/budgets`, `/budgets/export`) and the document vault
> (`/files`, `/folders`) were both retired post-cutover once the SPA reached parity (recover
> from the `pre-budgets-retire` / `pre-files-retire` tags). Other retired controllers/views
> are recoverable from the annotated git tag `pre-spa-cutover`.

## Commands

```bash
# Frontend = Vue 3 SPA in frontend/ (Vite dev server on :5174)
cd frontend && npm run dev
cd frontend && npm run build           # DEFAULT build → frontend/dist (base '/'), the CI artifact
# Local Laragon smoke build from frontend/ (PowerShell):
# $env:VITE_BASE='/hr_budget/public/app/'; $env:VITE_API_BASE_URL='/hr_budget/public'; npm run build
# Back at the repo root: node scripts/check-deploy-artifact.mjs --local
# Use DEPLOY.md for the production build that belongs in the commit.

# PHP tests (PHPUnit 10.5)
vendor/bin/phpunit --testsuite Unit
vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit --filter=testSomething tests/Unit/Foo.php   # single test
npm run test:coverage                  # HTML coverage → coverage/

# E2E (Playwright, Chromium only by default)
npm run test:e2e
npm run test:e2e:ui
BASE_URL=http://localhost/hr_budget/public npx playwright test tests/e2e/foo.spec.ts

# Full suite: unit → integration → e2e
npm test

# Verification gate (see "Verification & CI" below, this is what actually runs today)
composer verify                        # repo root: PHPStan + PHPUnit Unit
cd frontend && npm run verify          # typecheck + build
```

### Command details that trip agents up

- **Two `package.json` files, two toolchains:**
  - Root `package.json`, Playwright runner only (`npm run test:e2e`, `test:e2e:ui`,
    `test:e2e:headed`) + PHP test aliases (`test:unit`, `test:integration`, `test`,
    `test:coverage` that shell out to `vendor/bin/phpunit`).
  - `frontend/package.json`, the Vue 3 SPA (`npm run dev|build|typecheck|test:unit|verify`).
    Run SPA commands from `frontend/`, not the root.
- **Frontend build has two modes gated ONLY by the `VITE_BASE` env var (NOT by `mode`):**
  - Default (`npm run build`) → base `/`, outDir `dist` (CI artifact, git-ignored).
  - Deploy (`VITE_BASE=/hr_budget/public/app/ npm run build`) → base `/hr_budget/public/app/`,
    outDir `../public/app` (tracked, served by PHP).
  - Never gate the deploy base on `mode === 'production'`, a production build must stay base `/`.
  - Build the SPA from PowerShell rather than Git Bash to avoid MSYS path mangling of `VITE_BASE`.
- **Vite dev proxies `/api` to `VITE_API_URL` (default `http://hr_budget.test`)**, the
  default target 404s because the app lives under the `/hr_budget/public/` subdirectory;
  start the dev server with
  `VITE_API_URL=http://hr_budget.test/hr_budget/public npm run dev` for a working proxy.
- Test environment reads `DB_NAME=hr_budget_test` (set in `phpunit.xml` and
  `tests/bootstrap.php`). Ensure that database exists separately from `hr_budget`.

## Architecture

### Request lifecycle

`public/index.php` → loads `vendor/autoload.php` → `App\Core\ErrorHandler::register()` →
`Dotenv::safeLoad()` → `Auth::init()` → `routes/web.php` (register routes) → `Router::dispatch()`.

The root-level `index.php` simply `require`s `public/index.php` so the app runs whether the
document root is the repo root or `public/`. `.htaccess` rewrites non-existent paths into
`public/`. Real files under `public/app/assets/*` are served directly as static files (the
`!-f` rewrite condition), never hitting PHP.

**SPA shell serving (Phase 6):** any unmatched, non-API path falls through to
`Router::notFound()`, which returns the compiled SPA shell `public/app/index.html` (HTTP 200,
`text/html`) so deep links and hard refreshes boot the Vue app and let Vue Router resolve
client-side. `/api/*` misses stay a JSON 404. `/api/v1/*` plus the SPA shell are the only
server-rendered surfaces (besides the kept legacy remnant below).

### Routing (`src/Core/Router.php`)

- Static facade: `Router::get('/path/{id}', [Controller::class, 'method'])`
- Route params are regex-extracted and passed **positionally** to the handler
- `POST` with `_method=PUT|DELETE` field is treated as the actual method (still used by the
  legacy remnant routes)
- `dispatch()` strips the script directory prefix from the URI, so the same routes work
  whether accessed via `/hr_budget/public/foo` or `/foo` (script prefix awareness is critical
 , do not hardcode leading `/hr_budget/public` in route definitions)
- `routes/web.php` = the `/api/v1/*` block (the live app surface) + a tiny **legacy web
  remnant** block (ThaID login alias + `/logout` only). Everything else the SPA replaced was
  retired in the Phase 6 cutover and afterwards.
- Unmatched, non-API paths → the SPA shell via `notFound()`; unmatched `/api/*` paths → JSON 404.

### Data layer (`src/Core/Database.php`, `Model.php`, `SimpleQueryBuilder.php`)

- Singleton PDO via `Database::getInstance()` / `getPdo()`, there is no connection pool or container
- `App\Core\Model` is a thin base with `all()`, `find($id)`, `where()`, `create()`; subclasses
  in `src/Models/` mostly declare `protected $table` + `$fillable`. Some models add static
  helpers (e.g. hierarchy walks)
- **No ORM / migrations framework.** Migrations are hand-written SQL files in
  `database/migrations/` numbered sequentially (`001_*.sql`…, check the latest number before
  adding; a few unnumbered one-off SQL files also live there), applied via the runners that
  live in the same directory: `database/migrations/run_migrations.bat` /
  `run_migrations.sh` (each shells out to the `mysql` CLI)
- Config from env: `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
  `config/database.php` is tracked and reads `$_ENV` only; seed `.env` locally.

### Views (`src/Core/View.php` + `resources/views/`)

**The primary UI is the Vue SPA in `frontend/`.** The server-rendered view layer is
essentially gone, the only views left are `resources/views/errors/*`: standalone HTML error
pages (403/404/500/502/503/504/505) rendered by `App\Core\Auth` (403 on authz failure),
`Router::notFound()` (404 when the SPA build is missing), and `App\Core\ErrorHandler`
(500/{code}). The legacy layouts (`layouts/main.php`, `layouts/auth.php`), shared
`components/**`, and `auth/login.php` were removed once their last consumers
(the budget-execution + document-vault pages) were retired, recover from the
`pre-views-sweep` tag. **Do not add server-rendered pages, add SPA pages instead.**

`View::render('errors/404', $data)` renders a view; `$data` is `extract()`ed so keys become
local variables, and `Auth::user()` + `config/app.php` are auto-injected as `$auth` and
`$config`. A layout arg is still accepted but is now always a no-op: `View::render` degrades
to standalone output when the named `layouts/*.php` is absent (so `ErrorHandler`'s `'error'`
layout arg just renders the error view bare). One rule still applies to error views: wrap
internal URLs with `View::url()` (e.g. `href="<?= \App\Core\View::url('/') ?>"`) so links
stay correct under the `/hr_budget/public/` subdirectory deployment.

### Authentication

**Primary auth is JWT-cookie via `/api/v1/auth/*` + the SPA login page.** The legacy web
session-login routes/methods (`GET/POST /login`, `/logout`, forgot-password) were removed in
the Phase 6 cutover. `src/Core/Auth.php` is unchanged and still in use: `Auth::init()` runs in
bootstrap (and in the PHPUnit bootstrap) to start the session and hydrate
`$_SESSION[session.key]`. The SPA has the full **ThaID** flow (login button gated by
`/api/v1/auth/thaid/status`, full-page OAuth navigation to `/api/v1/auth/thaid/login`, and the
one-time flash error surfaced on the login page via `/api/v1/auth/thaid/flash`); the remaining
server-side bits are the `/thaid/login` 302 alias and the `/logout` session clear. The API
`AuthController` (`App\Api\Controllers\AuthController`) is a separate JWT class,
independent of the web `Auth` session login.

### Domain modules

These are now **SPA modules over the `/api/v1/*` API** (pages in `frontend/src/pages/`,
queries in `frontend/src/queries/`): budget-request workflow (create → submit →
approve/reject), disbursement/tracking wizard, dashboard + notifications, and all admin
master-data CRUD (organizations, fiscal years, categories/items, divisions, plans, target
types, targets, users). The legacy web controllers that served these (`DashboardController`,
`BudgetRequestController`, `BudgetController`, `DisbursementController`, `Admin*Controller`,
`BudgetTargetController`, `DivisionController`, `BudgetPlanController`) were **retired** in
the Phase 6 cutover, recover them from the `pre-spa-cutover` git tag if needed.

One legacy web remnant remains after the Phase 6 cutover. Budget-execution reporting and the
document vault were both retired once the SPA reached parity (PR #17 / `pre-budgets-retire`;
SPA vault PR #16 + fiscal-year init, `pre-files-retire`). The vault now lives entirely in the
SPA over `/api/v1/vault/*` (folders/files CRUD + `POST /api/v1/vault/years` to scaffold a
year's system folders):

- **ThaID login** (`/thaid/login` → 302 alias to `/api/v1/auth/thaid/login`, handled by
  `App\Api\Controllers\ThaIdController`). The SPA already has the full ThaID flow
  (status-gated login button + one-time flash error), so the alias is only a 302
  convenience for external links.

> Not a remnant: **request-attachment** upload (`/api/v1/requests/{id}/files`) is a live SPA
> feature served by `App\Api\Controllers\FileController` + `App\Services\FileService`
> (distinct from the retired web `App\Controllers\FileController`).

### REST API layer (`/api/v1/*`)

Separate from the web MVC side, API routes are registered at the top of `routes/web.php`:

- **Layering**: `src/Api/Controllers` → `src/Services` → `src/Repositories`, with
  request/response shapes in `src/Dtos` (PSR-4: one class per file). This differs from the web
  side's thin-controller/fat-model style with static `Models/*` methods, **follow the layered
  style for API work and do not mix the two styles in new API code**
- **Auth**: JWT Bearer tokens (`App\Core\Jwt`); `src/Api/Middleware/AuthMiddleware.php` rejects
  with 401 JSON. Login at `POST /api/v1/auth/login`
- **Responses**: always use the `src/Api/Responses/ApiResponse.php` envelope
  (`success`/`data`/`error`/`details` + pagination meta), **never `echo json_encode(...)`
  from an API controller**
- **CORS**: handled by `src/Api/Middleware/CorsMiddleware.php`
- Resources: fiscal-years, organizations, categories (+items), users, budget-requests
  (submit/approve/reject + notifications), files (upload), notifications
- KPI module (`/api/v1/kpi/*`): sources, definitions, multi-owner targets
  (`kpi_target_organizations`), actuals + verify, and the plan-linked dashboard;
  guarded by `kpi.view` / `kpi.manage` / `kpi.record_actual` (migration 105).

### Fiscal year conventions

- Buddhist calendar, `config/app.php > fiscal_year.current = 2570` (= 2027 CE)
- Year boundary: October 1 → September 30 (`start_month=10`, `end_month=9`)
- Most budget queries scope by `fiscal_year_id`; avoid assuming Gregorian year in date math

## Verification & CI

**The GitHub Actions CI workflow is currently `disabled_manually`** to conserve free Actions
minutes. Verification runs locally instead. Do not assume a PR was gated by CI.

### Local verification gate (what actually runs today)

- **`composer verify`** (repo root), PHPStan + PHPUnit Unit suite (`@analyse` then `@test:unit`).
- **`npm run verify`** (`frontend/`), `typecheck` (`vue-tsc -p tsconfig.app.json --noEmit && vue-tsc -p tsconfig.node.json --noEmit`) + `test:unit` (`vitest run`) + `build` (`vue-tsc -b && vite build`).
- **git `pre-push` hook is tracked** at `.githooks/pre-push` (enable per clone with
  `git config core.hooksPath .githooks`), blocks a push when either the local ref or the
  destination ref is `refs/heads/main`. For other pushes it runs `composer audit`, `composer verify`,
  and the frontend `npm run verify` (typecheck + Vitest + build). It resolves PHP from a known
  Laragon path and uses npm from PATH or a known local install. `git push --no-verify` skips it.
- **GitHub branch protection on `main`**, service-enforced. Requires changes to arrive through a
  PR and applies to admins (`enforce_admins: true`). It requires zero approving reviews because
  this repository has one admin, and it specifies no required status checks while GitHub Actions
  is disabled.

Run `composer verify` and `npm run verify` manually before pushing. Migration-only
diffs are ignored by CI's `paths-ignore`, so run the real-runner contract gate on
a disposable schema before releasing one:

```bash
MYSQL_BIN=/path/to/mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
DB_USERNAME=root DB_PASSWORD= php scripts/check_migration_contract.php
```

It imports the snapshot, runs the runner forward, proves a repeat run is a
no-op, rolls 101 back (ledger reconciled), and forwards again. The pre-push hook
runs it automatically when the push touches `database/migrations/**`,
`database/hr_budget_only.sql`, `scripts/apply_migrations.php` or the contract script
itself, using `MYSQL_BIN`, else Laragon's newest `mysql.exe`, else `mysql` on PATH.
It prints `Migration contract SKIPPED` when there is none, and the push fails when the
MySQL server is not running. The local hook blocks a direct
push from local `main` and a push to remote `main`, and runs both verification commands for other
pushes. GitHub branch protection is the service-enforced rule that also blocks direct changes to
remote `main`.

### Static analysis status

- **`vendor/bin/phpstan` IS wired**, exposed via `composer analyse`, included in
  `.github/workflows/ci.yml` as a DB-independent step (PR #39). The current configuration has no baseline.
- **`composer audit` IS wired in CI**, a blocking step in `.github/workflows/ci.yml`
  (backend job, after PHPStan, `--no-interaction`). Still not part of `composer verify`
  locally and not a composer script (a script named `audit` would recurse with the native
  command).

### CI facts (accurate if/when the workflow is re-enabled)

- **`config/database.php` is tracked in Git** and reads credentials from
  `$_ENV` only (never hardcode values in it). CI materializes it inline from
  env. Locally, seed the env from `.env`
  (DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD).
- **CI loads schema from `database/hr_budget_only.sql`**, not the numbered migrations.
  Migrations are for local/sequential DB evolution; the consolidated SQL is the CI snapshot.
- **`database/hr_budget_only.sql` carries no `CREATE DATABASE` / `USE` statements** (they
  were stripped; a guard test fails if one comes back) and contains INSERT data despite the
  "only" in its name. `mysql <db> < database/hr_budget_only.sql` therefore loads into `<db>`.
  It still overwrites the named database, so locally use `scripts/setup_test_db.sh`.
- **CI runs `--testsuite UnitCI` = the `Unit` suite minus `tests/Unit/Models/`** (declared in
  `phpunit.xml`, not as a directory list in `ci.yml`, so a new `tests/Unit/<X>/` is picked up
  automatically). Model tests need seeded reference rows the snapshot doesn't guarantee, so
  they are covered locally (`composer verify`) but not in CI. **Treat CI green as partial coverage.**
- **The `Integration` suite is never invoked by CI**, it runs only when a developer runs
  `vendor/bin/phpunit --testsuite Integration` locally against `hr_budget_test`.
- **CI's materialized DB config sets `PDO::ATTR_EMULATE_PREPARES => false`.** Local
  `config/database.php` is user-supplied, if you hit edge cases with `LIMIT ? OFFSET ?`,
  check this flag.
- **E2E is opt-in on CI.** The `e2e` job only runs on `workflow_dispatch` or when the PR
  carries the `run-e2e` label, and even then it executes `tests/e2e/api` only.
- **E2E credentials.** `tests/e2e/api/auth-flow.spec.ts` reads `E2E_USER_EMAIL` /
  `E2E_USER_PASSWORD` (defaults `test@hr.local` / `pass1234`, the user must exist in the
  target DB). The UI cookie-auth spec (`auth-login-logout.spec.ts`) hardcodes
  `admin@moj.go.th` / `admin123`. There is no seeding step for the other specs, they assume these users.
  `scripts/seed_e2e_fixture.php` seeds a throwaway `_test` schema with the `E2E_USER_*`
  account, an unread admin notification and dashboard chart data. It reads `DB_*` and
  `E2E_USER_*` from the environment and refuses any database not ending in `_test`.
  `tests/e2e/budget-requests-security.spec.ts` reads `E2E_ADMIN_EMAIL` /
  `E2E_ADMIN_PASSWORD` and `E2E_VIEWER_EMAIL` / `E2E_VIEWER_PASSWORD`.
- **Backend in CI:** `php -S 127.0.0.1:18080 -t public/ public/index.php`. Frontend:
  `npx vite preview --port 5174` after `npm run build`. `BASE_URL` + `API_URL` env switch the
  Playwright target.
- **CI skips docs/data/migration-only PRs** via `paths-ignore`. Don't expect CI runs on
  `*.md` / `PRPs/**` / `database/migrations/**`-only changes.

## Test environment (verified in `tests/bootstrap.php`)

- **Set up the local test database with `bash scripts/setup_test_db.sh`** (copies `hr_budget`
  schema + data into `hr_budget_test`). Do NOT pipe `database/hr_budget_only.sql` at it, see
  the CI section above for why that overwrites the dev database instead.
- **The test suite refuses to run against a database whose name doesn't end in `_test`**
  (guard in `tests/bootstrap.php`). Previously a local `.env` with `DB_DATABASE=hr_budget`
  silently pointed the whole suite at real data; `phpunit.xml`'s env values now override
  `.env` unconditionally.
- `phpunit.xml` uses short env names (`DB_NAME`, `DB_USER`, `DB_PASS`) but
  `config/database.php` reads `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. The bootstrap
  bridges them, keep both names in sync if you add new DB-related env.
- Bootstrap calls `Auth::init()` (starts a session) + `ob_start()`. **Any test asserting on
  response headers must account for the output buffer.**
- Test DB is `hr_budget_test` (separate from `hr_budget`). Create it before running
  integration tests.
- `JWT_SECRET` in `phpunit.xml` is a 64-char test value; a real `.env` must have ≥32 bytes or
  `Jwt::assertSecretSafe()` throws at first JWT use.

## Project layout conventions

Defined in `.agents/workflows/folder-structure.md`:

- `research/`, local-only analysis scratchpad (**git-ignored** since 2026-08-15; not part of
  the repo, pre-planning analysis lives on the primary machine only, tracked deliverables go
  to `PRPs/` or `docs/`)
- `PRPs/`, implementation plans (Pre-work Request Proposals) created before coding
- `project-log-md/`, session logs, task checklists, walkthroughs (git-ignored)
- `python/`, one-off analysis / migration scripts written in Python (separate venv)
- `scripts/`, shell helpers, migration runners
- `docs/agents/`, per-repo agent configuration (issue tracker, triage labels, domain docs)
- `archives/`, retired code/data; git-ignored subpaths include `archives/`, `*.sql`, `*.bak`

One-shot PHP debug scripts drop into the repo root or `public/` (e.g. `inspect_schema.php`,
`public/debug_ids.php`). They are working scratchpads, do not treat them as part of the
supported surface.

### Local-only skill pack (ux-ui-agent-skills)

- **What:** UX/UI design-system skill pack installed per-machine via
  `npx ux-ui-agent-skills init` (npm `ux-ui-agent-skills@2.5.1`, MIT,
  github.com/plugin87/ux-ui-agent-skills). Creates `tokens/`, `design-systems/`,
  `components/`, `accessibility/`, `frameworks/`, `taste/`, `content/`, `workflows/`,
  `.claude/skills/`, `.claude/rules/`, and 28 `scripts/*` QA tools (listed in `.gitignore`).
- **Status:** local-only + git-ignored, the remote does NOT track it. A fresh clone must
  re-run the install command.
- **Caveat:** `scripts/axe_audit.mjs` carries a local patch (offline-only axe-core, no CDN);
  `init --force` overwrites it, re-apply after re-init.
- **New-machine checklist beyond `git pull`:** `composer install` (vendor/); copy
  `.env.example` → `.env` (set `DB_*`, `JWT_SECRET`); `cd frontend && npm ci`;
  `npx ux-ui-agent-skills init`. Optional per-machine: graphify (see `graphify-out/` notes),
  graft (`graft build`), local `.ignore` copy.

## Conventions not obvious from filenames

- **PR title format** (`.github/PULL_REQUEST_TEMPLATE.md`): `<type>: <short description>` , 
  e.g. `feat(api): add budget request approval endpoint`. Commit messages in `git log` follow
  the same `feat(phase-N): ...` / `fix(deploy): ...` pattern.
- **Language rule:** Thai for all UI strings + user-facing error messages; English for logs,
  identifiers, and commit types. Existing code mixes Thai strings into DTO `validate()` error
  messages, match that.
- **Retirement is via git tags, not `archives/`.** `archives/` is git-ignored, moving code
  there deletes it from version control. Restore retired files with
  `git checkout <tag> -- <path>`. Tags: `pre-spa-cutover`, `pre-budgets-retire`,
  `pre-files-retire`, `pre-views-sweep`.
- **Local-only `.ignore` re-admits `graft/` to ripgrep search results** (pattern: `!graft/`
  plus excluding its caches). Intentionally untracked, copy the pattern to your machine for
  the same search behavior.

## Migration gotchas

- **No migration framework.** Files in `database/migrations/` are hand-written SQL applied via
  the runners in that directory (`run_migrations.bat` / `run_migrations.sh`, shell out to
  `mysql` CLI). Range currently `001`–`133` in the manifest (119 entries; migration 111 is gated).
- **`organizations` is the single unit tree** (ministry level 0, department 1, สำนัก/กอง and
  สำนักงานจังหวัด 2, sub-units 3–4). `OrganizationHierarchy` decides what may sit where, and
  closing a สำนัก/กอง or sub-unit closes everything under it. The หน่วยงาน menu edits the top two
  levels and the สำนัก/กอง menu (`/divisions`) the rest. No screen edits the `divisions` table
  any more; it and `/api/v1/divisions` remain, and `FiscalCodeReportService::byAgency()` still
  reads agency names from it.
- **ขาว-แดง/แผนปฏิบัติการฯ schema (PR 3A, migrations 106–110).** `strategic_nodes` +
  `plan_strategic_links` (strategy tree and plan links), `mtef_projections` (deduped by
  `grain_key`; `MtefRepository::grainKey()` is the PHP mirror), `multi_year_commitments` +
  `multi_year_commitment_schedules` (soft delete via `deleted_at`), `budget_quarterly_plans`
  (q1..q4 must equal `total_amount` within 0.05 baht), and `non_budgetary_fund_plans`;
  `expense_types` / `budget_line_items` gained `expenditure_nature`, and
  `budget_line_items` gained `budget_source`.
- **MOJ department scope is decision-gated (migration 111).** The active decision is PRD §6
  option A (OPS-only): `organizations` carries `MOJ-OPS` and its divisions only.
  `111_seed_moj_12_departments.sql` (+ rollback) is prepared but deliberately absent from
  `migrations.manifest`; enabling option B is a one-line manifest append plus a runner run,
  no code change. `AccessScopeResolver` already handles both via subtree expansion: a grant
  on `MOJ-OPS` sees only สป.ยธ., a grant on `MOJ` sees all 12 departments.
- **KPI ownership is many-to-many.** `kpi_target_organizations` (migration 104) is the source
  of truth for which organizations own a KPI target, with a `lead`/`co_owner` role and an
  optional per-org sub-target. `kpi_targets.organization_id` stays as the legacy single
  owner only; reads should use the bridge table.
- **`budget_monthly_snapshots` holds cumulative YTD figures at a close-of-period date,
  while `budget_trackings` holds monthly flows.** Read snapshots as `MAX(snapshot_date)` per
  grain (each organization's latest row, or `<= as_of_date`), then sum across organizations —
  never `SUM` across `snapshot_date`, which multiplies a year's total. Monthly/quarterly
  flows are deltas of successive YTD rows. Reads and imports go through
  `BudgetSnapshotRepository` / `BudgetSnapshotService`; the API is
  `GET /api/v1/budget-snapshots/dates`, `GET /api/v1/budget-snapshots/latest` and
  `POST /api/v1/budget-snapshots/import`. The SPA shows a `ข้อมูลสะสม ณ วันที่ ...`
  badge wherever a payload reports `data_source=snapshot`; Budget Execution also accepts
  `?as_of_date=YYYY-MM-DD`, and its import dialog posts to `/budget-snapshots/import`
  with a dry run before the real write.
- **Money moved between units is stored apart (migration 129).** Net budget is
  `allocated_received + act_returned + transfer`; `act_returned` (พ.ร.บ. โอนกลับ) leaves the
  agency, while `transfer` nets to zero across the agency. A `transfer_recipient` row holds
  what `holder_organization_id` moved to `organization_id` (NULL = the report names no
  office) and is only right together with the holder's own `org_total` row of the same date.
  Every org-level read must therefore count both scopes: by owner (dashboards,
  plan-vs-actual) or through `BudgetSnapshotViews`, whose owner and spender views always have
  equal grand totals. The report's first view is the one the browser picked last, else
  `report_settings.budget_view`.
- **`expense_type` rows repeat that money by budget type (migration 131).** One row per owner,
  report date and `expense_type_id`, what the owner moved to other units included. Never add
  them to the other two scopes. `BudgetExpenseTypeService` (`GET /api/v1/dashboard/expense-types`)
  reads them; what they leave of the headline figure is shown as "ไม่ระบุประเภท".
- **Recurring or capital spending is decided per item and per year (migration 132).** Only the
  plan book of a year says which items of งบดำเนินงาน count as รายจ่ายลงทุน, so an admin picks
  them on `/capital-items` (`capital_line_items`; the plan book total is
  `report_settings.plan_capital_<year>`). They are picked from `report_line` rows: the items
  named in a report, and, without an `expense_type_id`, the แผนงานบูรณาการ. These rows overlap
  each other and repeat the other scopes; never add them up. Names match without spaces.
- **The disbursement KPI is not the usage rate of the other cards.** `DisbursementKpiService`
  (`GET /api/v1/dashboard/disbursement-kpi`) scores the OCSC indicators against the act budget and
  leaves `pending` out; the cards divide by the net budget and count it. Round 1 uses the latest
  report up to 31 March, round 2 the latest one. Targets of 2569 and 2570 are constants of the
  service; an admin replaces them, or adds a year, on `/disbursement-kpi`
  (`report_settings.kpi_spending_<year>`, `kpi_disbursement_<year>`). The OCSC letters do not say
  whether `act_returned` leaves the budget, so `kpi_deduct_returned_<year>` decides it per year.
- **`python/import_budget_snapshots.py` writes nothing when a check fails** (row arithmetic,
  transfers netting to zero, a constant act budget, unknown units). Reviewed document errors
  go in a local `--corrections` file, never in the code: the repo is public.
- **Dashboard, Analytics and Budget Execution resolve the source per fiscal year.** Dashboard
  and Analytics read `org_total` snapshots when the year has any within the caller's scope;
  Budget Execution reads `activity_item` snapshots only when those rows exist (an
  `org_total`-only year keeps the tracking path). Otherwise they read `budget_trackings`, and
  every response carries `data_source` (`snapshot` | `tracking`) plus `as_of_date`. Passing
  `?source=tracking` to the dashboard, analytics or budget-execution endpoint forces the
  tracking path.
- **`budget_line_items` org columns hold `organizations.id`** (`ministry_id`, `department_id`,
  `division_id`, `section_id`), not `divisions.id`, and have no foreign key. Migrations 125–126 moved
  them off the closed placeholder units `MN-2044`, `DP-0869`, `DV-5bc1` and `SC-ff2b`; the old values
  are in `organization_remap_log`. 125 leaves `budget_trackings` and `disbursement_sessions` on the
  closed units on purpose (#237).
- **Number collisions exist:** `022_*` (two files), `023_*` (two files), `024_*` (two files).
  Several numbers are skipped (`005`, `006`, `020`, `030`, `039`, `042–049`, `055–059`).
  **Check the directory before adding a new one, don't just increment the highest existing number.**
- **Some migrations come in pairs** (`NNN_*.sql` + `NNN_rollback_*.sql`), keep that pattern if
  you add a reversible change.

## Key gotchas

- **Frozen legacy tables.** `budgets`, `budget_allocations` and `budget_records` are a
  read-only archive. Do not add new write queries against them; new budget facts go to
  `budget_line_items` and `budget_monthly_snapshots`.
- **SPA is served from `public/app/`**, a **tracked** build artifact (committed for production
  serving), produced by the deploy build. The Vite `base` and Vue Router base
  (`createWebHistory(import.meta.env.BASE_URL)`) must match the subdirectory; the default build
  (no `VITE_BASE`) stays base `/` → `frontend/dist` (git-ignored).
- **The SPA catch-all lives in `Router::notFound()`** (not a wildcard route, the `{name}` →
  `[^/]+` regex can't match nested paths). Keep the `/api/` JSON-404 branch **FIRST** so API
  misses never get HTML.
- Email/session/DB env vars are loaded with `Dotenv::safeLoad()`, so a missing `.env` won't
  throw, config fallbacks in `config/*.php` apply instead.

## Repeat mistakes and what enforces them

Classes that have recurred across reviews, paired with the check that makes the next one
impossible. A rule with nothing enforcing it is documentation, not a guard.

Start every new work item on a new branch. Never commit or push directly to `main`. Open a PR for review before merging. GitHub branch protection requires PRs for `main`; the local hook is a secondary reminder.

| Mistake class | Enforced by |
| --- | --- |
| Work committed and pushed directly to `main`, skipping PR review. | GitHub branch protection on `main` requires a PR and applies to admins. The tracked `.githooks/pre-push` hook (enable via `git config core.hooksPath .githooks`) also exits 1 when the local or remote ref is `refs/heads/main`, though `--no-verify` can bypass it. |
| A repository allow-list silently drops a field a service writes (the `current_level` submit bug). | `tests/Unit/Repositories/BudgetRequestRepositoryTest.php` writes every field the service sends and fails if one is dropped. Stub repos that override the write method bypass the allow-list, so they cannot catch this. |
| A controller relies on `AuthMiddleware::require()` alone and skips `AccessScopeResolver::can()` (5 of 36 controllers enforce `->can()` directly; 3 more use `AccessScopeResolver` directly, while service-scoped and legacy controllers are tracked in `ControllerRbacCoverageTest`). | `tests/Unit/Api/ControllerRbacCoverageTest.php` fails on any new controller action lacking `->can()` outside the explicit allowlist; remaining U9 sweep awaits Issue #103. |
| A service writes in several statements with no `Database::beginTransaction()`, so a mid-way failure leaves the tree half-migrated. | `BudgetCategoryServiceTest` covers the category level sync. Other multi-statement writers are not yet covered. |
| Soft-delete rows (`is_active = 0`) still surface in `findAll()` / `getTree()`. | `BudgetCategorySoftDeleteTest` and `tests/Unit/Services/FiscalCodeReportServiceTest.php::test_reports_skip_inactive_rows` fail when a report or repository drops the `is_active = 1` filter. Queries must still filter `is_active = 1` or the UI shows deleted rows. |
| MySQL `DECIMAL` values arrive as JSON strings and render as zero after a numeric cast. | `frontend/src/api/__tests__/fiscalCodeReports.spec.ts` covers finite numeric strings and rejects non-finite allocations. Reuse `finiteNumber()` at new report boundaries. |
| A write path trusts a client-supplied header (XFF) without a `TRUST_PROXY` gate. | `Request::clientIp()` is the single source; `RequestTest` covers the gate, the invalid-entry fallback, and the `unknown` sentinel. Never read `HTTP_X_FORWARDED_*` directly. |
| An xlsx text cell starts with `=`, `+`, `-`, `@`, tab or CR and executes as a formula when the workbook opens (formula injection). | `BudgetExecutionController` and `PlanVsActualController` write every text cell via `setCellValueExplicit(..., DataType::TYPE_STRING)`; `BudgetExecutionExportTest` and `PlanVsActualExportTest` fail if any text column drops the explicit-string type. Money/percent cells must stay numeric. |
| A query sums cumulative YTD snapshots across `snapshot_date` (multiplying a year up to 12×), or an org/grain with no row in a month silently drops out of the next month's stock. | `BudgetSnapshotRepository::monthlyOrgSeries` carries each org's last YTD forward; `DashboardServiceTest::monthly_series_carries_a_lagging_org_forward` and `BudgetExecutionServiceTest::quarter_splits_carry_a_lagging_grain_forward` pin `SUM(deltas) == latest YTD` and `q1..q4 == disbursed`. Legacy NULL-org rows are excluded by `readableGrainSql()`. |
| A tracking-query scope fragment (table alias `ds.`) is reused against `budget_monthly_snapshots`, which has no such alias. | `BudgetExecutionService::snapshotScopeFilter()` and `PlanVsActualService::snapshotScopeFilter()` build snapshot-table fragments from org-id lists; `BudgetExecutionServiceTest::scoped_user_reads_activity_item_snapshots_without_sql_error` fails on the old reuse. |
| A scoped (non-admin) caller mutates a global (owner-less) KPI target because visibility alone authorizes it. | `KpiService::updateTarget` and `deleteTarget` both require owner rows for scoped callers (`targetHasOwnerRows`); `KpiServiceTest::scoped_manager_cannot_delete_a_global_target` pins delete. |
| A hand-written SQLite copy of the budget request tables drifts from MySQL (revision `DEFAULT 0` after 115 set 1; ceiling money as `TEXT`, so `'0.00' <> 0` held in SQLite only) and tests pass against a schema production never has. | New tests build the tables with `Tests\Support\BudgetRequestSchema::create()`. `tests/Unit/BudgetRequestSchemaGuardTest.php` fails when any other test file declares them; its legacy allowlist may only shrink. |
| A page builds its error text inline (`e instanceof Error ? e.message : '...'`) and keeps its own copy of a message the server already sends, which then drifts (the request edit page's 409 text). | Read errors through `errorMessage(e, fallback)` from `frontend/src/lib/errorMessage.ts`. `frontend/src/lib/__tests__/errorMessage.guard.spec.ts` pins the inline count (75 when added) so it can only go down, and keeps the request pages at zero. |

## Stale docs to trust less than the code

- **`README.md` mentions `/budgets`, `/files`, `/folders` as live legacy remnants, they are
  retired.** The only live server-rendered remnant is ThaID login (`/thaid/login` → 302 alias).

## Kilo config

`.kilo/kilo.jsonc` is minimal: `$schema` + `snapshot: false` (git snapshots off). No
project-level agent/command/skill overrides, defaults apply.

## Secrets & credentials (กฎ 3 ชั้น, agent ทุกตัวต้องทำตาม)

**ชั้นที่ 1, วินัยตอนทำงาน:** ห้ามเปิดอ่านไฟล์ `.env`, `*.key`, `credentials*`
(ดูชื่อ key/โครงสร้างแทน); ห้ามส่งค่าจริงออกนอกเครื่อง (แชท/log/commit); ถ้าเจอ secret
ฝังในโค้ด ให้รายงานแค่ `file:line` + redact ค่า, ห้าม paste ค่าจริง (ตาม guard:
อย่าไว้ใจว่ากฎตัวอักษรจะกันได้ 100%, ชั้นที่ 2 คือเกราะจริง)

**ชั้นที่ 2, ล็อกที่ระบบ:** `.env`, `.env.*`, `credentials*`, keys ทั้งหมดอยู่ใน
`.gitignore` แล้ว (ตรวจด้วย `git check-ignore`); `config/database.php` อ่าน `$_ENV`
อย่างเดียวและถูก ignore ไว้; ห้ามฝัง secret ในโค้ด, รับผ่าน env เสมอ; creds ใน repo
(`admin@moj.go.th`, `test@hr.local` ฯลฯ) เป็น fixture สำหรับ dev/test เท่านั้น
ห้ามใช้ซ้ำ production

**ชั้นที่ 3, เลือกโมเดล:** งานทั่วไป/โค้ดไม่มีความลับ → โมเดลอะไรก็ได้; งานที่ต้องเปิด
ไฟล์ config หรือข้อมูลอ่อนไหว → ใช้โมเดลที่ไม่นำข้อมูลไปเทรน หรือ redact ค่าจริงก่อน

## Agent skills

Per-repo configuration that the engineering skills read. Full detail lives in `docs/agents/`;
these are the one-line summaries.

### Issue tracker

GitHub Issues on `Arnutt-N/hr-budget`, via the `gh` CLI. External PRs are **not** a triage
surface, `/triage` reads issues only. See `docs/agents/issue-tracker.md`.

### Triage labels

Canonical five-label vocabulary, unmapped (each role's label string equals its name). All five
exist on GitHub, no setup needed. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `CONTEXT.md` + `docs/adr/` at the repo root. `CONTEXT.md` exists (the
domain glossary); `docs/adr/` does not exist yet. See `docs/agents/domain.md`.
