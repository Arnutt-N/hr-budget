# สถานะแผน PRP สามชุด ณ main `68e0f5f` (2026-12-17)

เป้าหมาย ให้ operator ยืนยันสถานะแผนทุกข้อได้ในครั้งเดียวก่อนเริ่มงานใหม่ เพื่อไม่ทำงานที่เสร็จแล้วซ้ำ

วิธีตรวจ อ่านโค้ดบน main ด้วย `git grep`/`git cat-file` ที่ `HEAD=68e0f5f` (= origin/main) เทียบกับ merged PR จาก `gh pr list --state merged --limit 200` ไม่เชื่อ checkbox ในแผนหรือสรุปของ agent ใช้ `.audit/` เป็นตัวชี้หลักฐานเท่านั้น

รันซ้ำบนเครื่องนี้ (measured) ทุกชุดผ่าน
- PHPUnit Unit แบบ filter รายการในแผน (BudgetRequest, ThaiTextAudit, ThaiRepairPlan, SeedClassification, BudgetSnapshotService, FiscalImport, FiscalCodeReportService, PlanVsActualService, KpiService, BudgetExecutionService, DashboardService, AnalyticsService, MtefService) ด้วย Laragon PHP 8.3.37 ได้ `OK (366 tests, 1420 assertions)` หมายเหตุ `php` บน PATH (WinGet) ไม่มี mbstring จึงรัน PHPUnit ไม่ได้
- Vitest 10 spec (useNotify, RowActions, date, dateDisplay.guard, useAppConfirm, AppConfirmDialog, KpiActualEntryModal, MtefOverviewPage, RequestEditPage, RequestCreatePage) ได้ `10 passed, 53 tests passed`
- Python `test_import_ngor001.py` 14 OK, `test_etl_plan_linkage.py` 19 OK, `test_import_budget_snapshots.py` 9 OK

ความหมายสถานะ DONE = ครบตามแผนบน main · PARTIAL = มีโค้ดบน main แต่ขาดส่วนที่ระบุ · NOT STARTED = ไม่มีอะไรบน main เกินฐานเดิม · SUPERSEDED = ถูกแทนด้วยการตัดสินใจหรืองานอื่น

## 1. โปรแกรม HR Budget (PRD R01-R10 + PRP plan PR-01 ถึง PR-10)

