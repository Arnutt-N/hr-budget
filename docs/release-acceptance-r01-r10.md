# Release acceptance R01 to R10

Acceptance pack for PR-10 (R10). The pack states what evidence proves each
requirement, which roles may do what, how to roll back, and what to check
after deploy. The pack does not deploy anything.

GitHub Actions is `disabled_manually` in this repository. Local runs are
the gate. Do not record a requirement as pass from CI status. Record pass
only from a named local or Plesk run at a pinned SHA.

## How to use this pack

1. Pin the release SHA with `git rev-parse HEAD`. Write the full 40
   character SHA in every row of section 1.
2. Run the checks in section 1 on a separate test database and in a
   browser. Attach the named artifact for each row.
3. Walk the role matrix in section 2 with one authorized account per role.
4. Keep section 3 open during deploy. Roll back code, database, and
   documents as three separate actions.
5. Run the smoke list in section 4 after deploy on Plesk. Close the
   maintenance window only after every smoke row passes.

Status values are `Pass`, `Fail`, and `Not run`. `Not run` is not a pass.
Record `Not run` with a reason when a lane is skipped.

## 1. Evidence matrix R01 to R10

Required evidence comes from PRD sections R01 to R10 and plan Appendix E.
Each row names the artifact a reviewer must see before the row can pass.

| Req | Priority | Required artifact | Check command or surface | Pass rule |
|-----|----------|-------------------|--------------------------|-----------|
| R01 | P0 | Before and after counts per table, skipped rows with reason, UTF-8 proof for seed SQL and exports, rerun shows no change | Thai audit and dry-run repair planner from PR-01; `scripts/seed_expense_type_fiscal_codes.php` as name reference | No replacement characters in repaired fields. Amounts and permissions unchanged. Second run changes zero rows. |
| R02 | P0 | Restore drill for database and Vault, time to restore, classification register with approver and reason, pending count | Restore on disposable schema and Vault copy before any write to live data | Restore succeeds before R01 repair writes live rows. Pending rows stay visible in reports. No row is dropped for a zero amount. |
| R03 | P0 | Import sample, dry-run diff, duplicate and unmatched rows, batch rollback history, file and operator record per batch | Snapshot import dialog dry run, then confirm. PDF 24 files plus paired Markdown give 24 points in time | Re-import of the same file adds no amount. Changed file forces a new dry run. Failed batch leaves no half batch. Rollback does not overwrite later edits. |
| R04 | P0 | Mapping table for fiscal year, organization, activity, expense type, and allocation rows. Orphan check output | `config/import_fiscal_codes.php`, `tests/e2e/fiscal-code-reports-smoke.spec.ts` | Codes stay text. Year 2569 empty database has 15 parents at 13 digits, 75 children at 20 digits, 15 activities at 17 digits, and no orphans. Year 2570 needs its own evidence. Broken names go to the repair queue even when the code is valid. |
| R05 | P0 | Screen versus Excel comparison with identical filters, per fiscal year and source label, edge cases listed in PRD R05 | Dashboard, Analytics, Budget Execution, Plan vs Actual with `?source=tracking` forced path | Amounts match when scope matches. Response carries `data_source` and `as_of_date`. Negative transfer shows a warning. Missing or zero divisor shows cannot calculate. Positive value under 0.01 percent shows `< 0.01%`. |
| R06 | P1 | Event log before and after, result for every menu the role can see, destination heading and URL per menu | `npx playwright test tests/e2e/mtef-navigation.spec.ts --project=chromium` when the file exists. Admin with full rights sees 32 items under `#app-sidebar nav` | Menu works during load, after load, and on API failure. Mouse, keyboard, and small viewport all reach the same URL. |
| R07 | P1 | Variance list per document, approver per variance, plan linkage chain, quarterly sum check | `src/Services/QuarterlyPlanService.php`, `src/Repositories/MtefRepository.php`. Seven plans per year. Quarterly q1 to q4 equals total within 0.05 baht | Totals stay separate from detail rows. Every target row names organization and period. KPI ownership uses `kpi_target_organizations`. Block publish while a variance lacks approval. |
| R08 | P1 | Cell map for 19 sheets, recalculated values, formula count against the 4,472 cell baseline, print check | Prototype file with 19 sheets. Keep P4 template formulas. Anonymous personnel sample only | Every sheet matches after recalculation. Formula loss is zero apart from added rows. Personal data visibility follows role rights. |
| R09 | P1, P2 | Concurrent request test, two-sided transfer proof, approval history, document versions for P2 | `tests/e2e/budget-request-workflow.spec.ts`, `tests/e2e/disbursement-tracking-workflow.spec.ts`, separate database connections for concurrency case | Duplicate submit returns the same ID. Conflicting edit returns 409. Transfer net is zero. Negative retroactive rows remain auditable. P2 items do not block P0 sign-off. |
| R10 | P1 | This pack completed at a pinned SHA. Separate database test result, browser result, ledger proof, migration proof, deploy artifact proof, rollback drill, post-deploy smoke | Sections 1 to 4 of this file. Commands below | Every row in section 1 is Pass or has a recorded exception with an owner. No row passes on CI status alone. |

