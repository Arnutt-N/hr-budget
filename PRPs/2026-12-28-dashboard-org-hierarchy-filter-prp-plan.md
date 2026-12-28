# PRP plan ตัวกรองหน่วยงานแบบลำดับชั้น (หน้าภาพรวมงบประมาณ)

28 ธันวาคม 2569 | อ้างอิง [PRD F01 ถึง F07](2026-12-28-dashboard-org-hierarchy-filter-prd.md) | branch ที่แนะนำ: `feat/dashboard-org-hierarchy-filter`

ทำเครื่องหมายเมื่อมีหลักฐานเท่านั้น

## ข้อห้าม

- ห้ามเขียนฐาน `hr_budget` จริงในการทดสอบ ใช้เฉพาะ `hr_budget_test` หรือฐานทดลองที่ลงท้ายด้วย `_test`
- ห้าม build ลง `public/app` ระหว่างพัฒนา ให้ใช้ `npm run build` ปกติ (ออกที่ `frontend/dist`); การ build deploy ทำเฉพาะตอนปล่อยตาม `DEPLOY.md`
- ห้ามใช้ native `<select>`, ห้ามใช้อีโมจิ, ห้ามใช้ขอบสีด้านเดียว
- ห้ามลดหรือข้ามเทสต์เพื่อให้ผ่าน
- ห้าม commit, push, merge หรือลบไฟล์นอกขอบเขตโดยเจ้าของงานไม่ได้สั่ง

## A. Backend (PHP 8.3 — Layered API)

### A1 รองรับ `org_ids` หลายหน่วยงานและการแตกผังลูกหลาน

- [x] `src/Dtos/OrgIdsParser.php` (shared parser) และ `src/Api/Controllers/DashboardController.php`: ปรับ `resolveOrgFilter(array $user)` ให้รองรับ `?org_ids=19,8,49` (comma-separated positive ints, ตัดค่าซ้ำ) ควบคู่กับ `?org_id=19` เดิม (backward-compatible)
  - ค่าผิดรูปแบบ (เช่น `abc`, `0`, `-1`, ค่าว่างระหว่างจุลภาค) ตอบ `422` พร้อมข้อความไทย `รหัสหน่วยงานไม่ถูกต้อง`
  - ตรวจทุก ID ที่ขอเทียบกับ `$reach = $this->resolver->readOrgIds($user)` หากมี ID อยู่นอกสิทธิ์ตอบ `403`
  - แตกหน่วยงานย่อยด้วย `$this->resolver->expandDescendants($requestedIds)` แล้ว intersect กับ `$reach` เมื่อ `$reach !== null`
- [x] `src/Dtos/FiscalOrgQueryDto.php`: เพิ่ม `orgIdsParam` (`?string`) รองรับ `?org_ids=` ควบคู่ `?org_id=`, เพิ่ม validation คืน error 422 เมื่อรูปแบบผิด, เพิ่ม method `orgIds(): ?array`
- [x] `src/Api/Controllers/QuarterlyPlanController.php` (`vsActual`) และ `src/Services/QuarterlyPlanService.php` (`vsActual`): รองรับ `?array $organizationIds = null` (backward-compatible), ตรวจสิทธิ์ทุก ID, แตกหน่วยงานย่อยด้วย `expandDescendants()`, ส่ง `list<int>|null` เข้า `idsFilter()` และ `monthlySeries()`

### A2 ตรวจกันการนับซ้ำและเขียน Unit Tests (TDD)

- [x] เขียนเทสต์: `tests/Unit/Api/DashboardControllerOrgIdsTest.php` (7 tests, 27 assertions ผ่าน) ครอบคลุม
  - `?org_ids=19,8,49` รวมหลายหน่วยงาน
  - `?org_id=19` เดิมยังทำงานเหมือนเดิม
  - `?org_ids=abc`, `?org_ids=19,-1`, `?org_ids=19,,8` ตอบ `422`
  - ขอหน่วยงานนอกสิทธิ์ตอบ `403`
  - แตกหน่วยงานย่อยระดับ 3–4 เมื่อส่งรหัสสำนัก/กอง
  - เลือกกระทรวง/กรม หรือส่งแม่พร้อมลูกแล้วไม่มี double-counting
- [x] ขยาย `tests/Unit/Dtos/QuarterlyPlanDtoTest.php` และ `tests/Unit/Services/QuarterlyPlanServiceTest.php` ทดสอบ `org_ids` ใน `vsActual`

