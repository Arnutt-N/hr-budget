# PRP plan ผังหน่วยงาน (PR #238)

24 ธันวาคม 2569 | อ้างอิง [PRD O01 ถึง O05](2026-12-24-organization-tree-prd.md) | branch `fix/organizations-ministry-department-scope` ต่อจาก `a83390e`

ทำเครื่องหมายเมื่อมีหลักฐานเท่านั้น

## ข้อห้าม

- ห้ามเขียนฐาน `hr_budget` และ `hr_budget_test` ใช้เฉพาะ `hr_budget_org121_scratch_test` บน 127.0.0.1:3306
- ห้าม commit, push, merge, สลับ branch หรือ `git stash`/`git checkout --` ไฟล์ที่แก้ค้างอยู่ งานใน A ยังไม่ได้ commit
- ห้ามอ่าน `.env` และห้ามพิมพ์ค่าลับ
- ห้าม build ลง `public/app` ผู้ตรวจจะ build เองในขั้น E เครื่องนี้มี `frontend/.env.production.local` ทำให้ `npm run build` และ `npm run verify` เขียนทับไฟล์ที่ track อยู่ ถ้าต้องลอง build ให้ตั้ง `VITE_BASE=/`
- ห้ามลดหรือข้ามเทสต์เพื่อให้ผ่าน

## A. Backend และ migration (เสร็จแล้ว ห้ามเขียนใหม่)

- [x] `src/Services/OrganizationHierarchy.php` กฎการวางตำแหน่ง, `OrganizationRuleException.php` ข้อความไทยสำหรับผู้ใช้
- [x] `OrganizationService` ตรวจกฎตอน create/update และกันลบ, `OrganizationRepository::isReferenced()`, DTO รับ `sort_order` และบังคับ `org_type` ตอนสร้าง, Controller ตอบ 422/409
- [x] `121_flatten_provincial_offices.sql` พร้อม rollback และบรรทัดใน `migrations.manifest`
- [x] `tests/Unit/Services/OrganizationHierarchyTest.php`; PHPUnit filter `Organization` 82 tests ผ่าน, PHPStan 0 errors
- [x] ซ้อมบนฐานทดลอง: forward, รันซ้ำ, rollback 121 แล้ว 120, forward อีกรอบ ได้ผลเท่ากับรอบแรก
- [x] ยิง HTTP จริงบนฐานทดลอง: กองใต้กระทรวง 422, สร้างกองและสาขาได้, ลบกองที่มีลูกหรือมียอด 409, ลบแถวที่ไม่มีใครใช้ 204

ถ้าพบข้อผิดพลาดใน A ให้แก้ด้วยเทสต์ที่ล้มก่อน แล้วระบุในรายงาน

## B. Frontend

### B1 ส่วนกลาง

- [x] `frontend/src/types/organization.ts` เพิ่ม `sort_order?: number` ใน Create และ Update และให้ `org_type` ใน Create เป็นค่าบังคับ
- [x] `frontend/src/lib/organizationTree.ts` ฟังก์ชันล้วน ไม่แก้ข้อมูลที่รับมา:
  - `ORG_TYPE_LABELS`: กระทรวง, กรม, กอง/สำนัก, `province` = สำนักงานจังหวัด, `section` = กลุ่มงาน, `office` = สาขา
  - `isActiveOrganization(org)` ย้ายเงื่อนไขมาจาก `filterActiveOrganizations` แล้วให้ฟังก์ชันเดิมเรียกใช้
  - `canHaveSubUnits(org)` จริงเมื่อเป็น `division`/`province`/`section`/`office` และ `level < 4`
  - `buildUnitTree(rows, departmentId, { search, includeInactive })` คืน node ของ PrimeVue TreeTable (`key`, `data`, `children`) แถวที่ตรงคำค้นคงลูกไว้ และแถวแม่คงอยู่ถ้ามีลูกที่ตรง แถวที่ปิดซ่อนไว้เว้นแต่ `includeInactive` หรือมีลูกที่ยังแสดง เรียงตาม `sort_order` แล้ว `id`
  - `departmentOptions(rows)` จัดกลุ่มกรมตามกระทรวงสำหรับ Select แบบ option group
  - `siblingOrderUpdates(siblings, id, direction)` ย้ายตรรกะสลับลำดับจาก `moveOrder` เดิม รวมกรณีเลขเท่ากันและไม่ให้ติดลบ
