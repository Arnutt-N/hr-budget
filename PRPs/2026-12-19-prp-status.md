# สถานะแผน PRP สามชุด ณ main `36b3e57` (2026-12-19)

อัปเดตจาก [สถานะ 2026-12-17](2026-12-17-prp-status.md) (ณ `68e0f5f`) หลัง PR #189–#207 merge แล้ว
วิธีตรวจเดียวกัน: `git grep`/`git cat-file` บน `HEAD=36b3e57` (= origin/main) เทียบกับ `gh pr list --state merged` ไม่เชื่อ checkbox ในแผน

## สรุปการเปลี่ยนแปลงจากสถานะ 2026-12-17

| รายการ | เดิม (68e0f5f) | ใหม่ (36b3e57) | หลักฐาน |
|---|---|---|---|
| R03 / PR 05 dry-run diff ของ snapshot | PARTIAL | **DONE ฝั่งโค้ด** — dry run คืน `inserted`/`updated` คาดการณ์ + `diff` (new/changed/unchanged/unmatched), `previewBatch()` เป็นทางเดียว, dialog แสดงผลต่างก่อนยืนยัน | #201 `e8e4afd` (rewrite), `BudgetSnapshotService.php:248,422-428` |
| R05 / PR 06 ป้ายแหล่งข้อมูลใน Excel | PARTIAL | **DONE ฝั่งโค้ด** — ทั้งสอง export เขียนบรรทัด `แหล่งข้อมูล: ...` ที่ A1 เป็น explicit string, เทสต์ snapshot/tracking + เทียบยอดกับ API | #202 `807c775`, `ExportProvenance.php`, `BudgetExecutionController.php:141`, `PlanVsActualController.php:148` |
| R09 / PR 04 `BudgetCeilingGuard` + error channel | PARTIAL | **DONE ฝั่ง refactor** — `BudgetCeilingGuard`, `Database::forUpdate()`, exception-only error channel, `NestedCeilingLockException`, stale-revision 409 | #189 `f1db3f8`, #192 `9575fed` (`c484a55`) |
| #161 `useNotify` split | เปิด | ปิดแล้ว | #191 `222ad6f` |
| #159 `useDeleteAction` + `notify.run` | เปิด | ปิดแล้ว | #193 `caebab9` |
| #160 AppConfirmDialog ตัวเดียว | เปิด | ปิดแล้ว | #194 `c158d6d` |
| #162 ช่องวันที่ พ.ศ. + ปฏิทิน popup (A3/A4) | เปิด | ปิดแล้ว — `ThaiDateInput.vue`, 12 ช่องใน 9 ไฟล์, guard กัน `type="date"` | #195 `c8ee083` |
| #103 agency scope permission source | เปิด | ปิดแล้ว — เจ้าของข้อมูลยืนยัน Q1–Q4, บันทึก `docs/fiscal-report-agency-scope.md` | #199, #200 `434582f` |
| #186 dry-run snapshot | เปิด | ปิดแล้ว | #201 `cd2c37e` |
| #187 Excel data source | เปิด | ปิดแล้ว | #202 `36b4bac` |
| รายงาน fiscal-code: `report.view` 5 actions | ไม่มี issue | ทำแล้ว | #203 `ac84c5c`, §7 ข้อ 1 ของ `docs/fiscal-report-agency-scope.md` |
| รายงาน fiscal-code: division-first scope + Q4 wording + `net_budget` | ไม่มี issue | ทำแล้ว | #204 `22a85ed`, §7 ข้อ 2–4 |
| รายงาน fiscal-code: `divisions.short_name` 2 กองที่มีหลักฐาน (`OPS-PROV`=ปสจ., `OPS-ACT`=ศปท.) | ไม่มี issue | ทำแล้ว (migration 119) | #206 `3ad2013`, migration `119_fill_division_short_names.sql` |
| Laragon PR 01: snapshot ไม่ฝัง `CREATE DATABASE`/`USE`, `scripts/mysql-iso.ps1`, `docs/laragon-environment.md` | PARTIAL | **DONE ฝั่งโค้ด/เอกสาร** | #198 `dd389f1`, `SnapshotDumpTest.php`, `docs/laragon-environment.md` |
| Laragon PR 08: route/role sweep | NOT STARTED | **PARTIAL** — static inventory (`docs/route-role-inventory-20261219.md`); live sweep ยังไม่ทำ | PR นี้ |
| Deploy artifact `public/app` | — | rebuild หลัง #203/#204/#206 | #207 `36b3e57` |
| Manifest migrations | 104, ถึง 118 | 105, ถึง 119 | `migrations.manifest` |