### SHA pinning

Record these values at the top of the acceptance run. A run without a
pinned SHA proves nothing about the release candidate.

| Field | Source | Value to record |
|-------|--------|-----------------|
| Code SHA | `git rev-parse HEAD` on the release branch | Full 40 character SHA |
| Deploy artifact SHA | Same code SHA, checked with `--git` | Full 40 character SHA must differ from a short SHA. Reject short forms. |
| Database snapshot | `database/hr_budget_only.sql` lineage constant in `scripts/apply_migrations.php` | Lineage string, currently `hr_budget_only.sql@fiscal-p2` |
| Manifest tail | Last line of `database/migrations/migrations.manifest` | Currently `126_assign_line_item_divisions.sql` (112 entries). Migration 111 is gated and absent from the manifest. |
| Test database | Local test run | Must end in `_test`, normally `hr_budget_test`. The suite refuses any other name. |
| Plesk live SHA | Plesk Git pull target on `main` | Record before deploy for rollback. See section 3. |

### Commands for R10

Run from the repository root unless a command says otherwise.

```powershell
# Pin the candidate. Copy the full SHA into the acceptance record.
git rev-parse HEAD

# Deploy artifact at the pinned SHA. Production bases only.
node scripts/check-deploy-artifact.mjs --git <FULL40_SHA>

# Local Laragon artifact in public/app. Laragon bases only.
node scripts/check-deploy-artifact.mjs --local

# Separate database suite. Requires hr_budget_test to exist.
php vendor/bin/phpunit --testsuite Integration
vendor/bin/phpunit --testsuite Unit

# Local gate. PHPStan plus Unit suite.
composer verify

# Frontend typecheck, unit tests, default build to frontend/dist.
# Run from frontend/.
npm run verify
```

The tracked `public/app` holds the production build, so `--local` fails on a clean
checkout. Build the Laragon artifact in a separate worktree and check that directory.
The build must not write into the main checkout.

```powershell
git worktree add --detach <PATH> <FULL40_SHA>
# Link vendor and frontend/node_modules into <PATH>, then build from <PATH>/frontend:
$env:VITE_BASE = '/hr_budget/public/app/'
$env:VITE_API_BASE_URL = '/hr_budget/public'
npm run build
node scripts/check-deploy-artifact.mjs --local <PATH>/public/app
```

Migration contract on a disposable schema. The script creates and drops
its own schema named `hr_budget_migration_contract_*`. It imports the
snapshot, runs the runner forward, proves a repeat run is a no-op, rolls
101 back, reconciles the ledger, and forwards again.

```bash
MYSQL_BIN=/path/to/mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
DB_USERNAME=root DB_PASSWORD= php scripts/check_migration_contract.php
```

On Windows PowerShell, set the same variables before the call.

```powershell
$env:MYSQL_BIN = 'C:\path\to\mysql.exe'
$env:DB_HOST = '127.0.0.1'; $env:DB_PORT = '3306'
$env:DB_USERNAME = 'root'; $env:DB_PASSWORD = ''
php scripts/check_migration_contract.php
```

Forward migration on the target database. The runner prints the resolved
target before any write and refuses unresolved host, port, schema, or
user. Read the printed target before you confirm.

```bash
CONFIRM=yes php scripts/apply_migrations.php
```

Browser evidence. Playwright runs Chromium by default.

```bash
npm run test:e2e
BASE_URL=http://localhost/hr_budget/public npx playwright test tests/e2e/<spec>.ts
```

### Browser lanes for R10

Save one screenshot per lane. Redact personal data before you attach it.

| Lane | Surface | File | Pass rule |
|------|---------|------|-----------|
| 1 | Home page regression against trunk | `r10-01.png` | File matches the expected build |
| 2 | Requester view | `r10-02.png` | Sees only own scope |
| 3 | Approver view | `r10-03.png` | Actions follow permission and scope |
| 4 | Finance amounts | `r10-04.png` | Totals reconcile |
| 5 | Vault | `r10-05.png` | Authorized user downloads the file |
| 6 | Import | `r10-06.png` | No duplicate rows after re-import |
| 7 | Export | `r10-07.png` | Text cells are safe in Excel |
| 8 | API error shape | `r10-08.png` | Error body is JSON from `ApiResponse` |
| 9 | Rollback version | `r10-09.png` | Previous build opens |
| 10 | Post-deploy totals | `r10-10.png` | Amounts match the pre-deploy record |

