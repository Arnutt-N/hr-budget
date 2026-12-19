# HR Budget Project

โปรเจค HR Budget - ระบบจัดการงบประมาณทรัพยากรบุคคล

ระบบจัดการงบประมาณสำหรับกองทรัพยากรบุคคล: Backend เป็น PHP 8.3 custom MVC
เปิดเฉพาะ JSON API (`/api/v1/*`) และ Frontend เป็น Vue 3 SPA
(PrimeVue + TanStack Query, JWT-cookie auth) ที่อยู่ใต้ `frontend/` เสิร์ฟผ่าน
bundle ที่ track ใน `public/app/`

## 📁 โครงสร้างโปรเจค

```
hr_budget/
├── frontend/            # Vue 3 SPA (Vite, PrimeVue, TanStack Query)
├── public/app/          # SPA bundle ที่ build ไว้สำหรับ production (tracked)
├── src/                 # PHP backend: Api/Controllers -> Services -> Repositories + Dtos
├── routes/              # routes/web.php (API ทั้งหมด)
├── config/              # config ของแอป (อ่านค่าจาก .env)
├── database/
│   ├── migrations/      # SQL migrations แบบ numbered + manifest (ถึง 119, 111 gated)
│   └── hr_budget_only.sql  # snapshot สำหรับ import บนเครื่องใหม่/CI
├── python/              # ETL scripts (stdlib อย่างเดียว) + unittest
├── scripts/             # migration runners และ checkers
├── tests/               # PHPUnit (Unit/UnitCI/Integration) และ Playwright e2e
├── docs/                # เอกสารโปรเจค
├── PRPs/                # แผนงานก่อนลงมือทำ (Pre-work Plans)
├── project-log-md/      # บันทึกการทำงาน (git-ignored)
├── archives/            # ไฟล์เก่าที่ไม่ใช้งานแล้ว (git-ignored)
└── examples/            # ตัวอย่างอ้างอิง (ไฟล์สแกนรายงานจริงไม่ track ใน Git)
```

## 🏗️ สถาปัตยกรรม (Architecture)

ตั้งแต่ Phase 6 cutover (2026-06-15) ระบบมี frontend เดียว:

- **Frontend** = Vue 3 SPA ใน `frontend/`
  - dev: `cd frontend && npm run dev` (Vite dev server ที่ `:5174`)
  - build (CI/default): `cd frontend && npm run build` → `frontend/dist` (base `/`)
  - build (deploy): PowerShell ตั้ง `VITE_BASE=/hr-budget/public/app/` และ
    `VITE_API_BASE_URL=/hr-budget/public` แล้ว `npm run build` → `public/app/`
    (tracked, เสิร์ฟโดย PHP) ห้าม rebuild บนเซิร์ฟเวอร์ production
- **Backend** = PHP 8.3 custom MVC เปิดเฉพาะ **`/api/v1/*`** (JSON API) + เสิร์ฟ SPA shell
  (`public/app/index.html`) ผ่าน catch-all ใน `Router::notFound()` สำหรับทุก path ที่ไม่ใช่ API
- **Legacy web remnant** ที่เหลือ: alias ThaID login (`/thaid/login`) — SPA มีการเข้าสู่ระบบ
  ด้วย ThaID ครบแล้ว (ปุ่มเข้าสู่ระบบ + แจ้งเตือน error) เหลือ alias ไว้เป็น 302 convenience
  สำหรับลิงก์ภายนอก รายงานการเบิกจ่ายและ document vault แบบเว็บเดิมถูกปลดระวางแล้ว
  (SPA มี parity ครบ) กู้คืนได้จาก git tag `pre-budgets-retire` / `pre-files-retire`
- **Authorization** = RBAC ผ่าน `user_access_grants` (role + scope) โมดูลหลัก:
  budget requests + approval chain, disbursements/trackings + snapshots,
  KPI (multi-owner targets), quarterly plans, commitments, MTEF, strategic links,
  fiscal-code reports, document vault และ master-data CRUD
- **Fiscal year** ใช้ปี พ.ศ. (ตุลาคม–กันยายน) แหล่งข้อมูลรายงานสลับระหว่าง
  snapshots แบบสะสม (YTD) กับ trackings ตามปี/scope อัตโนมัติ
- **ช่องวันที่ใน UI** ใช้ `ThaiDateInput` (`frontend/src/components/ThaiDateInput.vue`)
  กรอก `dd/mm/พ.ศ.` หรือเลือกจากปฏิทิน popup ค่า v-model เป็น ISO `YYYY-MM-DD` (ค.ศ.)
  ที่ส่งให้ API ตรง ๆ ห้ามใช้ native `type="date"` หรือ PrimeVue DatePicker
  (มี guard test ใน `dateDisplay.guard.spec.ts`)
- **รายงานรหัสงบประมาณ** (`/fiscal-code-reports`): 5 endpoint ใต้ `/api/v1/reports/fiscal-codes/*`
  ต้องมีสิทธิ์ `report.view` (admin ผ่านเสมอ; ไม่มีสิทธิ์ได้ 403) และยอด `allocated_pba` / `net_budget`
  ของ `by-expense-category` กรองตามหน่วยงานของผู้ใช้ผ่าน `AccessScopeResolver` โดยยึด
  `COALESCE(division_id, department_id, ministry_id)` (ระดับกองก่อน) — รายละเอียดและการยืนยันของ
  เจ้าของข้อมูลอยู่ใน `docs/fiscal-report-agency-scope.md`