## 1. โปรแกรม HR Budget (PRD R01-R10)

สถานะ: DONE = ครบตามแผนบน main · PARTIAL = มีโค้ดบน main แต่ขาดส่วนที่ระบุ · NOT STARTED = ไม่มีอะไรบน main
หลักการเดิมยังใช้: แผนกำหนดว่า PR ผ่านเมื่อ unit, live 10 lanes และ perf ครบ — ยังไม่มี lane `r0x-yy.png` หรือ perf baseline จึงไม่มีข้อใดถึง DONE เต็ม

| item | status @36b3e57 | evidence | missing |
|---|---|---|---|
| R01 / PR-01 กู้ภาษาไทย | PARTIAL | #145 · `scripts/audit_thai_text.php`, `plan_thai_repair.php` | ตัวเขียนซ่อม, เจ้าของยืนยัน 205 รายการ, `hr_budget_only.sql` ยังมี `????`, live/perf |
| R02 / PR-02 แยกข้อมูลทดสอบ | PARTIAL | #147 · `scripts/classify_seed.php` | ไม่มีโค้ดใช้ผลจำแนก, ไม่มีที่เก็บผู้รับรอง, ไม่มี restore drill |
| R03 / PR-03 นำเข้ารายชุด | PARTIAL (โค้ดครบขึ้น) | #148 `f9b6f3a` · #201 `e8e4afd` · dry-run diff + rollback | live/perf · operator review `review/r03/` |
| R04 / PR-04 เชื่อมรหัสงบ | PARTIAL | #149 `d03ac1c` · #203/#204/#206 (`report.view`, division-first scope, net budget, short_name 2 กอง) | ไม่ตรวจหน่วยงาน 16002 ในทั้งสองไฟล์, ไม่ตรวจชื่อเดิมก่อนข้ามรหัสซ้ำ, ไม่มีช่องทางอนุมัติแยก, ไม่มีหลักฐานชุด 2569 บนฐานว่าง 15/75/15, live/perf/review · **รอเจ้าของ: 17 short_name + 79 แถวไม่มี division_id** |
| R05 / PR-05 กระทบยอดรายงาน | PARTIAL (โค้ดครบขึ้น) | #150 `4e14a0f` · #202 `807c775` (ป้ายแหล่งข้อมูล Excel) · #204 `22a85ed` (`net_budget` ใน fiscal-code) | ไม่มีหลักฐานเทียบจอกับ Excel ด้วยตัวกรองเดียวกัน, หน้า requests/disbursements/fiscal-code-reports, live/perf/review |
| R06 / PR-06 เมนู MTEF | PARTIAL | #146 `32d593b` | ไม่มี trace จาก session ที่พบอาการ, ไม่มีผลรัน e2e บันทึกไว้ |
| R07 / PR-07 เชื่อมแผนและผล | PARTIAL | #151 `d7b7fa2` | ไม่มีทะเบียนผู้รับรองผลต่าง, ไม่มีการเทียบ MD กับ PDF/DOCX, ไม่มีหลักฐาน 7 แผนต่อปี |
| R08 / PR-08 ง.001 | PARTIAL | #152 `6286fee` | `SHEET_SPECS` เป็นค่าสมมติ (`python/import_ngor001.py:40-42`), ไม่มีผังเซลล์/สูตร 4,472 จุด, ไม่มีไฟล์อ้างอิงจริง |
| R09 / PR-09 ควบคุมธุรกรรม | PARTIAL (โค้ดครบขึ้น) | #153 `d74d52a` + #155 `b5a8481` + #189 `f1db3f8` + #192 `9575fed` (`BudgetCeilingGuard`, stale revision 409, exception-only error channel) | โอนสองฝั่งไม่มีบน main, P2 ทั้งหมดยังไม่เริ่ม, live/perf/review |
| R10 / PR-10 ตรวจรับก่อนเผยแพร่ | PARTIAL | #154 `71c601b` · `docs/release-acceptance-r01-r10.md` | ทุกตาราง record/rollback drill/sign-off ว่าง · เอกสารยังระบุ manifest tail = 115 (จริง 119) · ไม่มีผล Integration หรือ browser ที่ SHA ตรึง |
| Verdict and merge | NOT STARTED | — | ทั้งหมด |
| Close the program | NOT STARTED | — | รายการ R01-R10 พร้อมผู้รับรอง |