Performance record for R10. Measure Dashboard open time for one fiscal
year in milliseconds. Run five rounds on the same machine with the same
mock data after a database and build swap. Record the median as the
baseline with SHA and dataset size. Investigate when the new median is
more than 20 percent slower. When the new work has no direct baseline,
use a 3 second total budget to first visible result and record each new
step time separately.

### Acceptance record per row

Fill one record per requirement. Keep the record with the release notes.

| Field | Entry |
|-------|-------|
| Requirement | R01 to R10 |
| Lane | Unit, live browser, perf, or post-deploy |
| Code SHA | Full 40 character SHA |
| Test database or Plesk host | Name only. Never secrets. |
| Role and fiscal year and organization | Role name, Buddhist year, organization scope |
| Expected result | One sentence |
| Actual result | One sentence with the measured value |
| Status | Pass, Fail, or Not run |
| Evidence path | Screenshot, log, or export path with personal data removed |
| Reviewer | Name |
| Exception owner | Required when status is Fail or Not run |

### Local evidence at `2d264e60af9dfc9b9396ad0b6855cc37820bbfb1` (2026-12-20)

Counts and exit codes only. This table records local runs for PR 09 and PR 08. It is not the PR 10 sign-off, and it does not set the status of the R01 to R10 rows in the evidence matrix above.

| Check | Surface | Actual | Status |
|-------|---------|--------|--------|
| `composer verify` | Local PHP with PHPStan | 1,218 Tests, 4,012 assertions, 266 files analysed, exit 0 | Pass |
| `phpunit --testsuite Integration` | Disposable schema `hr_budget_pr09_test`, snapshot plus manifest through 119 | 24 tests, 44 assertions, exit 0 | Pass |
| `phpunit --testsuite Integration` | Laragon `hr_budget_test` at port 3306 | 3 errors, exit 2. Ledger has 99 rows and no entry for migrations 114 to 119. Tracked in #227 | Fail |
| `python -m pytest -q python` | Local Python | 94 passed, exit 0 | Pass |
| `npm run verify` | Frontend with `VITE_BASE=/`, output to `frontend/dist` | 58 test files, 298 tests passed, build exit 0 | Pass |
| `node scripts/check-deploy-artifact.mjs --git 2d264e60af9dfc9b9396ad0b6855cc37820bbfb1` | Tracked `public/app` production bases | Pass, exit 0 | Pass |
| Laragon build in a separate worktree, then `check-deploy-artifact.mjs --local` | Detached worktree at `2d264e6` with `VITE_BASE=/hr_budget/public/app/` and `VITE_API_BASE_URL=/hr_budget/public` | 125 files, build exit 0, check exit 0. Main checkout and its `public/app` unchanged | Pass |
| `npx playwright test --project=chromium --workers=1 --retries=0` | Separate PHP `127.0.0.1:18080` on disposable schema `hr_budget_pr09_fy_test`, Vite `127.0.0.1:5174` | 77 tests: 58 passed, 17 failed, 2 did not run. Tracked in #221 and #223 to #225 | Fail |
| Browser open of the Laragon build | Apache on port 80 | `Not run`. Apache currently serves the tracked production build from `public/app`. The asset URL in that `index.html` returns 404 | Not run |
| PR 08 role sweep | Separate Vite and PHP stack at `2d264e6` | 398 checks: 379 pass, 13 fail, 2 skip, 4 note. Inventory: 16 `requiresAdmin` pages, 32 sidebar links. Failures tracked in #218 to #220 and #222 | Fail |

The role sweep and Playwright run above did not use Apache. Section 2 records
later local Apache checks and the status of the manual walk.

### Laragon Apache lane at `e14f0c4e397954b6ead695b2c910da8311693bc5` (2026-12-21)

The Apache row above was measured at `2d264e6`. At `e14f0c4` the same lane was
run again and passed.

