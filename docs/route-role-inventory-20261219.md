# Route and role inventory — Laragon remediation PR 08 (A06, A09, A10)

Static inventory taken from `main` at `36b3e57` on 2026-12-19. It is the input for the
live role sweep (browser, one worker) that PR 08 still requires; it does not replace that
sweep. Sources: `frontend/src/router/index.ts`, `frontend/src/layouts/AppLayout.vue`,
`routes/web.php`.

## 1. SPA pages and their guard

The router guard (`router/index.ts` before each): `requiresAuth` → redirect to login when
not authenticated; `requiresAdmin` → dashboard unless `role === 'admin'`; `permission` →
caller must hold that permission (admin bypasses). The API repeats the check server-side
for the pages below that list a permission.

| Group | Path | Guard | API |
| --- | --- | --- | --- |
| เข้าระบบและหน้าแรก | `/login` | public | `/auth/login`, `/auth/logout`, `/auth/me` |
| | `/dashboard` | requiresAuth | `/dashboard/*` (service enforcement) |
| | `/notifications` | requiresAuth | `/notifications/*` (self only) |
| คำขอและเบิกจ่าย | `/requests`, `/requests/create`, `/requests/:id`, `/requests/:id/edit` | requiresAuth | `/api/v1/requests/*` (owner / approval chain) |
| | `/disbursements`, `/disbursements/wizard` | requiresAuth | `/api/v1/disbursements/*` (`disbursement.view` / `disbursement.record`) |
| รายงานและแผน | `/budget-execution` | requiresAuth | `/api/v1/budget-execution/*` (service org scope) |
| | `/analytics` | requiresAuth | `/api/v1/analytics/*` (service org scope) |
| | `/fiscal-code-reports` | permission `report.view` | `/api/v1/reports/fiscal-codes/*` (`report.view` on all 5 actions — PR #203) |
| | `/plan-vs-actual` | permission `report.view` | `/api/v1/plan-vs-actual/*` (service org scope) |
| | `/quarterly-plans` | permission `report.view` | `/api/v1/quarterly-plans/*` |
| | `/commitments` | permission `report.view` | `/api/v1/commitments/*` |
| | `/mtef` | permission `report.view` | `/api/v1/mtef/*` |
| | `/kpi` | permission `kpi.view` | `/api/v1/kpi/*` |
| | `/kpi/manage` | permission `kpi.manage` | `/api/v1/kpi/*` manage actions |
| ข้อมูลหลักและสิทธิ์ (admin) | `/fiscal-years`, `/organizations`, `/categories`, `/divisions`, `/plans`, `/target-types`, `/targets`, `/positions`, `/allowance-types`, `/salary-scales`, `/salary-raise-rounds`, `/personnel-budget-policies`, `/vacancy-recruitment`, `/personnel-allowances`, `/personnel-assignments`, `/compute-budget` | requiresAdmin | matching `/api/v1/*` controllers |
| | `/users`, `/users/:id/access-grants` | permission `user.manage` | `/api/v1/users/*`, `/api/v1/access-grants/*` |
| | `/roles` | permission `role.manage` | `/api/v1/roles/*` |
| | `/vault` | requiresAuth + `vaultCapabilities.read` | `/api/v1/vault/*` (`vault.view` / `vault.manage`) |
| อื่น ๆ | `/:pathMatch(.*)*` | requiresAuth | catch-all → 404 SPA |

Counts at `36b3e57` (unchanged at `2d264e6`): 41 `path` entries in `router/index.ts` (including the empty redirect and the
catch-all), 16 `requiresAdmin` pages, 10 `permission` metas; 43 controllers, 205 route
statements in `routes/web.php` (many paths appear as GET+PUT+DELETE on the same URL).

## 2. Sidebar links and their gates (`AppLayout.vue`)

`report.view` gated: plan-vs-actual, quarterly-plans, commitments, mtef, fiscal-code-reports.
`kpi.view` gated: kpi. `kpi.manage` gated: kpi/manage (inside the KPI area).
`vaultCapabilities.read` gated: vault. `user.manage` / `role.manage` / admin: the admin
block. All other links render for any authenticated user (`canViewAdmin` block is the only
role-dependent block).

## 3. What the live sweep (PR 08) must still cover

Per the remediation plan PR 08 table, for at least these roles — admin (super admin), a
role with `report.view` but a narrow org grant, a role without `report.view`, a role with
`vault.view` only, and a plain viewer:

1. Login, logout (confirm dialog), expired session redirect, ThaID status flash.
2. Every sidebar link reachable by that role resolves to its page and heading; links the
   role lacks are hidden and direct URL entry redirects to dashboard.
3. Direct link and refresh work on `:id` routes (request detail/edit, position, etc.) with
   fixture data.
4. MTEF: during load (slow API), after load, and when the API fails (error state, no blank
   screen).
5. API responses for a denied page are 403 (not 200 with empty data) — spot-check the five
   fiscal-code actions and the `report.view` pages.
6. Keyboard and small viewport (375) reach the same actions as mouse.

A role sweep ran on 2026-12-20 at `2d264e60af9dfc9b9396ad0b6855cc37820bbfb1` against a separate Vite and PHP stack, not Apache: 398 checks, 379 pass, 13 fail, 2 skip, 4 note. The run records results at `.audit/sweep/out/summary-all.json` and in `docs/release-acceptance-r01-r10.md`. The 13 failures are the fiscal-year race on the MTEF page in 3 roles, the API `report.view` check in 7 rows across 4 report controllers, `RequestEditPage` with a request outside the caller's reach in 2 rows, and a closed mobile drawer that keeps focus in 1 row. A separate probe on the same stack found the first-request year pattern on 8 of 10 pages, recorded at `.audit/sweep/year-probe-summary.txt`. The sweep does not replace a matrix walk on the test database.