## 2. โปรแกรม Laragon remediation (PRD A01-A10)

| item | status @36b3e57 | evidence | missing |
|---|---|---|---|
| PR 01 · A10 เครื่องและ build | **DONE ฝั่งโค้ด/เอกสาร** | #155 · #198 `dd389f1`: snapshot ไม่ฝัง `CREATE DATABASE`/`USE` (`SnapshotDumpTest.php`), `scripts/mysql-iso.ps1`, `docs/laragon-environment.md` (tool versions + ผลรัน `worker=1`) | ผล contract บน MySQL อยู่ใน trail ในเครื่องเท่านั้น |
| PR 02 · A02, A01 สำรองและซ่อมไทย | NOT STARTED | — | **รอเจ้าของข้อมูล** (ซ้อม restore, ตัวเขียน dry-run+transaction, รายการซ่อม 205) |
| PR 03 · A09, A10 schema ตรง API | DONE | #155 | — |
| PR 04 · A09 คำขอและการเงิน | DONE (ข้อโอนคู่ SUPERSEDED) | #155 · #189 · #192 | — |
| PR 05 · A03 นำเข้าและย้อนชุด | **DONE ฝั่งโค้ด** | #201 `cd2c37e` (dry-run diff), #148 rollback | live/perf/review; ยังไม่รัน 24 งวด PDF/MD | 
| PR 06 · A04, A05 ตรวจยอดและส่งออก | PARTIAL | #202 `36b4bac` (ป้ายแหล่งข้อมูล Excel), #204 `22a85ed` (net budget) | เทียบ API จอ Excel ปี 2569/2570, fixture `tests/e2e/fixtures/fiscal-code-reports.sql`, ยกยอดหน่วยส่งช้า |
| PR 07 · A07, A08 แผนและ ง.001 | NOT STARTED | — | ตารางชีตจริง, สูตร, หน้าพิมพ์ 19 ชีต, ไฟล์อ้างอิงจริง |
| PR 08 · A06, A09, A10 ตรวจทุกหน้า | **PARTIAL** | `docs/route-role-inventory-20261219.md` (static inventory จาก router/AppLayout/routes: 205 routes, 18 admin pages, 10 permission metas) | live sweep ตามบทบาท, MTEF load/error, login/redirect/refresh/404 |
| PR 09 · ตรวจรวมบน Laragon | NOT STARTED | — | รันชุดเต็มที่ SHA เดียว + `worker=1` |
| PR 10 · เสนอเปิดใช้ | NOT STARTED | — | sign-off 3 ฝ่าย |

## 3. แผน frontend reuse — รายการที่ปิดเพิ่ม

| item | status @36b3e57 | evidence |
|---|---|---|
| A3 `type="date"` → `ThaiDateInput` | **DONE** | #195 `c8ee083` · 12 ช่องใน 9 ไฟล์ · `dateDisplay.guard.spec.ts` กัน `type="date"` |
| B2 AppConfirmDialog ตัวเดียว | **DONE** | #194 `c158d6d` |
| B3 `useDeleteAction` + `notify.run` | **DONE** | #193 `caebab9` |
| B1 `useNotify` split | **DONE** | #191 `222ad6f` |
| R09 refactor `BudgetCeilingGuard` | **DONE** | #192 `9575fed` |
| ที่เหลือ (B4–B11, C2–C11, D1, เกณฑ์เฟส 5) | NOT STARTED | ตามสถานะ 2026-12-17 (ยังไม่มี PR) |

## 4. Issue ที่เปิดอยู่ ณ 36b3e57

ไม่มี issue เปิดค้าง — #103, #157–#162, #186, #187 ปิดครบแล้ว (ดูตารางสรุปด้านบน)

ข้อที่ยัง PARTIAL แต่ยังไม่มี issue: R01 (ซ่อมไทย), R02 (แยกข้อมูลทดสอบ), R04 (ตรวจ 16002 + ชื่อเดิม + อนุมัติแยก), R06 (MTEF trace), R07 (ทะเบียนผู้รับรองผลต่าง), R08 (ง.001 ผังจริง), R10 (ตรวจรับ/sign-off), PR 02, PR 07, PR 09, PR 10 — เปิดเป็น issue แล้วตามรายการใน PR ที่อัปเดตไฟล์นี้