| Check | Surface | Actual | Status |
|-------|---------|--------|--------|
| Laragon build in a separate worktree, then `check-deploy-artifact.mjs --local` | Detached worktree at `e14f0c4` with `VITE_BASE=/hr_budget/public/app/` and `VITE_API_BASE_URL=/hr_budget/public` | 125 files, index has 5 Laragon-base refs and 0 production-base refs, build exit 0, check exit 0. Main `public/app` unchanged | Pass |
| Browser open of the Laragon build | Laragon Apache 2.4.66 with PHP 8.3.36 on port 80; Laragon MySQL 8.4.3 on port 3306 | Laragon build swapped in after backup and restored, `git status --porcelain -- public/app` clean. HTTP 200 for shell `/hr_budget/public/`, the 4 asset URLs and the favicon URL (5 Laragon-base refs), `/hr_budget/public/api/v1/auth/thaid/status`, and Host `hr_budget.test /`. Chromium at `/hr_budget/public/app/` shows the login h1 "ระบบงบประมาณบุคลากร"; `/hr_budget/public/app/fiscal-code-reports` redirects to the same login page (login form visible in the evidence log); only the expected 401 `/api/v1/auth/me` fires when logged out | Pass |
| Migration ledger check | Laragon `hr_budget` and `hr_budget_test` at port 3306 | Both ledgers have 105 rows through `119_fill_division_short_names.sql`; migrations 114–119 were applied on 2026-12-21. `hr_budget` pre-change backup: `.audit/backups/hr_budget-pre-114-119-20261221.sql` | Pass |
| `phpunit --testsuite Integration` | Laragon `hr_budget_test` at port 3306, ledger 105 | 24 tests, 44 assertions, exit 0. Evidence: `.audit/pr09/integration-laragon-e14f0c4.out.txt`; migration logs `migration-hr_budget_test-20261221.out.txt` and `migration-hr_budget-20261221.out.txt` | Pass |
| `node scripts/check-deploy-artifact.mjs --git e14f0c4e397954b6ead695b2c910da8311693bc5` | Tracked `public/app` production bases | Pass, exit 0 | Pass |

The Laragon build uses the `/hr_budget/public/app/` router base; `/hr_budget/public/fiscal-code-reports` returns the shell but resolves to `/dashboard`. Evidence: `.audit/pr09/apache-lane-20261221.out.txt`.

### Manual acceptance rows at `e14f0c4e397954b6ead695b2c910da8311693bc5` (2026-12-21)

The rows below record measured results for reviewer checking. Evidence paths
under `.audit/` are local-only and git-ignored. The deploy artifact `--git`
check has no saved log, only the exit code recorded here.

| Requirement | Lane | Code SHA | Database or surface | Expected result | Actual result | Status | Evidence | Reviewer |
|-------------|------|----------|---------------------|-----------------|---------------|--------|----------|----------|
| R10 | Local migration and database | `e14f0c4e397954b6ead695b2c910da8311693bc5` | Laragon `hr_budget_test` on port 3306; ledger 105 | Migrations 114–119 applied; Integration passes | `hr_budget` and `hr_budget_test` ledgers 105 rows; Integration 24 tests, 44 assertions, exit 0 | Pass | `.audit/pr09/integration-laragon-e14f0c4.out.txt`; `.audit/pr09/migration-hr_budget_test-20261221.out.txt`; `.audit/pr09/migration-hr_budget-20261221.out.txt` | Pending three-party sign-off |
| R10 | Live browser, Laragon Apache | `e14f0c4e397954b6ead695b2c910da8311693bc5` | Laragon Apache 2.4.66 with PHP 8.3.36 on port 80; Laragon build at `/hr_budget/public/app/` | Shell, all asset URLs, API status and login page render with HTTP 200; only the expected logged-out 401 `/api/v1/auth/me` | 125-file build, 5 Laragon-base refs, 0 production-base refs; shell, 4 asset URLs and favicon, API status and deep link 200; Chromium login h1 "ระบบงบประมาณบุคลากร" at `/hr_budget/public/app/` | Pass | `.audit/pr09/apache-lane-20261221.out.txt` | Pending three-party sign-off |
| R10 | Deploy artifact | `e14f0c4e397954b6ead695b2c910da8311693bc5` | Tracked `public/app`, production bases | `check-deploy-artifact.mjs --git` exits 0 | Exit 0; Laragon worktree `--local` also exit 0 (125 files) | Pass | `public/app/index.html` at `e14f0c4` (exit-code only, no saved log) | Pending three-party sign-off |

### Local follow-up at `1a78392599daba3e86866695ff484feccb491394` (2026-12-22)

PHPUnit Integration on Laragon `hr_budget_test` (port 3306) passed 24 tests
and 44 assertions. Both Laragon ledgers matched all 105 manifest filenames
through migration 119, with no missing, extra, or duplicate entries. The
`--git` deploy artifact check passed at this revision. The local role checks
and restore rehearsal are recorded in sections 2 and 3.

The manual role walk with authorized accounts on `hr_budget_test` was deferred
for this round. Three-party sign-off is pending. Plesk post-deploy smoke rows
1 to 20 remain `Not run`. Issue #214 tracks these items.

Local evidence summary: `.audit/pr09/r10-resume-1a78392.md`.

## 2. Role access matrix

Walk this matrix with one authorized account per role on the test
database first, then on Plesk after deploy. Denied means the API returns
403 or the menu and route are absent. Denied is a pass condition for
rows marked Deny.