## B. Frontend (Vue 3 + TypeScript + TanStack Query)

### B1 Pure Logic และ Helpers

- [x] สร้าง `frontend/src/lib/orgHierarchyFilter.ts` (pure functions, ไม่ mutate input):
  - `classifyDivisionGroup(org)`: คืน `'central' | 'province'` จาก `province_code !== null || org_type === 'province' || code.startsWith('OPS-JP-')`
  - `buildHierarchyModel(orgs, allowedIds?)`: แยก `ministries`, `departmentsByMinistry`, `divisionsByDepartment` เรียงตาม `sort_order` แล้ว `id`
  - `resolveFilterMode(permissions, orgs)`: คืน `'full' | 'department-locked' | 'single-org'` พร้อมกระทรวง/กรมที่ล็อก
  - `resolveEffectiveOrgIds(selection)`: ลำดับความสำคัญ `divisions > department > ministry > []`
  - `parseOrgFilterQuery(query, model)` และ `serializeOrgFilterQuery(selection)`

### B2 API และ TanStack Query Clients

- [x] `frontend/src/api/dashboard.ts`: `fetchDashboardSummary`, `fetchMonthlyChart`, `fetchExpenseTypes` รับ `orgIds?: number[] | number | null` (ส่ง `org_ids=19,8,49` เมื่อมีหลายค่า หรือ `org_id=19` เมื่อมีค่าเดียว เพื่อความเข้ากันได้)
- [x] `frontend/src/api/disbursementKpi.ts`: `fetchDisbursementKpi` รับ `orgIds?: number[] | number | null`
- [x] `frontend/src/api/budgetDocuments.ts`: `fetchQuarterlyVsActual` รับ `orgIds?: number[] | number | null`
- [x] `frontend/src/queries/useDashboard.ts`, `frontend/src/queries/useDisbursementKpi.ts`, `frontend/src/queries/useBudgetDocuments.ts`: รองรับ `Ref<OrgIdsInput>` ใน `queryKey` โดย serialize แบบเรียงลำดับเพื่อให้ cache hit เสถียร

### B3 Shared Component

- [x] สร้าง `frontend/src/components/OrgHierarchyFilter.vue` ตามต้นแบบ `research/dashboard-org-filter-preview.html`:
  - 3 custom combobox/listbox (`กระทรวง`, `กรม`, `สำนัก/กอง`), ห้ามใช้ native `<select>`, รองรับ ARIA (`role="combobox"`, `aria-haspopup="listbox"`, `aria-expanded`, `aria-multiselectable="true"`) และคีย์บอร์ด (`ArrowUp`, `ArrowDown`, `Enter`, `Space`, `Escape`)
  - ช่องค้นหาชื่อเต็ม ชื่อย่อ และรหัส พร้อมปุ่มล้างคำค้นหา (ซ่อนเมื่อช่องว่าง)
  - แท็บ `ทั้งหมด` / `ส่วนกลาง` / `ยุติธรรมจังหวัด` พร้อมตัวนับสดตามผลค้นหา
  - เช็กบ็อกซ์ขนาดมินิมอลสีฟ้าธีมหลักอย่างเดียว (ตัดวงกลม 8 สีออกตามข้อสรุป 28 ธ.ค. 2569) + ป้ายจำนวนบนปุ่ม trigger + แถว Chip โทนฟ้าลบทีละรายการ + Breadcrumb + ปุ่มล้างตัวกรอง
  - ปุ่ม "เลือกทั้งหมดที่แสดง" และ "ล้างที่เลือก"
  - รองรับโหมด RBAC (`full`, `department-locked`, `single-org`)
  - Mobile-first CSS และใช้ design tokens ของโปรเจกต์

### B4 เชื่อมต่อหน้า Dashboard Overview

- [x] `frontend/src/pages/DashboardPage.vue`:
  - ย้ายตัวกรองออกจาก `PageHeader` มาวาง `<OrgHierarchyFilter />` เต็มความกว้างใต้ `PageHeader`
  - ซิงก์สถานะกับ URL Query String ผ่าน `useRoute()` / `useRouter().replace()`
  - ส่ง `effectiveOrgIds` เข้าทุก query (`useDashboardSummary`, `useMonthlyChart`, `useQuarterlyVsActual`)
  - ส่ง `:org-ids="effectiveOrgIds"` เข้า `DisbursementKpiSection.vue` และ `BudgetExpenseTypeSection.vue`
  - อัปเดต `isPartial` ของ `DisbursementKpiSection` ให้เป็นจริงเมื่อมีการกรองบางหน่วยงานหรือ `!canPickOrg`