- [x] `frontend/src/queries/useOrganizations.ts` เพิ่ม `useAllOrganizations()` (key `['organizations', 'all']`, ใช้ `fetchAllPages`, รวมแถวที่ปิด) และแก้ comment ของ `UNIT_MENU_ORG_TYPES` ที่ยังพูดถึง `divisions`

### B2 เมนูหน่วยงาน `OrganizationListPage.vue`

- [x] เพิ่มคอลัมน์ "สังกัด" แสดงชื่อกระทรวงของกรม
- [x] `org_type` บังคับ เมื่อเป็นกรมแสดงช่อง "กระทรวง" (`#org-parent`) และบังคับ ข้อความ "กรุณาเลือกกระทรวง" ตัวเลือกคือกระทรวงที่เปิดอยู่ บวกกระทรวงปัจจุบันของแถวที่แก้
- [x] ฟอร์มใหม่ตั้งต้นเป็นกรม และเลือกกระทรวงให้เมื่อมีกระทรวงที่เปิดอยู่แห่งเดียว ส่ง `parent_id: null` เมื่อเป็นกระทรวง

### B3 เมนูกอง/สำนัก `DivisionListPage.vue`

- [x] เขียนหน้าใหม่บน `useAllOrganizations` กับ mutation ของ organizations แยกฟอร์มเป็น `frontend/src/components/UnitFormDialog.vue`
- [x] แถบเครื่องมือ: Select กรมแบบจัดกลุ่มตามกระทรวง (ตั้งต้นเป็นกรมแรกที่เปิดอยู่), ช่องค้นหา, ตัวเลือก "แสดงที่ปิดใช้งาน"
- [x] TreeTable มี paginator 25 แถว คอลัมน์: ชื่อ (expander, ชื่อย่อในวงเล็บ), รหัส, ประเภท, ลำดับพร้อมปุ่มเลื่อน, สถานะด้วย ToggleSwitch, จัดการ เมื่อค้นหาให้กางผลลัพธ์อัตโนมัติและปิดปุ่มเลื่อนลำดับ
- [x] ปุ่ม "เพิ่มกอง/สำนัก" ใช้กรมที่เลือกเป็นต้นสังกัด ประเภทเลือกได้ `division`/`province` ปุ่ม "เพิ่มหน่วยย่อย" ในแถวใช้แถวนั้นเป็นต้นสังกัด ประเภท `section`/`office` (ตั้งต้น `office` เมื่อแม่เป็นจังหวัด) และไม่แสดงเมื่อ `canHaveSubUnits` เป็นเท็จ
- [x] ฟอร์ม: `#unit-code` (ไม่เกิน 50), `#unit-name` (ไม่เกิน 255), `#unit-abbr`, `#unit-parent`, `#unit-type`, `#unit-sort-order` (ตั้งต้นค่าสูงสุดของพี่น้อง + 1) และช่องใช้งานเมื่อแก้ไข ตัวเลือกต้นสังกัดของกองคือกรม ของหน่วยย่อยคือหน่วยงานในกรมเดียวกันที่ `canHaveSubUnits` และไม่ใช่ตัวเอง
- [x] ข้อความเดิมคงไว้: "เพิ่มกอง/สำนักสำเร็จ", "แก้ไขกอง/สำนักสำเร็จ", "ลบกอง/สำนักสำเร็จ" ข้อผิดพลาด 422/409 จาก API แสดงผ่าน `useNotify`
- [x] ลบ `frontend/src/api/divisions.ts`, `queries/useDivisions.ts`, `types/division.ts` เมื่อไม่มีใครอ้าง คง route `/divisions` และ backend `/api/v1/divisions` ไว้