Permission codes below come from the seeded migrations and the API
controllers at the pinned SHA. Confirm the list at release time with
the permission screen. Do not invent a code that the seed does not hold.

| Capability | Requester | Approver | Reporter viewer | Finance | Executive | Document admin |
|------------|-----------|----------|-----------------|---------|-----------|----------------|
| Sign in and see own scope | Allow `request.view`, `request.create`, `request.submit` | Allow `request.view`, `request.approve`, `request.reject` | Allow `report.view` | Allow `budget.view`, `disbursement.view`, `disbursement.record` | Allow `report.view`, `budget.view` | Allow `vault.view` or `vault.manage`, plus `super_admin` legacy path |
| Create and submit budget request | Allow in own organization scope | Deny create unless separately granted | Deny | Deny unless separately granted | Deny | Deny |
| Approve or reject request | Deny | Allow in approval chain scope | Deny | Deny | Deny | Deny |
| Edit budget and master data | Deny | Deny unless `budget.edit` granted | Deny | Allow only if `budget.edit` granted. Default deny | Deny | Deny |
| Delete budget data | Deny | Deny | Deny | Deny unless `budget.delete` granted | Deny | Deny |
| Record disbursement | Deny | Deny | Deny | Allow `disbursement.record` in scope | Deny | Deny |
| View reports and dashboard | Own scope only | Own scope only | Allow `report.view` in scope | Allow in scope | Allow read only in scope | Deny unless `report.view` granted |
| Export reports | Own scope only, text cells forced to string type | Own scope only | Allow in scope | Allow in scope | Allow read export in scope | Deny unless granted |
| KPI view | Deny unless `kpi.view` granted | Deny unless granted | Allow only if `kpi.view` granted | Deny unless granted | Allow only if `kpi.view` granted | Deny |
| KPI manage and record actual | Deny | Deny | Deny | Deny | Deny | Deny unless `kpi.manage` or `kpi.record_actual` granted |
| Manage organizations and users | Deny | Deny | Deny | Deny | Deny | Deny unless `org.manage`, `user.manage`, `role.manage`, or `masterdata.manage` granted |
| Upload request attachment | Allow for own request in scope | Allow only where the request scope allows | Deny | Deny unless the request scope allows | Deny | Deny for request files unless granted |
| Download request attachment | Own request only | Chain scope only | Deny | Deny unless granted | Deny | Deny unless granted |
| Vault list and download | Deny | Deny | Deny | Deny | Deny | Allow with `vault.view` at scope `all`, or `vault_reader` at scope `all`, or `super_admin` role |
| Vault upload, folder create, delete | Deny | Deny | Deny | Deny | Deny | Allow with `vault.manage` at scope `all`, or `super_admin` role |
| Cross-organization read | Deny. Foreign org returns 403 | Deny outside chain scope | Deny outside scope | Deny outside scope | Deny outside scope | Vault all-scope only. Budget data still denied |
| Grant access to another user | Deny | Deny | Deny | Deny | Deny | Allow only with `user.manage` at scope `all` |

Notes on the matrix.

- Scope comes from `AccessScopeResolver`. A grant on `MOJ-OPS` sees only
  สป.ยธ. A grant on `MOJ` sees all 12 departments. Migration 111 stays
  gated in the manifest until the owner selects that option.
- Vault has two allow paths. The legacy path is the `super_admin` role
  in `VaultAccessPolicy`. The RBAC path is `vault.view` or
  `vault.manage` at scope `all`. Migration 101 seeds `vault_reader`
  with `vault.view` and assigns it to nobody. Before release, list
  every `super_admin` holder and every all-scope vault grant. Assign
  `vault_reader` at scope `all` through the user access-grants screen
  to each approved reader. Without one of the two paths, no non-admin
  user can open the Vault.
- Request attachments and Vault files are different surfaces. Request
  attachments go through `FileController` and `FileService` under
  `/api/v1/requests/{id}/files`. Vault files go through
  `/api/v1/vault/*` under `VaultAccessPolicy`. Test both. A pass in one
  surface proves nothing in the other.
- Personal data. Personnel lists in R08, attachment downloads, and
  Vault downloads expose personal or financial data. Test with the
  lowest role that should be denied and record the 403. Never attach a
  screenshot that shows a citizen ID, a salary figure for a named
  person, or a secret value.
- Export safety. Every text cell in Budget Execution and Plan vs Actual
  exports must use explicit string type. A cell that starts with `=`,
  `+`, `-`, `@`, tab, or carriage return must not execute as a formula
  when the workbook opens.

### Local role checks (2026-12-22)