- [x] `frontend/src/components/DisbursementKpiSection.vue` และ `frontend/src/components/BudgetExpenseTypeSection.vue`: ปรับ prop ให้รับ `orgIds?: number[]` (คง `orgId?: number | null` แบบ backward-compatible หากยังมีผู้เรียกอื่น)

## C. เทสต์ (Unit + Component + E2E)

- [x] `frontend/src/lib/__tests__/orgHierarchyFilter.spec.ts`: ทดสอบ cascade, group classification, color stability, RBAC modes, URL parse/serialize, และกรณี query params ผิดรูป
- [x] `frontend/src/components/__tests__/OrgHierarchyFilter.spec.ts`: ทดสอบการนำทางด้วยคีย์บอร์ด, ค้นหาด้วยชื่อ/ชื่อย่อ/รหัส, แท็บกลุ่ม, select-visible/clear, การลบ chip, และโหมดล็อกสิทธิ์
- [x] อัปเดต `frontend/src/pages/__tests__/DashboardPage.spec.ts`: ทดสอบการส่ง `org_ids` เข้าทุก query และการซิงก์ URL
- [x] เพิ่ม `tests/e2e/dashboard-org-filter.spec.ts`:
  - Super Admin เลือก กระทรวง -> กรม -> หลายสำนัก/กอง
  - ค้นหาด้วยชื่อย่อและแท็บ ส่วนกลาง / ยุติธรรมจังหวัด
  - รีเฟรชหน้าแล้วค่าตัวกรองคงอยู่จาก URL
  - กด `×` ลบ chip ทีละรายการ และกดล้างตัวกรอง
  - ตรวจหน้าจอมือถือ 390px ไม่มี horizontal overflow

## D. การตรวจสอบ (Verification Gate)

- [x] Backend (รากของ repo): PHPStan `[OK] No errors` + PHPUnit Unit suite 1,423 ผ่านรอบแรกและ `DashboardControllerOrgIdsTest` ผ่าน 7/7 (27 assertions) หลังแก้ helper `viewerFor()` (รวม 1,430/1,430)
- [x] Frontend (`frontend/`): `npm run verify` ผ่านทั้งหมด (`typecheck` exit 0, Vitest 74 ไฟล์ / 479 เทสต์ ผ่าน, `vite build` สำเร็จ) และหลังแก้ `@click.stop` บน popover รัน `OrgHierarchyFilter.spec.ts` ซ้ำผ่าน 4/4 เทสต์
- [x] E2E: รัน Playwright `tests/e2e/dashboard-org-filter.spec.ts` และ `tests/e2e/dashboard.spec.ts` กับสำเนาฐานชั่วคราว `hr_budget_e2e_orgfilter_test` (ลบทิ้งแล้วหลังจบงาน) ผ่านครบ (exit 0; 2 passed + 1 flaky ผ่าน retry #1)
  - พบและแก้ bug จริง: กดปุ่ม `×` ล้างคำค้นหาแล้วปุ่มถูกถอดออกจาก DOM ก่อน event `click` จะ bubble ถึง `document` ทำให้ popover ปิดตัวเอง (แก้ด้วย `@click.stop` บนแผง popover ทั้ง 3 ช่อง)
  - ข้อสังเกต: `hr_budget_test` ในเครื่องยังเป็น schema เก่า (ขาด `budget_monthly_snapshots.holder_organization_id` และตาราง `report_settings`) จึงใช้สำเนาชั่วคราวจาก `hr_budget` แทน
- [x] Visual & UX Gate: แคปภาพหน้าจอจริงที่ 1440px (`research/e2e-dashboard-1440.png`) และ 390px (`research/e2e-dashboard-390.png`) ตรวจแล้วไม่พบ emoji, ไม่มี native `<select>` ใน `OrgHierarchyFilter.vue`, และไม่มี horizontal overflow บน 390px

## E. หมายเหตุการส่งมอบและงานต่อยอด

- ไม่ต้องมี SQL migration ใหม่
- เฟส 2 (แยก PR): นำ `<OrgHierarchyFilter />` ไปใช้งานใน `BudgetExecutionPage.vue`, `PlanVsActualPage.vue`, และ `AnalyticsPage.vue`
- Build deploy ลง `public/app` ทำเฉพาะเมื่อเจ้าของงานสั่งปล่อยตามขั้นตอนใน `DEPLOY.md`
