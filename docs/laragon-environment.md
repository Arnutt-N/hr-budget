# Laragon environment (Laragon remediation PR 01 / A10)

Measured on the developer machine on 2026-12-18. Re-check a row before relying on it.

| Tool | Version | Where |
| --- | --- | --- |
| PHP | 8.3.37, ZTS, 64-bit | `C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe` — `php -m` includes `bcmath`, `mbstring`, `pdo_mysql` |
| Composer | 2.9.4 | `C:\laragon\bin\composer\composer.phar` |
| MySQL | 8.4.3 | `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\`; Laragon instance on 127.0.0.1:3306 |
| Node / npm | v24.15.0 / 12.0.1 | PATH |
| Chrome | 159.0.8154.59 | `C:\Program Files\Google\Chrome\Application\chrome.exe` |
| Playwright Chromium | revision 1200 | bundled with the root `@playwright/test` |

The `php` on PATH is a WinGet PHP 8.3.37 without `mbstring`; run PHPUnit, PHPStan and the
migration scripts with the Laragon `php.exe` above, or the suite fails on a missing extension.

## Isolated MySQL (127.0.0.1:3307)

`scripts/mysql-iso.ps1` runs a disposable MySQL 8.4.3 that never reads the app `.env` or
Laragon's shared 3306. It uses `--no-defaults`, an empty root password, a temp datadir
(`%TEMP%\hr-budget-mysql-iso` by default) and refuses any database name that does not match
`hr_budget_[a-z0-9_]+`. Every write action prints `SELECT @@port, @@datadir, DATABASE()` and
throws unless the target is the isolated instance.

```powershell
powershell -NoProfile -File scripts\mysql-iso.ps1 -Action start
powershell -NoProfile -File scripts\mysql-iso.ps1 -Action create-db   # hr_budget_laragon_test
powershell -NoProfile -File scripts\mysql-iso.ps1 -Action migrate
powershell -NoProfile -File scripts\mysql-iso.ps1 -Action contract
powershell -NoProfile -File scripts\mysql-iso.ps1 -Action stop
```

`create-db` drops and recreates `-Database` (default `hr_budget_laragon_test`) and imports
`database/hr_budget_only.sql`. The snapshot carries no `CREATE DATABASE` / `USE` lines (a guard
test in `tests/Unit/Scripts/SnapshotDumpTest.php` fails if one comes back), and the script
refuses to import a dump that embeds one.

## Serial runs (worker = 1)

Run one heavy suite at a time: PHPUnit, Vitest, Vite and Chromium time out when they compete for
memory on this machine.

- Vitest: `node_modules/.bin/vitest run --maxWorkers=1` (from `frontend/`).
- Playwright: `--workers=1`.

Measured on 2026-12-18 with Laragon MySQL on 3306:

- `phpunit --testsuite Unit` (Laragon PHP 8.3.37): OK (1198 tests, 3869 assertions), 2m32s.
- `vitest run --maxWorkers=1`: 58 files, 291 tests passed, 186s, no worker timeout.
- `php scripts/check_migration_contract.php` on 3307 (`mysql-iso.ps1 -Action contract`): "Migration contract holds."
- `phpstan analyse`: No errors.