Chromium ran one role at a time at `1a78392599daba3e86866695ff484feccb491394`
through loopback Apache on port 18082, using the disposable MySQL schema
`hr_budget_r10_1a78392_test` on port 3307. The test used fixture accounts,
fiscal year 2569, and the `OPS-STRAT` scope where applicable.

| Role or scope | Observed result |
|---------------|-----------------|
| All six fixture roles | Signed in successfully |
| Requester | Created and submitted two requests in scope |
| Division approver | Advanced one request to the department level and rejected the other |
| Reporter viewer | Opened Plan vs Actual, read the scoped summary, and received an Excel workbook |
| Finance | Saved and read back the fixture disbursement amounts |
| Executive | Opened Dashboard and read the scoped summary for 2569 |
| Document admin | Uploaded a fixture file and downloaded matching bytes |
| Foreign organization | Explicit Dashboard request for `OPS-PROV` returned HTTP 403 for all six roles |
| Vault download without access | Download returned HTTP 403 for the five roles without Vault access |

Result: 25 passed, 0 failed, 0 skipped. The run used the browser and its
authenticated API session. Evidence: `.audit/pr09/apache-r10-1a78392/matrix-run4.log`.

### Manual matrix walk

The record below is pending on `hr_budget_test` through Apache with authorized
accounts. Record one row per role per surface.

| Role account | Surface | Expected | Actual | Status | Evidence |
|--------------|---------|----------|--------|--------|----------|
| Requester | Request create and submit | Allow in scope | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Approver | Approve and reject | Allow in chain | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Reporter viewer | Report view and export | Allow read only | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Finance | Disbursement record | Allow in scope | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Executive | Dashboard read | Allow read only | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Document admin | Vault download | Allow with vault grant | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Document admin | Vault upload | Allow with vault.manage all | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Every role | Foreign organization read | Deny 403 | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |
| Every role | Unauthorized Vault download | Deny 403 | Not run: manual walk on `hr_budget_test` through Apache pending | Not run | — |

## 3. Rollback

Rollback has three independent parts. Code, database, and documents
roll back in that order. Do not mix a database rollback with a code
redeploy in one step. Record the live SHA and the database backup name
before deploy starts. See `DEPLOY.md` section 3, step 1.

Stop conditions. Stop the deploy and roll back when any condition
holds.

- The migration runner stops on a failed file.
- The resolved target printed by the runner is not the intended schema.
- Smoke checks in section 4 fail on login, dashboard totals, or Vault
  download.
- The deploy artifact check fails at the target SHA.

### 3a. Code rollback

1. Put the site in a maintenance window on Plesk.
2. In Plesk Git, pull the recorded live SHA instead of `main`.
3. Let the deployment action finish.
   `composer install --no-dev --optimize-autoloader`
4. Confirm `public/app/` matches the recorded SHA.
   `node scripts/check-deploy-artifact.mjs --git <RECORDED_FULL40_SHA>`
5. Open `https://topzlab.com/hr-budget/public/app/` and run smoke rows
   1 to 4 in section 4.
6. Close the maintenance window only after smoke passes.

Code rollback does not undo database writes. Continue to section 3b when
the failed release ran migrations.

### 3b. Database rollback

1. Keep the site in the maintenance window. Block writes first.
2. Restore the pre-deploy database backup taken before step 3 of
   `DEPLOY.md` section 3. Prefer a full restore over hand edits.
3. When a full restore is not possible, roll back only the migrations
   that the failed release applied. Use the paired rollback file for
   each applied migration in reverse manifest order.
   Rollback files follow the pattern `NNN_rollback_*.sql` beside the
   forward file in `database/migrations/`.
4. After any rollback file runs, reconcile the `schema_migrations`
   ledger. Remove or correct the ledger row for the rolled back file
   so a forward run reapplies it cleanly. The contract check proves
   this path for migration 101.
5. Prove the ledger and schema agree before you reopen writes.

   ```sql
   SELECT filename, checksum FROM schema_migrations ORDER BY filename;
   ```

   Compare the output with `database/migrations/migrations.manifest`.
   Every manifest file through `121_flatten_provincial_offices.sql`
   must appear once. Migration 111 must not appear while it stays gated.
6. Re-run the contract check on a disposable schema before the next
   forward attempt.

   ```bash
   MYSQL_BIN=/path/to/mysql DB_HOST=127.0.0.1 DB_PORT=3306 \
   DB_USERNAME=root DB_PASSWORD= php scripts/check_migration_contract.php
   ```

7. Reapply forward migrations only after the contract check passes.

   ```bash
   CONFIRM=yes php scripts/apply_migrations.php
   ```

8. Re-running the forward runner must be a no-op. If the second run
   changes rows, stop and investigate before reopening writes.

Database warnings.