- **การนำเข้า snapshot** (`POST /api/v1/budget-snapshots/import`): dry run คืน `inserted`/`updated`
  ที่คาดการณ์และ `diff` (new/changed/unchanged/unmatched) ผ่าน `previewBatch()` เป็นทางเดียว
  ก่อนยืนยัน; การยืนยันเขียนเฉพาะแถวที่ใหม่หรือเปลี่ยน
- **Excel export** ของ Budget Execution และ Plan vs Actual เริ่มด้วยบรรทัด `แหล่งข้อมูล: ...`
  (snapshot/tracking + วันที่) ที่ A1 เป็น explicit string (`src/Helpers/ExportProvenance.php`)

## 🚀 เริ่มต้นใช้งาน

ต้องการ PHP 8.3+, Composer, Node 20+ และ MySQL/MariaDB

```powershell
# 1. ติดตั้ง dependencies
composer install
cd frontend; npm ci; cd ..

# 2. ตั้งค่า environment (root ของโปรเจค)
Copy-Item .env.example .env   # แล้วใส่ DB_* และ JWT_SECRET (>= 32 bytes)

# 3. สร้าง database แล้ว import snapshot (สำหรับเครื่องใหม่)
#    snapshot ไม่มี CREATE DATABASE / USE ในไฟล์ — import ลงฐานที่ระบุชื่อเท่านั้น
mysql -e "CREATE DATABASE hr_budget CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql hr_budget < database/hr_budget_only.sql

# 4. รัน migrations ผ่าน manifest runner (หลัง composer install)
$env:CONFIRM='yes'; php scripts/apply_migrations.php

# 5. รัน dev servers
#    Backend ใต้ Laragon: http://hr_budget.test/hr_budget/public/
#    SPA dev (proxy API ไป backend): จาก frontend/
$env:VITE_API_URL='http://hr_budget.test/hr_budget/public'; npm run dev
```

## ✅ การตรวจสอบก่อนส่งงาน (Verification)

GitHub Actions ถูกปิดไว้ (`disabled_manually`) การ gate จริงรันในเครื่อง:

```powershell
composer verify                    # PHPStan + PHPUnit Unit (root)
cd frontend; npm run verify        # vue-tsc + Vitest + build (frontend/)
cd ..; python -m unittest discover -s python -p "test_etl_*.py"

# migration-only diff: ต้องผ่าน contract gate บน disposable schema
$env:MYSQL_BIN='C:\path\to\mysql.exe'; php scripts/check_migration_contract.php

# ตรวจ SPA bundle สำหรับ deploy ก่อน push
node scripts/check-deploy-artifact.mjs --git <full-sha>
```

pre-push hook ที่ track ใน `.githooks/pre-push` จะรันชุดเดียวกันนี้
(เปิดใช้ด้วย `git config core.hooksPath .githooks`) และบล็อก push ตรงเข้า `main`

- **PHP ที่ต้องใช้**: Laragon PHP 8.3.37 (`C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe`)
  — `php` บน PATH (WinGet) ไม่มี `mbstring`; เครื่องมือ/รุ่นที่วัดไว้ใน `docs/laragon-environment.md`
- **รันทีละชุด (worker = 1)**: `vitest run --maxWorkers=1`, Playwright `--workers=1` —
  เครื่อง RAM จำกัด การรันพร้อมกันทำให้ worker timeout
- **MySQL แยกสำหรับทดสอบ**: `powershell -NoProfile -File scripts\mysql-iso.ps1 -Action start|create-db|migrate|contract|stop`
  (127.0.0.1:3307, `--no-defaults`, datadir ใน `%TEMP%`) — ไม่แตะ 3306 และไม่แตะ `.env`

## 📚 เอกสารสำคัญ

- `AGENTS.md` — guidance รวมสำหรับ coding agent ทุกตัว
- `DEPLOY.md` — ลำดับ deploy บน Plesk
- `docs/release-acceptance-r01-r10.md` — acceptance pack R01–R10, rollback, sign-off
- `docs/fiscal-report-agency-scope.md` — ขอบเขตสิทธิ์รายงานรหัสงบประมาณ + คำยืนยันของเจ้าของ
- `docs/laragon-environment.md` — เครื่องมือ/รุ่น, MySQL แยก, ผลรัน `worker=1`
- `docs/route-role-inventory-20261219.md` — route/role inventory สำหรับ PR 08
- `PRPs/2026-12-19-prp-status.md` — สถานะแผน PRP ล่าสุด

## 📦 Deploy

ดู `DEPLOY.md` สำหรับลำดับบน Plesk (production ที่ `topzlab.com/hr-budget`):
บันทึก live SHA → pull → `composer install` → apply migrations ภายใน
maintenance window เดียวกัน แล้ว smoke ที่
`https://topzlab.com/hr-budget/public/app/` ห้าม rebuild SPA บนเซิร์ฟเวอร์

## 📝 License

โปรเจคภายในของหน่วยงาน ไม่มี license สาธารณะ