PRD มี R10 ด้วย จึงรวมไว้ ทุก PR ในแผนนี้ merge วันที่ 2026-12-12 (#145-#154) แผนกำหนดว่า PR ผ่านเมื่อ unit, live 10 lanes และ perf ครบ ไม่พบไฟล์ lane `r0x-yy.png` หรือโฟลเดอร์ `review/r0x/` ทั้งใน repo และ `.audit/` และไม่พบบันทึก perf baseline จึงไม่มีข้อใดถึง DONE

| item | status | evidence (main) | missing |
|---|---|---|---|
| R01 / PR-01 กู้ภาษาไทย | PARTIAL | #145 `3601a1e` · `scripts/audit_thai_text.php`, `scripts/plan_thai_repair.php`, `scripts/lib/thai_text_audit_lib.php`, `scripts/lib/thai_repair_plan_lib.php` · `tests/Unit/Services/ThaiTextAuditTest.php`, `ThaiRepairPlanTest.php` (ผ่าน) | ไม่มีตัวเขียนซ่อม (transaction + ตรวจค่าเดิม) บน main มีแค่ dry-run planner · รายการซ่อม 205 ยังไม่มีเจ้าของข้อมูลยืนยัน · `database/hr_budget_only.sql` ยังมี 329 บรรทัดที่มี `????` (แก้ล่าสุด `f6d5ada` ก่อนแผน) · ไม่มีหลักฐาน UTF-8 ของ export · live/perf |
| R02 / PR-02 แยกข้อมูลทดสอบ | PARTIAL | #147 `916b0bd` · `scripts/classify_seed.php` (dry-run, `--out` registry JSON), `scripts/lib/seed_classify_lib.php` · `tests/Unit/Services/SeedClassificationTest.php` (ผ่าน) | ไม่มีโค้ดใน `src/`, migration หรือ frontend ที่ใช้ผลจำแนก จึงยังไม่แยกข้อมูลทดสอบออกจากรายงาน · ไม่มีที่เก็บผู้รับรองและเหตุผลในฐาน · ไม่มีผลซ้อมกู้คืนฐานและ Vault · live/perf |
| R03 / PR-03 นำเข้ารายชุด | PARTIAL | #148 `f9b6f3a` · migration `114_create_budget_snapshot_batches.sql` + rollback · `POST /api/v1/budget-snapshots/rollback` (`routes/web.php:289`) · นำเข้าซ้ำเป็น no-op ผ่าน `batchUnchanged()` · `python/import_budget_snapshots.py` ผูก hash กับ parser version และ sha256 ของไฟล์ รวม PDF+MD เป็นจุดเดียว · `BudgetSnapshotServiceTest`, `test_import_budget_snapshots.py` (ผ่าน) | dry-run ผ่าน `import()` คืน `inserted=0` และ `unchanged=false` เสมอ (`src/Services/BudgetSnapshotService.php:339-350`) ส่วน `previewBatch()` (:238) ไม่มี controller เรียก ผู้นำเข้าจึงไม่เห็นผลต่าง แถวซ้ำ หรือแถวจับคู่ไม่ได้ก่อนยืนยัน · live/perf · operator review `review/r03/` |
| R04 / PR-04 เชื่อมรหัสงบ | PARTIAL | #149 `d03ac1c` · ตรวจปีของไฟล์งบ `FISCAL_YEAR_UNREADABLE`/`FISCAL_YEAR_MISMATCH` ใน `scripts/import_fiscal_codes.php` · `fiscalImportBudgetSourceYear()` ใน `scripts/lib/fiscal_import_parsers.php` · `tests/Unit/Scripts/FiscalImportParsersTest.php`, `FiscalImportPreflightTest.php` (ผ่าน) | ไม่มีการตรวจหน่วยงาน 16002 ในทั้งสองไฟล์ · ไม่ตรวจชื่อเดิมก่อนข้ามรหัสซ้ำ · ไม่มีช่องทางอนุมัติแยก · `FiscalCodeReportService.php` ไม่ถูกแตะ · ไม่มีหลักฐานชุด 2569 บนฐานว่าง 15/75/15 · live/perf/review |
| R05 / PR-05 กระทบยอดรายงาน | PARTIAL | #150 `4e14a0f` · `data_source`/`as_of_date` ใน PlanVsActual, BudgetExecution, Analytics, Dashboard services · `< 0.01%` ที่ `frontend/src/pages/BudgetExecutionPage.vue:64`, `PlanVsActualPage.vue:67` · tests 4 service (ผ่าน) · #169 `f435c4e` fallback ไป `org_total` เมื่อไม่มี `activity_item` | Excel ของ Budget Execution และ Plan vs Actual มีคอลัมน์ ณ วันที่ แต่ไม่มีป้ายแหล่งข้อมูล (`src/Api/Controllers/BudgetExecutionController.php`, `PlanVsActualController.php`) · ไม่มีหลักฐานเทียบจอกับ Excel ด้วยตัวกรองเดียวกัน · หน้า requests, disbursements, fiscal-code-reports ไม่ถูกแตะ · live/perf/review |
| R06 / PR-06 เมนู MTEF | PARTIAL | #146 `32d593b` · `frontend/src/pages/__tests__/MtefOverviewPage.spec.ts` (+75, ผ่าน), `tests/e2e/mtef-navigation.spec.ts` (140 บรรทัด) | ไม่มี trace จาก session ที่พบอาการ ซึ่ง PRD บังคับก่อนปิด · ไม่มีการแก้โค้ด (ไม่พบอาการซ้ำ) · ไม่มีผลรัน e2e บันทึกไว้ · #146 ทำ typecheck แดง (TS2307) จน #155 เพิ่ม `frontend/tsconfig.vitest.json` |
| R07 / PR-07 เชื่อมแผนและผล | PARTIAL | #151 `d7b7fa2` · `validate_detail_batch`, `validate_mtef_batch`, `validate_kpi_linkage` ใน `python/etl_action_plan.py`/`etl_khaodaeng_moj.py` · `KpiService::publishGate()`, base-year check ใน `MtefService` · `python/test_etl_plan_linkage.py` (19 OK), `KpiServiceTest` (ผ่าน) | ไม่มีทะเบียนผู้รับรองผลต่างและการหยุดเผยแพร่เมื่อผลต่างยังไม่รับรอง · ไม่มีการเทียบ MD กับ PDF/DOCX ก่อนโหลดพัก · ไม่มีหลักฐาน 7 แผนต่อปี · live/perf/review |
| R08 / PR-08 ง.001 | PARTIAL | #152 `6286fee` · `python/import_ngor001.py`, `python/test_import_ngor001.py` (14 OK) | `SHEET_SPECS` เป็นค่าสมมติ "no real template in repo yet" (`python/import_ngor001.py:40-42`) · ไม่มีผังเซลล์ สูตร 4,472 จุด การส่งออกพร้อมสูตร หรือการคุมสิทธิ์ข้อมูลรายบุคคล · ไม่แตะ `PersonnelBudgetService.php`, P4 template · live/perf/review |
| R09 / PR-09 ควบคุมธุรกรรม | PARTIAL | #153 `d74d52a` + #155 `b5a8481` · migration `115_add_budget_request_revision_idempotency.sql` (+rollback) เพิ่ม `revision`, `idempotency_key` (ascii_bin), `content_hash`, `UNIQUE(created_by, idempotency_key)` · คีย์เดิมเนื้อหาเดิมได้ ID เดิม เนื้อหาต่างได้ 409 รุ่นเก่าได้ 409 · ล็อกเพดานงบ fail-closed 422/503 · `BudgetRequestIdempotencyTest`, `BudgetRequestCeilingTest`, `tests/Unit/Api/BudgetRequestControllerTest.php` (ผ่าน) | โอนสองฝั่งไม่มีบน main เพราะ `transferBudget()` ที่ #153 เพิ่มถูกลบใน `4423ca4` (เขียนตาราง `budget_allocations` ที่แช่แข็ง และตาราง `budget_transfers` ไม่มีใน schema ที่ migrate) · P2 ทั้งหมด (ประวัติเอกสาร ติดตามโครงการ KPI แจ้งเตือน Dashboard ความเสี่ยง) ยังไม่เริ่ม · live/perf/review |
| R10 / PR-10 ตรวจรับก่อนเผยแพร่ | PARTIAL | #154 `71c601b` · `docs/release-acceptance-r01-r10.md` (evidence matrix, role matrix, rollback, smoke 20 ข้อ) + pointer ใน `DEPLOY.md` | ทุกตาราง record, rollback drill และ sign-off ยังว่าง · เอกสารระบุ manifest tail = 115 แต่ main ถึง 118 แล้ว (`database/migrations/migrations.manifest`) · ไม่มีผล Integration หรือ browser ที่ SHA ตรึง |
| Arm the program | DONE | trail ในเครื่อง `.audit/hr-budget-prp.todo.md` (เป้าหมาย ห้ามเขียนฐานจริง) | ไม่มี |
| Spawn owners (สาขาแยก, เลข migration) | DONE | สาขา `feat/pr01..pr09`, `docs/pr10` merge เรียงตาม dependency (#145-#154) · 114 และ 115 ไม่ซ้ำ · 111 ยังไม่อยู่ใน manifest | ไม่มี |
| PR mechanics (เขียนกรณีล้มก่อน, `composer verify`/`npm run verify` ต่อ PR) | PARTIAL | #145-#154 merge แล้ว | #146 และ #153 ทิ้ง typecheck แดง (TS2307, TS2352 ตาม remediation PRD บรรทัด 17) จนถึง #155 |
| Verdict and merge (ผู้ตรวจอิสระ, ภาพ/วิดีโอ PR-03 ถึง PR-09) | NOT STARTED | ไม่พบ `review/r0x/` หรือไฟล์ lane | ทั้งหมด |
| Close the program | NOT STARTED | ไม่มี | รายการ R01-R10 พร้อมหลักฐานและผู้รับรอง |

## 2. โปรแกรม Laragon remediation (PRD A01-A10 + PRP PR 01 ถึง PR 10)

ฐานของแผนคือ `71c601b` = merge ของ #154 จึงเริ่มหลังโปรแกรมที่ 1 จบ งานที่ลงจริงหลังฐานนี้คือ #155 (`b5a8481`) เท่านั้นที่เป็นของแผนนี้ PRD ตัดสิน NO-GO และยังไม่มีบันทึกตรวจรับที่จะเปลี่ยนคำตัดสินนั้น (inferred จากตาราง record ที่ว่าง)

| item | status | evidence (main) | missing |
|---|---|---|---|
| PR 01 · A10 เครื่องและ build | PARTIAL | #155 · `frontend/tsconfig.vitest.json` + `frontend/tsconfig.app.json` แก้ TS2307 · `RequestEditPage.vue` เขียนใหม่แก้ TS2352 · Vitest spec ที่เกี่ยวผ่าน | สคริปต์แยก MySQL อยู่แค่ `.audit/laragon-remediation/mysql-iso.ps1` ไม่อยู่ใน repo · `database/hr_budget_only.sql` ยังฝัง `CREATE DATABASE` (บรรทัด 22) และ `USE` (24, 2554) ที่แผนสั่งให้ตัด · ไม่มีบันทึกการไล่ worker/Chromium timeout ที่ worker=1 · ไม่มีบันทึกรุ่นเครื่องมือ |
| PR 02 · A02, A01 สำรองและซ่อมไทย | NOT STARTED | มีแค่ trace อ่านอย่างเดียวใน `.audit/laragon-remediation/thai-trace/NOTES.md` (ในเครื่อง) | ซ้อม restore ฐาน Vault ไฟล์แนบ · ตัวเขียน dry-run+transaction · รายการซ่อมที่เจ้าของข้อมูลยืนยัน · แก้ seed SQL · ต้องรอเจ้าของข้อมูล |
| PR 03 · A09, A10 schema ตรง API | DONE | #155 · `database/migrations/115_add_budget_request_revision_idempotency.sql` + `115_rollback_...sql` + บรรทัดใน manifest · `scripts/check_migration_contract.php` (+106) · `docs/release-acceptance-r01-r10.md` ปรับเป็น 115 · `tests/Unit/BudgetRequestSchemaGuardTest.php` | ผล contract run บน MySQL อยู่ใน trail ในเครื่องเท่านั้น |
| PR 04 · A09 เชื่อมคำขอและการเงิน | DONE (ข้อโอนคู่ SUPERSEDED) | #155 · `src/Dtos/CreateBudgetRequestDto.php` (`idempotency_key`), `UpdateBudgetRequestDto.php` (`revision`), `BudgetRequestController.php` 409/422 · `lockCeiling()` + `BudgetCeilingUnavailableException` (503) · `frontend/src/lib/idempotencyKey.ts`, `RequestCreatePage.vue`, `RequestEditPage.vue` · tests ผ่าน · ผลตรวจ 422 สี่กรณีใน `.audit/laragon-remediation/lane-f-report.md` (ในเครื่อง) · ผู้อนุมัติตามสายใช้ `/api/v1/requests/{id}/approval/approve` | ข้อทดสอบโอนคู่ถูกแทนด้วยการลบ `transferBudget()` (`4423ca4`) · งาน refactor ต่อเนื่องเปิดเป็น #157, #158 |
| PR 05 · A03 นำเข้าและย้อนชุด | NOT STARTED | ฐานจาก #148 ยังอยู่ · lane F พบช่องว่าง dry-run diff แต่ไม่มีโค้ดแก้ · commit ที่แตะ snapshot หลัง `71c601b` มีแค่กรอง org ที่ปิดและ map หน่วย 2569 (116) | dry-run ที่แสดงผลต่าง · ทดสอบ 422 รายช่อง 24 งวด PDF/MD · กรณีล้มกลางชุดและ rollback หลัง update |
| PR 06 · A04, A05 ตรวจยอดและส่งออก | NOT STARTED | งานใกล้เคียงแต่คนละขอบเขต #169 (org_total fallback), #176-#181 (ตัด org ที่ปิดออกจากยอด) ซึ่งเปลี่ยนยอด จึงต้องเทียบใหม่ | เทียบ API จอ Excel ปี 2569 และ 2570 · fixture `tests/e2e/fixtures/fiscal-code-reports.sql` · ยกยอดหน่วยส่งช้า |
| PR 07 · A07, A08 แผนและ ง.001 | NOT STARTED | `python/import_ngor001.py:40` ยังเป็นค่าสมมติ · python ที่เปลี่ยนหลังฐานมีแค่ `1d5d132`, `c532355` (snapshot unit) | ตารางชีตจริง เซลล์ สูตร หน้าพิมพ์ 19 ชีต · ทดสอบผู้ไม่มีสิทธิ์ |
| PR 08 · A06, A09, A10 ตรวจทุกหน้า | NOT STARTED | e2e ที่เปลี่ยนหลังฐานมีแค่ `9e5403c` (ยืนยันก่อน logout) | รายการตรวจจาก router/AppLayout/routes ตามบทบาท |
| PR 09 · ตรวจรวมบน Laragon | NOT STARTED | ตาราง record ใน `docs/release-acceptance-r01-r10.md` ว่าง | รันชุดเต็มที่ SHA เดียว + build `--local` + Playwright workers=1 |
| PR 10 · เสนอเปิดใช้ | NOT STARTED | ไม่มี sign-off · #163 และ commit `chore(deploy)` ต่อมาเป็นการ rebuild artifact ไม่ใช่ข้อเสนอ deploy | ผู้รับรองสามฝ่าย · บันทึก SHA Plesk · smoke 20 ข้อ |

## 3. แผน frontend reuse (`2026-12-13-frontend-reuse-plan.md`)

งานที่เสร็จลงใน #155 (`useAppConfirm`) และ #156 (`dfccdf8`) ตัวเลขนับด้วย `git grep` บน `HEAD` เฉพาะไฟล์ที่ไม่ใช่ test เทียบกับ `68adfef` (ฐานของแผน) แล้ว ข้อ NOT STARTED มีตัวเลขเท่าเดิม หรือต่างไม่เกิน 2 จุดจากงานอื่น (C4 10→9, `text-red-400` 16→18, `toLocaleString('th-TH'` 15→14 จาก A5, `type="date"` 11→12 จาก A4)

| item | status | evidence (main) | missing |
|---|---|---|---|
| A1 ข้อมูลสะสม ณ วันที่ | DONE | #156 · 6 หน้าใช้ `formatThaiDate(...)` เช่น `BudgetExecutionPage.vue:210`, `AnalyticsPage.vue:165` · guard `frontend/src/lib/__tests__/dateDisplay.guard.spec.ts` "an as-of date is never printed as a raw value" | ไม่มี |
| A2 completed_at ของ SalaryRaise | DONE | #156 · `SalaryRaisePage.vue:167` ใช้ `formatThaiDateTime` | ไม่มี |
| A3 `type="date"` ปี ค.ศ. | NOT STARTED | ยังมี `type="date"` 12 จุดใน 9 ไฟล์ | component กรอกวันที่ พ.ศ. (→ #162) |
| A4 DatePicker ใน KpiActualEntryModal | SUPERSEDED | #156 เปลี่ยนเป็น `type="date"` และ guard "no component uses PrimeVue DatePicker" | การแสดง พ.ศ. ย้ายไป #162 |
| A5 formatDate ท้องถิ่น 3 ตัว | DONE | #156 · `formatThaiDateTime` ที่ `frontend/src/lib/date.ts:27` ใช้ใน ApprovalChainPanel, RequestDetailPage, NotificationListPage · ไม่เหลือ `toLocaleDateString` | ไม่มี |
| กันไม่ให้กลับมา (เทสต์วันที่) | DONE | `lib/__tests__/date.spec.ts`, `dateDisplay.guard.spec.ts` (ผ่าน) | ไม่มี |
| B1 useNotify | DONE | #156 · `frontend/src/composables/useNotify.ts` · `toast.add` เหลือเฉพาะใน useNotify.ts · 33 ไฟล์เรียก `useNotify()` · `useNotify.spec.ts` (ผ่าน) | สัญญา `cause` ต่อใน #161 |
| B2 useAppConfirm + AppConfirmDialog | DONE | #155 · `useAppConfirm.ts`, `AppConfirmDialog.vue` + spec (ผ่าน) · ปรับหน้าตาใน #175 | dialog สองตัวแยก group ยังอยู่ที่ `AppLayout.vue:146-147` (→ #160) |
| B3 ขั้นตอนลบ | NOT STARTED | `confirmDelete(` 28 จุดใน 22 ไฟล์ · ไม่มี `useDeleteAction` | → #159 |
| B4 ฟอร์มใน Dialog | NOT STARTED | `openCreate` 20 ไฟล์ · ไม่มี `useFormDialog` | ทั้งหมด |
| B5 โรงงาน CRUD | NOT STARTED | `invalidateQueries({ queryKey: QUERY_KEY` 31 จุดใน 12 ไฟล์ | รอผู้ใช้ตัดสิน |
| B6 แบ่งหน้า server | NOT STARTED | `total-records` 8 ตาราง · ไม่มี `useServerPagination` | ทั้งหมด |
| B7 ตัวเลือกปีและหน่วยงาน | NOT STARTED | `yearOptions` 10 ไฟล์ · `useFiscalYearOptions()` มีก่อนแผน · #168 กรอง org ที่ปิดในระดับข้อมูลเท่านั้น | `useFiscalYearSelect`, `OrganizationSelect` |
| B8 ปฏิทินไทย | NOT STARTED | `QUARTER_MONTHS` ใน 2 ไฟล์ · ไม่มี `lib/thaiCalendar.ts` | ทั้งหมด |
| B9 ป้ายสถานะ | NOT STARTED | `<Tag` 24 จุดใน 19 ไฟล์ · ไม่มี `StatusTag`, `lib/status.ts` | ทั้งหมด |
| B10 ตัวเลขและเงิน | NOT STARTED | `formatPercent` ท้องถิ่น 2 ตัว · `toLocaleString('th-TH'` 14 จุดใน 9 ไฟล์ | ทั้งหมด |
| B11 InputNumber | NOT STARTED | `:use-grouping="false"` 20 จุด · ไม่มี MoneyInput/YearInput/IntegerInput | ทั้งหมด |
| C1 RowActions | DONE | #156 · `frontend/src/components/RowActions.vue` + spec (ผ่าน) · ใช้ 20 จุดใน 18 ไฟล์ | ไม่มี |
| C2 AppDataTable | NOT STARTED | คลาสกรอบตารางซ้ำ 22 ไฟล์ | ทั้งหมด |
| C3 FormDialog | NOT STARTED | `<Dialog` 28 จุดใน 24 ไฟล์ · `:breakpoints` 1 จุด · #175 เปลี่ยนแค่ธีม Dialog | ทั้งหมด |
| C4 SurfaceCard | NOT STARTED | คลาส card p-5 ซ้ำ 9 จุดใน 7 ไฟล์ | ทั้งหมด |
| C5 ว่าง/โหลด/ผิดพลาด | NOT STARTED | `animate-pulse` 15 จุดใน 9 ไฟล์ · ไม่มี EmptyState/SkeletonBlock | ทั้งหมด |
| C6 DataSourceNotice | NOT STARTED | ป้ายสีฟ้าซ้ำ 7 จุดใน 6 ไฟล์ · A1 แก้โดยไม่สร้าง component นี้ | ทั้งหมด |
| C7 สไตล์ข้อความ | NOT STARTED | ยังซ้ำ | รอผู้ใช้เลือกแนวทาง |
| C8 แถวตัวกรอง/กริดฟอร์ม | NOT STARTED | `flex flex-wrap items-center gap-3` 11 จุดใน 10 ไฟล์ | รอผู้ใช้เลือกแนวทาง |
| C9 ปุ่มหลักเขียน class เอง | NOT STARTED | 7 จุดใน 4 ไฟล์ | ทั้งหมด |
| C10 ธีมกราฟ | NOT STARTED | `#334155` 28 จุดใน 6 ไฟล์ · ไม่มี `lib/chartTheme.ts` | ทั้งหมด |
| C11 สีนอก token | NOT STARTED | `text-red-400` 18 จุดใน 14 ไฟล์ | ทั้งหมด |
| D1 ตัวช่วยเทสต์ | NOT STARTED | mock usetoast 8 spec, useconfirm 6 spec, createPinia 13 spec · ไม่มี `src/test/` | ทั้งหมด |
| E1 ไฟล์ขยะ | DONE | 3 ไฟล์ขนาดศูนย์ไม่อยู่ใน git และไม่อยู่ใน `frontend/` · `bash.exe.stackdump` ยังอยู่และถูก ignore ตามแผน | ไม่มี |
| เกณฑ์เฟส 5 (ดูเบราว์เซอร์ 1440/768/375) | NOT STARTED | ไม่พบหลักฐาน | ภาพหน้าจอเฟส 1 |

## 4. การจับคู่ issue ที่เปิดอยู่

| issue | หัวข้อ | ผูกกับ | สถานะในโค้ด main |
|---|---|---|---|
| #103 | agency scope permission source ของรายงานรหัสงบ | R04, R05, role matrix ของ R10 · remediation PR 06 | รอเจ้าของข้อมูลลงนาม ไม่ใช่งานโค้ด |
| #157 | แยก `BudgetCeilingGuard` | R09 · remediation PR 04 (refactor ต่อ) | ยังเปิดจริง `ceilingExceeded(..., bool $amountStored)` ที่ `BudgetRequestService.php:257` |
| #158 | รวมช่องทาง error เป็น exception | R09 · remediation PR 04 (refactor ต่อ) | ยังเปิดจริง `isIdempotencyKeyCollision()` ที่ `BudgetRequestService.php:204` |
| #159 | `useDeleteAction` + `notify.run` | frontend B3 (+B1) | ยังเปิดจริง |
| #160 | AppConfirmDialog ตัวเดียว | frontend B2 | ยังเปิดจริง `AppLayout.vue:146-147` |
| #161 | `cause` ของ `useNotify.error` มีความหมายเดียว | frontend B1 | เกณฑ์ "RequestCreatePage ใช้ notify.warn" ผ่านแล้ว (`RequestCreatePage.vue:69`) ส่วน `error(summary, cause?: unknown, fallback?)` ยังสองความหมาย |
| #162 | กรอกวันที่ พ.ศ. ทุกหน้าจอ | frontend A3 (+A4) | ยังเปิดจริง 12 จุด |

ช่องว่างที่ไม่มี issue ติดตาม: R01/R02 ซ่อมไทยและซ้อมกู้คืน (remediation PR 02), dry-run diff ของ R03 (PR 05), ค่าสมมติ ง.001 (R08/PR 07), R09 P2, route sweep (PR 08), ตรวจรับรวมและเสนอ deploy (PR 09/10), Excel ไม่มีป้ายแหล่งข้อมูล (R05), seed SQL ยังฝัง `CREATE DATABASE`/`USE` (PR 01) ข้อ R03 และ R05 เป็นช่องว่างด้านความถูกต้องของข้อมูล เปิดเป็น #186 (R03 dry-run diff) และ #187 (R05 ป้ายแหล่งข้อมูลใน Excel) แล้ว

## 5. สแกนความลับและข้อมูลส่วนบุคคลก่อน commit ไฟล์แผน

วิธี สคริปต์ regex `scan_plans.py` (scratchpad) พิมพ์แค่ หมวด ไฟล์:บรรทัด และชื่อกฎ ไม่พิมพ์ค่า hit ที่ตรงกฎยาวถูกตรวจรูปร่างแบบปิดค่า แล้วอ่านบรรทัดเพื่อตัดสิน
หมวด secret (password/secret/token/bearer/GitHub/sk-/AWS/private key/JWT/DSN/`mysql -p`/hex ยาว/base64 ยาว), email (ยกเว้น `admin@moj.go.th`, `test@hr.local`), phone (มือถือ/บ้าน/+66), national ID (13 หลัก), person name (คำนำหน้าไทย + ชื่อ, ชื่อเจ้าของ repo), budget figure (จำนวนมี comma หลายชุด, จำนวน + บาท, อ้าง `docs/documents`), infra (IP ไม่ใช่ loopback, URL/domain)

| ไฟล์ | ผล | secret | email | phone | national ID | person name | budget figure | หมายเหตุ false positive |
|---|---|---|---|---|---|---|---|---|
| `PRPs/2026-12-12-hr-budget-prd.md` | PASS | 0 | 0 | 0 | 0 | 0 | 0 | :96 เกณฑ์คลาดเคลื่อน 0.05 บาท ไม่ใช่ตัวเลขงบ |
| `PRPs/2026-12-12-hr-budget-prp-plan.md` | PASS | 0 | 0 | 0 | 0 | 0 | 0 | :150 path ไฟล์ `.vue` ตรงกฎ base64 ยาว · :42 URL เป็น 127.0.0.1 |
| `PRPs/2026-12-12-laragon-remediation-prd.md` | PASS | 0 | 0 | 0 | 0 | 0 | 0 | :9 hex 40 ตัวคือ commit SHA ของ repo · :32 เกณฑ์ 0.05 บาท |
| `PRPs/2026-12-12-laragon-remediation-prp-plan.md` | PASS | 0 | 0 | 0 | 0 | 0 | 0 | ไม่มี hit |
| `PRPs/2026-12-13-frontend-reuse-plan.md` | PASS | 0 | 0 | 0 | 0 | 0 | 0 | :69 เลขบรรทัด `562,626,759` ตรงกฎ comma |

ข้อมูลประกอบ ไม่ทำให้ FAIL
- ตัวเลขในแผนเป็นจำนวนนับ ไม่ใช่ยอดเงิน เช่น 1,661/6,425 ช่อง, สูตร 4,472 จุด, รหัส 15/75/15 รหัสหน่วยงาน 16002 อยู่ใน repo แล้ว (`config/import_fiscal_codes.php`, `docs/fiscal-code-analysis.md`) `docs/documents/` ไม่มีในเครื่องและถูก ignore
- แผนอ้างชื่อไฟล์ภายในที่ไม่อยู่ใน Git: `2026-12-12_hr-budget-work-scope.md` (prd:86, plan:552), `.audit/launch-1655/` (remediation-prd:9), `รหัส.gs`, `apps-script.txt`, `SPEC-school-finance.md`, `SPEC-smart-budget.md` (plan:571) เป็นการอ้างชื่อ ไม่ใช่เนื้อหา
- `MOJ-OPS`, Plesk, สป.ยธ. ปรากฏใน `AGENTS.md`/`DEPLOY.md` อยู่แล้ว

## 6. หมายเหตุระหว่างตรวจ

- `tests/e2e/api/auth-flow.spec.ts` ถูกแก้ใน working tree เวลา 13:08 ระหว่างที่งานนี้รันเทสต์ (เพิ่ม `{ exact: true }` ให้ label รหัสผ่าน และขั้นยืนยัน logout) งานนี้ไม่ได้แก้ไฟล์นั้น น่าจะเป็น session อื่นที่ใช้ checkout เดียวกัน ไม่ได้ revert
- แผน hr-budget บรรทัด 4 ระบุ "ยังไม่มีการเปิด PR จริง" และ checkbox ทุกช่องว่าง ซึ่งล้าสมัยแล้ว ควรแก้ก่อน commit ถ้าจะเก็บเป็นบันทึก