- The production database may hold real MoJ budget figures. Never pipe
  `database/hr_budget_only.sql` at a named database to reset it: the
  import loads into whatever database is named on the command line and
  replaces its tables. Use `scripts/setup_test_db.sh` for the local test
  database only.
- A target with no ledger is baselined only when it proves snapshot
  lineage. The shipped lineage is `hr_budget_only.sql@fiscal-p2`. A
  stale dump fails the baseline by design.
- Never edit a checksum in `schema_migrations` to make a run pass.
  Restore or roll back instead.

### 3c. Document and Vault rollback

1. List every file uploaded during the failed release window from the
   Vault and from request attachments. Record file name, uploader,
   and time.
2. Move new uploads from the failed window to a quarantine folder
   outside the live Vault tree. Do not delete them. The owner decides
   keep or purge after totals reconcile.
3. Restore Vault folders and files from the pre-deploy Vault backup
   when the failed release changed folder structure or system folders.
   Migration 099 creates the Vault system root. Migration 101 changes
   Vault permissions only.
4. Re-check Vault permissions after restore. Confirm the `vault_reader`
   role and every all-scope grant match the pre-deploy list from
   section 2. Confirm at least one `super_admin` or all-scope grant
   remains, or the Vault opens for nobody.
5. Ask each uploader to re-upload quarantined files after the site
   reopens. Record the re-upload time against the original file name.

Document rollback never deletes audit history. Request approval history,
import batch history, and `schema_migrations` rows stay unless the
database restore in section 3b replaces them as a whole.

### Rollback drill record

Run the drill on the test database and a Vault copy before the first
Plesk deploy of a release train. Record the drill.

| Field | Entry |
|-------|-------|
| Date and operator | 2026-12-22. Local scripted rehearsal. Reviewer pending. |
| Code SHA rolled back from and to | First switched from `1a78392599daba3e86866695ff484feccb491394` to `e14f0c4e397954b6ead695b2c910da8311693bc5` (documentation only). The other rows of this table describe that first drill. A second rehearsal between different application versions is recorded below. |
| Database backup name and restore duration | Restored the fixture backup `schema.sql` from `hr_budget_r10_1a78392_test` into new schema `hr_budget_r10_restore_bdd01767_test` on MySQL port 3307. Schema creation and import took 19.35 seconds. |
| Vault backup name and restore duration | Restored one fixture file from `vault-backup` in 0.112 seconds. File content and the database reference matched the source. |
| Ledger check result | All 105 migration filenames and checksums, 71 table checksums, and names of 6 views and triggers matched the source. |
| Smoke result after rollback | First (documentation-only) switch: local Apache port 18082. Both fixture roles signed in. Executive read the fiscal year 2569 Dashboard and received HTTP 403 for Vault download. Document admin downloaded the restored file and its content matched. |
| Open issues | #214 remains open for reviewer checks, sign-off, and Plesk post-deploy smoke. |

Evidence under `.audit/pr09/apache-r10-1a78392/`: `restore-drill-rerun.log`,
`restore-smoke.log`, and pre-login screenshot `r10-09.png`. Restore times
apply to this local fixture. Keep the database backup and Vault copy local.

Cross-version rollback rehearsal (2026-12-22, same fixture stack and the
restored schema on port 3307). It did not repeat the restore, the ledger
check, or the executive 403 check.

- Revisions: the detached worktree switched from `e14f0c4` (same application
  code as `1a78392599daba3e86866695ff484feccb491394`) to
  `eb193b6c10cc242aca739836af99bed5f88f400d`, then rolled forward to
  `1a78392`. Backend sources, config, routes and migrations are identical
  between the two application revisions. The application difference is the
  permissions-error note in `DashboardPage.vue`.
- Builds: each revision was built with
  `VITE_BASE=/hr_budget/public/app/` and
  `VITE_API_BASE_URL=/hr_budget/public`, emitting entry `index-D_hB8_UB.js`
  (`eb193b6`) and `index-BZlcwtUp.js` (`1a78392`).
  `check-deploy-artifact.mjs --local` passed for both (recorded in the local
  summary, no saved log).
- Smoke after rollback, Chromium through Apache on port 18082, both fixture
  roles passed: the executive Dashboard rendered its total-budget card and a
  scoped summary API request for fiscal year 2569 returned HTTP 200; the
  Vault role's API download returned HTTP 200 with matching bytes. Asset
  status codes were not logged.
- Smoke after rollforward: the first run passed the executive checks, then
  timed out on the Vault role login. The rerun passed both roles. The cause
  was not established. `httpd.log` shows an Apache child exit (status
  3221226356) and restart at 17:40:02, between the two runs.