ใช้รูปแบบเดิมของ repo: `PageHeader`, `FormField`, `RowActions` (slot `before`), `useDeleteAction`, `useNotify`, vee-validate + zod ดูตัวอย่าง TreeTable ที่ `PlanVsActualPage.vue` และแถบตัวกรองที่ `PositionListPage.vue` ทุก control ต้องมี label หรือ `aria-label`

### B4 ปิดแล้วหน่วยย่อยปิดตาม (PRD O06 เจ้าของสั่งเพิ่มหลังเขียนแผน จึงแก้ backend ได้เฉพาะเรื่องนี้)

- [x] `OrganizationService::update`: เมื่อ `division`/`province`/`section`/`office` เปลี่ยนจากเปิดเป็นปิด ให้ปิดลูกหลานทุกระดับใน transaction เดียว เปิดกลับไม่เปิดลูก บันทึกซ้ำแถวที่ปิดอยู่ไม่แตะลูก กระทรวงและกรมไม่ปิดตาม (เจ้าของยังไม่ตัดสิน) เทสต์ที่ `tests/Unit/Services/OrganizationCloseCascadeTest.php`
- [x] หน้ากอง/สำนักแจ้งว่าปิดหน่วยย่อยด้วยแล้ว ทั้งจากปุ่มสถานะและจากฟอร์มแก้ไข และ e2e ตรวจว่าปิดกองแล้วหน่วยย่อยปิดตาม

- [x] กล่องยืนยันก่อนปิด (`composables/useCloseUnitConfirm.ts`) ใช้ทั้งสวิตช์ในตารางและฟอร์มแก้ไข บอกจำนวนหน่วยย่อยที่เปิดอยู่ ยกเลิกแล้วสวิตช์ยังเปิด (เจ้าของระบบสั่งเพิ่ม 24 ธันวาคม 2569)

## C. เทสต์และเอกสาร

- [x] เขียนเทสต์ก่อนโค้ด: `lib/__tests__/organizationTree.spec.ts` ครอบทุกฟังก์ชันรวมกรณีแม่ปิดลูกเปิดและเลขลำดับเท่ากัน, ปรับ `OrganizationListPage.spec.ts`, เขียน `DivisionListPage.spec.ts` ใหม่ (เพิ่มกอง, เพิ่มหน่วยย่อย, แก้ไข, เปิด/ปิด, เลื่อนลำดับ, ไม่มีปุ่มเพิ่มที่ level 4) และเทสต์ฟอร์ม
- [x] `tests/Unit/Repositories/ProvincialOfficeMigrationTest.php` ตามแบบ `OrganizationTypeMigrationTest.php`: 121 ปิดแถวภาคแต่ไม่ลบ ไม่แตะ `budget_line_items`, rollback คืนครบและแก้ ledger, manifest เรียง 121 ต่อจาก 120
- [x] `tests/e2e/admin-organizations.spec.ts` เลือกกระทรวงตอนสร้างกรม และ `tests/e2e/admin-divisions.spec.ts` เพิ่มกอง ค้นหา เพิ่มหน่วยย่อย แก้ไข ลบกองที่มีลูกไม่ได้ แล้วลบลูกก่อนลบแม่ แต่ละไฟล์ต้องเก็บกวาดแถวของตัวเอง
- [x] `AGENTS.md` ส่วน Migration gotchas: ช่วงเลขและจำนวนใน manifest, `organizations` เป็นผังเดียวตาม PRD, `divisions` เลิกใช้จากหน้าจอ แก้ประโยคที่ขัดกันใน `DEPLOY.md` และ `docs/release-acceptance-r01-r10.md` เฉพาะจุดที่ระบุท้าย manifest ปัจจุบัน ห้ามแก้บันทึกผลที่วัดในอดีต