- Limits: the tracked `public/app` is identical at both revisions, so this
  did not exercise the section 3a Plesk procedure. The smoke did not exercise
  the changed note.
- Evidence: `rollback-eb193b6-build.log`, `rollback-smoke.log`,
  `rollforward-1a78392-build.log`, `rollforward-smoke.log`,
  `rollforward-smoke-rerun.log`, `httpd.log`.

## 4. Post-deploy smoke on Plesk

Run this list on Plesk with an authorized account per role. Use the
full app URL with the trailing `/app/`. The domain root shows a
directory index error by design.

`https://topzlab.com/hr-budget/public/app/`

Do not run smoke with a shared or demo account on production. Create
or borrow one authorized account per role for the smoke window. Remove
temporary accounts after sign-off when the owner asks for removal.

| # | Check | Role | Pass rule |
|---|-------|------|-----------|
| 1 | Open the app URL with trailing `/app/` | Any authorized | SPA shell loads. No blank page. No asset 404. |
| 2 | Sign in with password | Each role once | Returns to the app. Wrong password shows a Thai error and stays on login. |
| 3 | ThaID login button state | Any authorized | Button follows `/api/v1/auth/thaid/status`. When ThaID is off, no button error appears. |
| 4 | Dashboard for the current fiscal year | Executive, finance | Amounts match the pre-deploy record for the same year, organization, and source label. `data_source` and `as_of_date` are visible in the response. |
| 5 | Budget request list in own scope | Requester | Only own-scope rows appear. Foreign organization row returns 403 through the API. |
| 6 | Request create, save draft, submit | Requester | Draft survives reload. Submit returns one ID. Repeat submit of the same draft returns the same ID. |
| 7 | Approve and reject one test request | Approver | Status changes once. History shows approver, time, and prior status. |
| 8 | Disbursement tracking wizard steps | Finance | Steps complete in order. Totals match the wizard record. |
| 9 | Snapshot import dry run | Finance | Dry run shows diff, duplicates, and unmatched rows. Confirm path stays closed until the dry run is reviewed. |
| 10 | Budget Execution with identical filters on screen and Excel | Finance, reporter viewer | Screen total equals Excel total. Negative transfer carries a warning. Text cells open as text in Excel. |
| 11 | Fiscal code report for year 2569 | Reporter viewer | Parent and child counts match section 1, R04. Codes show as text with leading zeros intact. |
| 12 | Menu navigation | Each role | Only permitted menus appear. Each menu lands on the heading and URL its label promises. Keyboard focus reaches every menu item. |
| 13 | Request attachment upload and download | Requester, approver | Upload succeeds in scope. Download by the chain owner succeeds. Download by an unrelated role returns 403. |
| 14 | Vault folder list | Document admin | Folders load. Denied role sees no Vault menu and gets 403 from `/api/v1/vault/*`. |
| 15 | Vault file download | Document admin | File downloads and opens. Checksum matches the pre-deploy record when one exists. |
| 16 | Vault upload into a test folder | Document admin | Upload succeeds. File appears in the folder list. Remove the test file after sign-off if the owner asks. |
| 17 | KPI dashboard | Executive with `kpi.view` | Targets show owner organizations from `kpi_target_organizations`. Scoped manager cannot edit a global target. |
| 18 | Direct API miss | Any authorized | Unknown `/api/*` path returns a JSON 404 envelope. Unknown non-API path returns the SPA shell with HTTP 200. |
| 19 | Hard refresh on a deep link | Any authorized | Vue Router resolves the route. No server 404 page. |
| 20 | Performance spot check | Finance | Dashboard for one fiscal year reaches first visible result inside the 3 second budget from section 1. Record the measured milliseconds. |

Smoke record. Attach one row per check.

| Check # | Role account | SHA on Plesk | Result | Evidence | Reviewer |
|---------|--------------|--------------|--------|----------|----------|
| 1 to 20 | — | — | Not run: no Plesk deploy yet; exception owner: System administrator role, named owner to record at deploy | — | — |

Close the deploy only when rows 1 to 20 pass, or when every Fail or
Not run row has a named owner and a recorded exception. A Fail on rows
1, 2, 4, 13, 14, or 15 blocks close-out. Roll back per section 3.

## Sign-off

| Role | Name | Decision | Date |
|------|------|----------|------|
| Data owner | | Pass, Fail, or exception | |
| Finance reviewer | | Pass, Fail, or exception | |
| System administrator | | Pass, Fail, or exception | |

Sign-off status 2026-12-21: pending. No party has signed at `e14f0c4e397954b6ead695b2c910da8311693bc5`.

P2 items from R09 stay tracked separately. P2 status does not block
P0 sign-off. P0 rows R01 to R05 must pass before any financial report
from this release is used for a decision.