## D. ตรวจสอบ

- [x] ที่ราก: `<php> vendor/bin/phpunit --no-coverage --testsuite Unit` และ `<php> vendor/bin/phpstan analyse --no-progress --memory-limit=1G` โดย `<php>` คือ `/c/laragon/bin/php/php-8.3.37-Win32-vs16-x64/php.exe`
  - ผล 2026-12-24: PHPUnit OK (1312 tests, 4303 assertions), PHPStan No errors
- [x] ใน `frontend/`: `npm run typecheck` และ `npx vitest run`
  - ผล 2026-12-24: typecheck exit 0, vitest 63 files / 395 tests ผ่าน
- [x] e2e กับฐานทดลอง ซึ่งรัน 121 แล้วและบัญชี `admin@moj.go.th` ใช้รหัสที่ spec กำหนดไว้แล้ว (Git Bash, รันจากราก):

```bash
export APP_ENV=testing DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=hr_budget_org121_scratch_test \
  DB_USERNAME=root DB_PASSWORD= CORS_ORIGINS=http://localhost:5174 \
  JWT_SECRET=$(php -r 'echo bin2hex(random_bytes(32));')
/c/laragon/bin/php/php-8.3.37-Win32-vs16-x64/php.exe -d variables_order=EGPCS -S 127.0.0.1:18080 -t public/ public/index.php
# อีกหน้าต่าง: cd frontend && VITE_API_URL=http://127.0.0.1:18080 npm run dev
# อีกหน้าต่าง: CI=1 npx playwright test tests/e2e/admin-organizations.spec.ts tests/e2e/admin-divisions.spec.ts --project=chromium --workers=1
```

ผล 2026-12-24: 11 passed (1.7 นาที, ไม่มี retry) โดยใช้ `JWT_SECRET` ที่สุ่มใหม่แทนค่าในตัวอย่าง รอบก่อนหน้านั้นมี flaky 2 ข้อขณะเครื่องช้า (หมดเวลา) จึงใส่ `test.slow()` ให้เทสต์ข้ามหน้า

`-d variables_order=EGPCS` จำเป็น ถ้าไม่ใส่ PHP จะไม่เห็นค่า `DB_*` แล้วไปต่อฐาน `hr_budget` จริง ก่อนรัน e2e ให้ยืนยันว่า `GET /api/v1/organizations?org_types=ministry,department` มี `OPS-MIN` เป็นกรม ซึ่งมีเฉพาะฐานทดลอง ปิด server ทั้งสองเมื่อเสร็จ

- [x] ภาพหน้าจอทั้งสองเมนูที่ 1280 และ 390 px: แถวกางออก ฟอร์มเพิ่มหน่วยย่อย และผลค้นหา

## E. ผู้ตรวจ (ไม่ใช่ผู้ลงมือ)

- [x] ทบทวน diff ทั้งหมดและรันเกตซ้ำ: PHPUnit Unit 1,312, PHPStan 0, typecheck, Vitest 395, e2e 11 ผ่าน
- [ ] build `public/app` แบบ production แล้วตรวจด้วย `node scripts/check-deploy-artifact.mjs`
- [ ] commit และ push เมื่อเจ้าของระบบสั่ง
- [x] สำรอง `hr_budget` (ลองกู้คืนแล้ว) และรัน 120 กับ 121 ก่อน merge ตามคำสั่งเจ้าของระบบ 24 ธันวาคม 2569
- [x] build สำหรับ Laragon (`VITE_BASE=/hr_budget/public/app/`) ตรวจด้วย `check-deploy-artifact.mjs --local` ต้อง build แบบ production ใหม่ก่อน commit
- [ ] ลบฐานทดลอง `hr_budget_org121_scratch_test`
