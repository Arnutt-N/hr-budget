# PRP plan สำหรับ HR Budget

แผนปฏิบัติงาน 12 ธันวาคม 2569 อ้างอิง `087ec72` และ [PRD R01 ถึง R10](2026-12-12-hr-budget-prd.md)
จัดกลุ่มงานเป็น PR-01 ถึง PR-10 ตามรหัสข้อกำหนด เลขเหล่านี้เป็นลำดับในแผน PR จริงคือ #145 ถึง #154 (merge 2026-12-12) สถานะรายข้อดูที่ [สถานะแผน 2026-12-19](2026-12-19-prp-status.md)

## How to read this

One box is one unit of work. Each box names the evidence. Check a box only when its evidence exists.
Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

ใช้ `skills/poteto-mode/playbooks/autopilot-stack.md` จาก installed plugin เมื่อได้รับมอบหมายให้ลงมือ ผู้ดูแลรวมผ่าน PR ทุกชุดตามลำดับ dependency การรวมโค้ดไม่อนุญาตให้เขียนฐานจริง

**เริ่มงานโดยไม่เขียนข้อมูลจริง** ตรวจ `git status -sb` และ `git rev-parse HEAD` เทียบฐานอ้างอิง อ่านประวัติ `git log --oneline -- database/hr_budget_only.sql` เก็บเฉพาะผลรวมจากข้อมูลที่ได้รับอนุญาต นัดยืนยันรายการกำกวมก่อนเขียนแผนซ่อม ห้ามนำไฟล์ SQL ต้นฉบับไป import ทั้งชุด

**ลำดับความปลอดภัย** PR-01 ส่งเฉพาะเครื่องมือและผลซ้อม ห้ามใช้ชุดซ่อมจริงจนกว่า PR-02 ยืนยันฐานเป้าหมายและการกู้คืนสำเร็จ การเปลี่ยนข้อมูลจริงหรือ deploy ต้องมีการอนุมัติแยกแต่ละครั้ง PR-06 สืบสวนได้พร้อม PR-01 ส่วน PR-10 เก็บหลักฐานตั้งแต่ต้น

## Program checklist

### Arm the program

- [ ] อ่านคู่มือจาก installed plugin แล้วระบุขอบเขตใน standing orders ตามไฟล์นี้ บันทึกฐานและเงื่อนไขหยุดก่อนลงมือ
- [ ] หากได้รับมอบหมายให้ทำงานต่อเนื่อง ให้ตรวจหลักฐานรายชั่วโมง (hourly) และส่ง status message เมื่อผลเปลี่ยน หยุดเขียนเมื่อได้รับคำสั่งพัก

### Spawn owners

- [ ] เริ่ม PR-01 กับ PR-06 แยกกัน ทำ PR-02 ถึง PR-05 ตามลำดับ จากนั้นทำ PR-07 ถึง PR-09 ตามเงื่อนไขแต่ละงาน เตรียม PR-10 ตั้งแต่ต้นและตรวจปิดท้าย
- [ ] แยกสาขาและฐานจำลองของแต่ละงาน ตรวจหมายเลข migration ล่าสุดก่อนเพิ่มไฟล์ ห้ามใช้ 112 และ 113 ซ้ำ อย่าเปิด 111 โดยพลการ

### PR mechanics

- [ ] เขียนกรณีที่ล้มก่อนแก้ เก็บผลหลังแก้ ใช้ API ชั้น Controller, Service, Repository และ ApiResponse ตามโครงการ
- [ ] รัน `composer audit`, `composer verify` ที่ราก และ `npm run verify` ใน frontend ตรวจว่า build ไม่ทับไฟล์ deploy เปิด PR เมื่อได้รับมอบหมาย ห้าม push ตรง main

### Verdict and merge

- [ ] ตรวจผลทุกกรณีที่ SHA เดียวกันและให้ผู้ตรวจอิสระทบทวนสิทธิ์กับยอดเงิน ใช้ภาพและวิดีโอสำหรับ PR-03 ถึง PR-09
- [ ] เกณฑ์เวลาเป็นข้อเสนอเบื้องต้น ต้องยืนยันกับค่าฐานก่อนใช้ตัดสินการปล่อยรุ่น ห้ามอ้างว่าเป็นผลวัดแล้ว

### Boot recipe

- [ ] ใช้ worktree แยก ฐานลงท้าย `_test` ที่ไม่มีข้อมูลจริง และไฟล์จำลองแทนข้อมูลผู้ใช้ ตรวจฐานก่อนรัน ห้ามนำ SQL ที่มี USE ชี้ฐานจริงเข้าตรง ๆ
- [ ] เปิด API ด้วย `php -S 127.0.0.1:18080 -t public/ public/index.php` ตั้ง `VITE_API_URL=http://127.0.0.1:18080` แล้วรัน `npm run dev` ใน frontend ตรวจ proxy และ cookie ก่อนทดสอบ
- [ ] ตั้ง BASE_URL และ API_URL ให้ตรงเครื่องทดสอบ ใช้ `npx playwright test --project=chromium` สำหรับ UI และคำสั่ง CLI ในโครงการสำหรับตัวอ่าน ใช้ข้อมูลสังเคราะห์ เก็บภาพหน้าจอหรือภาพผล CLI และผลตรวจแบบอ่านอย่างเดียวในโฟลเดอร์แยกตาม PR และ SHA
- [ ] เมื่อมี migration ใช้ `php scripts/check_migration_contract.php` กับ MySQL จำลองที่ระบุ MYSQL_BIN และค่าเชื่อมต่อทดสอบ ตรวจรอบแรก รอบซ้ำ และย้อนกลับ

## กู้ภาษาไทย (PR-01)

**Depends on.** เริ่มได้ทันที

**Files.**

- [ ] `scripts/seed_expense_type_fiscal_codes.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `database/hr_budget_only.sql` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `scripts/audit_thai_text.php` สร้างใหม่

**Build.**

- [ ] สร้างตัวตรวจอ่านอย่างเดียวและชุดซ่อมแยกรายคอลัมน์ ตรวจค่าเดิมก่อนเขียน ทดสอบเทียบสำเนา Git ที่แยกไว้ ใช้ข้อมูลสังเคราะห์ใน Git ห้ามแก้ตารางประวัติที่แช่แข็ง

**You see.**

- [ ] R01 ผ่านเมื่อ ซ่อมซ้ำแล้วไม่มีรายการเปลี่ยน ยอดและสิทธิ์คงเดิม ทั้ง SQL ตั้งต้นและผลส่งออกผ่านการตรวจ UTF-8

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] เพิ่มกรณีทดสอบ R01 ตามกรณีด้านล่าง สร้าง `tests/Unit/Services/ThaiTextAuditTest.php` ทดสอบตรวจข้อความเสียและข้ามคู่กำกวม รัน `php vendor/bin/phpunit --filter ThaiTextAuditTest` เมื่อสร้างแล้ว และรัน `php vendor/bin/phpunit --filter BudgetRequestRepositoryTest` เพื่อยืนยันว่าช่องคำขอเดิมยังครบ

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. ชื่อเสีย · Save `r01-01.png`. Pass when พบตำแหน่ง
- [ ] Lane 2. ชื่อปกติ · Save `r01-02.png`. Pass when ไม่เปลี่ยน
- [ ] Lane 3. รหัสซ้ำ · Save `r01-03.png`. Pass when พักตรวจ
- [ ] Lane 4. ชื่อถูกตัด · Save `r01-04.png`. Pass when ตรวจคู่เดิม
- [ ] Lane 5. ค่าใหม่ · Save `r01-05.png`. Pass when ข้าม
- [ ] Lane 6. คำขอ · Save `r01-06.png`. Pass when ยอดเดิม
- [ ] Lane 7. บทบาท · Save `r01-07.png`. Pass when สิทธิ์เดิม
- [ ] Lane 8. รันซ้ำ · Save `r01-08.png`. Pass when ศูนย์แก้ไข
- [ ] Lane 9. ย้อนชุด · Save `r01-09.png`. Pass when ค่าเดิม
- [ ] Lane 10. ส่งออก · Save `r01-10.png`. Pass when ไทยตรง

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้สแกนข้อความ 1,500 แถวจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 10 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** None. PR-01 is not review-gated.

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## แยกข้อมูลทดสอบ (PR-02)

**Depends on.** PR-01

**Files.**

- [ ] `scripts/apply_migrations.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `scripts/check_migration_contract.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `scripts/classify_seed.php` สร้างใหม่

**Build.**

- [ ] ตรวจ lineage กับผลจริงของ schema แยกชุดข้อมูลสาธิตจากข้อมูลอ้างอิง ทำทะเบียนจำแนกพร้อมเหตุผลและตัวกรองรายงาน ห้ามเขียน budgets, budget_allocations หรือ budget_records

**You see.**

- [ ] R02 ผ่านเมื่อ รายงานระบุจำนวนรายการรอตรวจ ย้อนการจำแนกได้ สำเนาฐานและ Vault กู้คืนได้ก่อนเขียนข้อมูลจริง

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] สร้าง `tests/Unit/Services/SeedClassificationTest.php` ตรวจกรณีข้อมูลจริง ทดสอบ และรอตรวจ รัน `php vendor/bin/phpunit --filter SeedClassificationTest` เมื่อสร้างแล้ว ตรวจถดถอยด้วย `php vendor/bin/phpunit --filter BudgetSnapshotServiceTest`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. รายงานเดิม · Save `r02-01.png`. Pass when บันทึกฐาน
- [ ] Lane 2. ข้อมูลจริง · Save `r02-02.png`. Pass when ยอดครบ
- [ ] Lane 3. รายการทดสอบ · Save `r02-03.png`. Pass when ถูกแยก
- [ ] Lane 4. ไม่ทราบที่มา · Save `r02-04.png`. Pass when มีจำนวนรอตรวจ
- [ ] Lane 5. ยกเลิก · Save `r02-05.png`. Pass when คืนสถานะ
- [ ] Lane 6. ผู้ดู · Save `r02-06.png`. Pass when แก้ไม่ได้
- [ ] Lane 7. ledger ขาด · Save `r02-07.png`. Pass when หยุด
- [ ] Lane 8. สำรอง · Save `r02-08.png`. Pass when ตรวจ hash
- [ ] Lane 9. กู้ Vault · Save `r02-09.png`. Pass when เปิดไฟล์ได้
- [ ] Lane 10. กู้ฐาน · Save `r02-10.png`. Pass when ยอดตรง

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้อ่านรายงาน 1 ปีจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 3 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** None. PR-02 is not review-gated.

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## นำเข้ารายชุด (PR-03)

**Depends on.** PR-02

**Files.**

- [ ] `python/import_budget_snapshots.py` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Services/BudgetSnapshotService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `frontend/src/components/BudgetSnapshotImportDialog.vue` ตรวจจุดเชื่อมและปรับตามผลทดสอบ

**Build.**

- [ ] ใช้ตัวอ่านเฉพาะรูปแบบ แปลง PDF เป็น JSON พร้อมแผนที่หน่วยงาน ใช้ CSV และ JSON ผ่านหน้าตรวจเดิม ผูกผลตรวจเข้ากับไฟล์และรุ่นตัวอ่าน ยืนยันสิทธิ์ซ้ำและบันทึกในธุรกรรมเดียว

**You see.**

- [ ] R03 ผ่านเมื่อ ไฟล์เดิมส่งซ้ำไม่เพิ่มยอด ไฟล์เปลี่ยนต้องตรวจใหม่ ข้อผิดพลาดระหว่างบันทึกไม่ทิ้งข้อมูลครึ่งชุด ย้อนชุดโดยไม่ทับการแก้ภายหลัง

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] เพิ่มกรณีทดสอบ R03 ตามกรณีด้านล่าง ตรวจถดถอยด้วย `php vendor/bin/phpunit --filter BudgetSnapshotServiceTest`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. CSV · Save `r03-01.png`. Pass when จำนวนตรง
- [ ] Lane 2. JSON · Save `r03-02.png`. Pass when ค่าเท่ากัน
- [ ] Lane 3. PDF 24 งวด · Save `r03-03.png`. Pass when 24 จุด
- [ ] Lane 4. MD คู่ PDF · Save `r03-04.png`. Pass when ไม่ซ้ำ
- [ ] Lane 5. ผิดปี · Save `r03-05.png`. Pass when ปฏิเสธ
- [ ] Lane 6. ข้ามหน่วย · Save `r03-06.png`. Pass when ปฏิเสธ
- [ ] Lane 7. เปลี่ยนไฟล์ · Save `r03-07.png`. Pass when ตรวจใหม่
- [ ] Lane 8. ส่งซ้ำ · Save `r03-08.png`. Pass when ยอดเดิม
- [ ] Lane 9. ล้มกลางทาง · Save `r03-09.png`. Pass when ไม่มีแถวค้าง
- [ ] Lane 10. ย้อนชุด · Save `r03-10.png`. Pass when รักษาค่าใหม่

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้ตรวจ 24 งวดจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 10 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** The operator reviews before merge.

- [ ] ส่ง screenshot ของกรณีหลักและ video 30 ถึง 60 วินาทีที่ปิดข้อมูลส่วนบุคคลให้ operator ตรวจที่ `review/r03/` ก่อนรวม

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## เชื่อมรหัสงบประมาณ (PR-04)

**Depends on.** PR-03

**Files.**

- [ ] `scripts/import_fiscal_codes.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `scripts/lib/fiscal_import_parsers.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `scripts/lib/fiscal_import_preflight.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Services/FiscalCodeReportService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ

**Build.**

- [ ] คงข้อจำกัด _test ของ CLI เดิม เพิ่มช่องทางอนุมัติแยก ตรวจปีและหน่วยงานในทั้งสองไฟล์ก่อนเชื่อมรหัสแม่ ลูก กิจกรรม และประเภทรายจ่าย ตรวจชื่อเดิมก่อนข้ามรหัสซ้ำ

**You see.**

- [ ] R04 ผ่านเมื่อ ชุดปี 2569 ในฐานว่างมีแม่ 13 หลัก 15 รายการ ลูก 20 หลัก 75 รายการ กิจกรรม 17 หลัก 15 รายการ ไม่มีลูกกำพร้า ปี 2570 ต้องมีหลักฐานของปีนั้น

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] เพิ่มกรณีทดสอบ R04 ตามกรณีด้านล่าง ตรวจถดถอยด้วย `php vendor/bin/phpunit --filter FiscalCodeReportServiceTest`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. ชุดปี 2569 · Save `r04-01.png`. Pass when 90 รหัส
- [ ] Lane 2. รหัสแม่ · Save `r04-02.png`. Pass when 15
- [ ] Lane 3. รหัสลูก · Save `r04-03.png`. Pass when 75
- [ ] Lane 4. กิจกรรม · Save `r04-04.png`. Pass when 15
- [ ] Lane 5. ลูกไร้แม่ · Save `r04-05.png`. Pass when หยุด
- [ ] Lane 6. รหัสยาว · Save `r04-06.png`. Pass when ครบทุกหลัก
- [ ] Lane 7. ผิดหน่วย · Save `r04-07.png`. Pass when หยุด
- [ ] Lane 8. คู่มือ 2570 · Save `r04-08.png`. Pass when ไม่ปน
- [ ] Lane 9. ไม่มีรหัส · Save `r04-09.png`. Pass when รอจับคู่
- [ ] Lane 10. นำเข้าซ้ำ · Save `r04-10.png`. Pass when ยอดคงเดิม

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้อ่านรหัส 105 รายการจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 5 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** The operator reviews before merge.

- [ ] ส่ง screenshot ของกรณีหลักและ video 30 ถึง 60 วินาทีที่ปิดข้อมูลส่วนบุคคลให้ operator ตรวจที่ `review/r04/` ก่อนรวม

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## กระทบยอดรายงาน (PR-05)

**Depends on.** PR-04

**Files.**

- [ ] `src/Services/PlanVsActualService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Services/BudgetExecutionService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Services/AnalyticsService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `frontend/src/pages/PlanVsActualPage.vue` ตรวจจุดเชื่อมและปรับตามผลทดสอบ

**Build.**

- [ ] ส่งชื่อแหล่งข้อมูล ระดับ วันตัดยอด และสถานะตัวหารผ่าน API ไปยังกราฟ ตารางและ Export ตรวจหน้า requests, disbursements, dashboard, analytics, fiscal-code-reports และ budget-execution

**You see.**

- [ ] R05 ผ่านเมื่อ ยอดตรงกันเมื่อขอบเขตตรงกัน เก็บค่าติดลบพร้อมคำเตือน ฐานหารขาดหรือเป็นศูนย์แสดงคำนวณไม่ได้ ค่าบวกต่ำกว่า 0.01% แสดง `< 0.01%`

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] เพิ่มกรณีทดสอบ R05 ตามกรณีด้านล่าง ตรวจถดถอยด้วย `php vendor/bin/phpunit --filter PlanVsActualServiceTest`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. ยอดสะสม · Save `r05-01.png`. Pass when ไม่ทบซ้ำ
- [ ] Lane 2. หน่วยส่งช้า · Save `r05-02.png`. Pass when ยกยอด
- [ ] Lane 3. วันย้อนหลัง · Save `r05-03.png`. Pass when ไม่ใช้อนาคต
- [ ] Lane 4. ขาดแผน · Save `r05-04.png`. Pass when งดอัตรา
- [ ] Lane 5. ศูนย์จริง · Save `r05-05.png`. Pass when แสดงศูนย์
- [ ] Lane 6. ใช้จ่ายน้อย · Save `r05-06.png`. Pass when แสดงต่ำกว่าเกณฑ์
- [ ] Lane 7. เกินวงเงิน · Save `r05-07.png`. Pass when ติดลบ
- [ ] Lane 8. มีแค่ยอดรวม · Save `r05-08.png`. Pass when ไม่แบ่งกิจกรรม
- [ ] Lane 9. ต่างหน่วย · Save `r05-09.png`. Pass when แยกยอด
- [ ] Lane 10. Excel · Save `r05-10.png`. Pass when ตรงกับตาราง

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้เปิดรายงาน 12 เดือนจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 3 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** The operator reviews before merge.

- [ ] ส่ง screenshot ของกรณีหลักและ video 30 ถึง 60 วินาทีที่ปิดข้อมูลส่วนบุคคลให้ operator ตรวจที่ `review/r05/` ก่อนรวม

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## ตรวจเมนู MTEF (PR-06)

**Depends on.** เริ่มได้ทันที

**Files.**

- [ ] `frontend/src/layouts/AppLayout.vue` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `frontend/src/pages/MtefOverviewPage.vue` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `frontend/src/router/index.ts` ตรวจจุดเชื่อมและปรับตามผลทดสอบ

**Build.**

- [ ] เก็บ trace เมื่อเกิดอาการ ตรวจจุดรับคลิก overlay และการเปลี่ยน route เปรียบเทียบไฟล์ที่เสิร์ฟกับ SHA แก้เฉพาะสาเหตุที่ทำซ้ำได้ เก็บผลที่ยังไม่พบอาการเป็นงานเปิด

**You see.**

- [ ] R06 ผ่านเมื่อ URL ชื่อหน้า และสถานะเมนูตรงกัน ต้องมีหลักฐานจากสภาพที่พบอาการก่อนปิดปัญหา

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] เพิ่มกรณีทดสอบ R06 ใน `frontend/src/pages/__tests__/MtefOverviewPage.spec.ts` และสร้าง `tests/e2e/mtef-navigation.spec.ts` สำหรับคลิกเมนูจริง ตรวจถดถอยด้วย `cd frontend && npm run test:unit -- MtefOverviewPage`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. เข้า MTEF · Save `r06-01.png`. Pass when แสดงชื่อหน้า
- [ ] Lane 2. คลิก KPI · Save `r06-02.png`. Pass when URL ตรง
- [ ] Lane 3. เลื่อนท้าย · Save `r06-03.png`. Pass when ถึงบทบาท
- [ ] Lane 4. โหลดช้า · Save `r06-04.png`. Pass when เมนูตอบ
- [ ] Lane 5. API ล้ม · Save `r06-05.png`. Pass when ยังออกได้
- [ ] Lane 6. Tab Enter · Save `r06-06.png`. Pass when ไปหน้าถัดไป
- [ ] Lane 7. มือถือ · Save `r06-07.png`. Pass when ปิด drawer
- [ ] Lane 8. ซูม 150% · Save `r06-08.png`. Pass when กดได้
- [ ] Lane 9. สิทธิ์จำกัด · Save `r06-09.png`. Pass when ไม่เห็นเมนูห้าม
- [ ] Lane 10. ครบ 22 เมนูผู้ดูแล · Save `r06-10.png`. Pass when ปลายทางตรง

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาตั้งแต่คลิกจนเห็นชื่อหน้าปลายทาง หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 2 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** The operator reviews before merge.

- [ ] ส่ง screenshot ของกรณีหลักและ video 30 ถึง 60 วินาทีที่ปิดข้อมูลส่วนบุคคลให้ operator ตรวจที่ `review/r06/` ก่อนรวม

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## เชื่อมแผนและผล (PR-07)

**Depends on.** PR-03, PR-04, PR-05

**Files.**

- [ ] `python/etl_action_plan.py` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `python/etl_khaodaeng_moj.py` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Services/MtefService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Services/KpiService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ

**Build.**

- [ ] ใช้ MD เทียบ PDF และ DOCX ก่อนโหลดข้อมูลพัก จับคู่หน่วยงานและกิจกรรม สร้าง grain_key ใหม่ เชื่อม kpi_target_organizations ตามงวด ตรวจยอดก่อนเผยแพร่

**You see.**

- [ ] R07 ผ่านเมื่อ แยกยอดสรุปจากรายละเอียด ระบุหน่วยงานและงวดของเป้าหมายทุกแถว ใช้ตารางเจ้าของร่วม หยุดเผยแพร่ชุดที่ผลต่างยังไม่มีคำรับรอง

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] เพิ่มกรณีทดสอบ R07 ตามกรณีด้านล่าง ตรวจถดถอยด้วย `php vendor/bin/phpunit --filter KpiServiceTest`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. แผน · Save `r07-01.png`. Pass when จำนวนตรง
- [ ] Lane 2. ขาวแดง · Save `r07-02.png`. Pass when ไม่บวกซ้ำ
- [ ] Lane 3. รายละเอียดยอดต่าง · Save `r07-03.png`. Pass when พักตรวจ
- [ ] Lane 4. KPI ขาดงวด · Save `r07-04.png`. Pass when หยุด
- [ ] Lane 5. ผู้รับผิดชอบร่วม · Save `r07-05.png`. Pass when เห็นตามสิทธิ์
- [ ] Lane 6. ไตรมาส · Save `r07-06.png`. Pass when ผลรวมตรง
- [ ] Lane 7. ผูกพัน · Save `r07-07.png`. Pass when ปีตรง
- [ ] Lane 8. MTEF · Save `r07-08.png`. Pass when ปีฐานตรง
- [ ] Lane 9. เงินนอกงบ · Save `r07-09.png`. Pass when แยกประเภท
- [ ] Lane 10. ยุทธศาสตร์ · Save `r07-10.png`. Pass when ลิงก์ถูก

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้ตรวจแผนสองปีจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 30 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** The operator reviews before merge.

- [ ] ส่ง screenshot ของกรณีหลักและ video 30 ถึง 60 วินาทีที่ปิดข้อมูลส่วนบุคคลให้ operator ตรวจที่ `review/r07/` ก่อนรวม

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## จัดทำ ง.001 (PR-08)

**Depends on.** PR-03, PR-04

**Files.**

- [ ] `python/import_p4_template.py` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `python/build_p4_template.py` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Services/PersonnelBudgetService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `python/import_ngor001.py` สร้างใหม่

**Build.**

- [ ] สร้างตัวอ่าน ง.001 แยกจาก P4 ทำตารางจับคู่เซลล์นำเข้า สูตร หน่วย และผลลัพธ์ทุกชีต เก็บต้นแบบเดิม เทียบค่าหลังเปิดคำนวณใหม่ใน Excel

**You see.**

- [ ] R08 ผ่านเมื่อ เทียบทุกชีตหลังคำนวณใหม่ ตรวจกรอบอัตรา เกษียณ เงินเดือน ค่าจ้างประจำและชั่วคราว พนักงานราชการ มหาวิทยาลัย องค์การ และเอกสารแนบ จำกัดข้อมูลรายบุคคลตามสิทธิ์

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] สร้าง `python/test_import_ngor001.py` แล้วรัน `python -B -m unittest discover -s python -p test_import_ngor001.py` ตรวจถดถอยด้วย `php vendor/bin/phpunit --filter PersonnelBudgetServiceTest` และ `python -B -m unittest discover -s python -p test_import_p4_template.py`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. P4 เดิม · Save `r08-01.png`. Pass when ยังผ่าน
- [ ] Lane 2. แบบจริง · Save `r08-02.png`. Pass when 19 ชีต
- [ ] Lane 3. คำขอ · Save `r08-03.png`. Pass when 2571
- [ ] Lane 4. ปีย้อนหลัง · Save `r08-04.png`. Pass when 2569 และ 2570
- [ ] Lane 5. กรอบเกษียณ · Save `r08-05.png`. Pass when จำนวนตรง
- [ ] Lane 6. เงินเดือน · Save `r08-06.png`. Pass when ปัดเศษตรง
- [ ] Lane 7. ค่าจ้าง · Save `r08-07.png`. Pass when กลุ่มครบ
- [ ] Lane 8. ผู้ไม่มีสิทธิ์ · Save `r08-08.png`. Pass when ปิดรายชื่อ
- [ ] Lane 9. ส่งออก · Save `r08-09.png`. Pass when สูตรครบ
- [ ] Lane 10. คำนวณใหม่ · Save `r08-10.png`. Pass when ยอดตรง

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้อ่านสมุดงาน 19 ชีตจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 30 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** The operator reviews before merge.

- [ ] ส่ง screenshot ของกรณีหลักและ video 30 ถึง 60 วินาทีที่ปิดข้อมูลส่วนบุคคลให้ operator ตรวจที่ `review/r08/` ก่อนรวม

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## ควบคุมธุรกรรม (PR-09)

**Depends on.** PR-02, PR-05

**Files.**

- [ ] `src/Services/BudgetRequestService.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Repositories/BudgetRequestRepository.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `src/Dtos/TrackingItemDto.php` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `frontend/src/pages/RequestEditPage.vue` ตรวจจุดเชื่อมและปรับตามผลทดสอบ

**Build.**

- [ ] เพิ่ม revision ทั้งหัวและรายการย่อย ผูกกุญแจส่งซ้ำกับผู้ใช้และเนื้อหา ล็อกวงเงินก่อนอนุมัติ ลงโอนสองฝั่งในธุรกรรมเดียว แยกทะเบียนเข้ากับออกจากช่องยอดบวกเดิม แยก P2 เป็นชุดส่งมอบถัดไป

**You see.**

- [ ] R09 ผ่านเมื่อ ส่งซ้ำได้ ID เดิม ข้อมูลขัดกันได้ 409 โอนรวมสุทธิศูนย์ รายการย้อนหลังติดลบยังตรวจได้ P2 เพิ่มประวัติเอกสาร ติดตามโครงการ KPI แจ้งเตือนและ Dashboard ความเสี่ยง

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] เพิ่มกรณีทดสอบ R09 ตามกรณีด้านล่าง ตรวจถดถอยด้วย `php vendor/bin/phpunit --filter BudgetRequestServiceTest`

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. แก้สองแท็บ · Save `r09-01.png`. Pass when แท็บหลังได้ 409
- [ ] Lane 2. ส่งซ้ำ · Save `r09-02.png`. Pass when ID เดิม
- [ ] Lane 3. เปลี่ยนเนื้อหา · Save `r09-03.png`. Pass when 409
- [ ] Lane 4. ขอพร้อมกันสองครั้งครั้งละ 20 จาก 30 · Save `r09-04.png`. Pass when ผ่านหนึ่ง
- [ ] Lane 5. โอน · Save `r09-05.png`. Pass when สุทธิศูนย์
- [ ] Lane 6. ปฏิเสธ · Save `r09-06.png`. Pass when ยอดเดิม
- [ ] Lane 7. โอนข้ามปี · Save `r09-07.png`. Pass when หยุด
- [ ] Lane 8. โอนข้ามสิทธิ์ · Save `r09-08.png`. Pass when หยุด
- [ ] Lane 9. ประวัติ · Save `r09-09.png`. Pass when ตามรุ่นได้
- [ ] Lane 10. แจ้งเตือน · Save `r09-10.png`. Pass when ลิงก์ถึงโครงการ

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้บันทึกคำขอ 20 รายการจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 10 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** The operator reviews before merge.

- [ ] ส่ง screenshot ของกรณีหลักและ video 30 ถึง 60 วินาทีที่ปิดข้อมูลส่วนบุคคลให้ operator ตรวจที่ `review/r09/` ก่อนรวม

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## ตรวจรับก่อนเผยแพร่ (PR-10)

**Depends on.** 01 ถึง 09 ตามรุ่นส่งมอบ

**Files.**

- [ ] `DEPLOY.md` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `scripts/check-deploy-artifact.mjs` ตรวจจุดเชื่อมและปรับตามผลทดสอบ
- [ ] `tests/e2e/` ตรวจจุดเชื่อมและปรับตามผลทดสอบ

**Build.**

- [ ] ตรวจสิทธิ์และเวลาตอบสนองทุกระยะ เก็บผลก่อนและหลัง ตรวจไฟล์ build กับ SHA ซ้อมสำรองและกู้คืน อัปเดตคู่มือ ส่งแผนให้ผู้ดูแลอนุมัติก่อน deploy

**You see.**

- [ ] R10 ผ่านเมื่อ มีผลทดสอบฐานแยกและเบราว์เซอร์ ระบุ SHA โค้ดและไฟล์เว็บ ตรวจ ledger และผล migration มีคู่มือ แผนย้อนกลับและผลตรวจหลังติดตั้ง

**Verify, unit.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] ตรวจทุกชุดใน Appendix E และเก็บรายงานผลตาม SHA ระบุรายการที่ข้ามและเหตุผล ห้ามสรุปว่า CI ผ่านถ้ายังไม่ได้รัน

**Verify, live.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked. Ten lanes on the configured `swarm workers` model at the PR head.

- [ ] Lane 1. Regression lane against trunk. หน้าแรก · Save `r10-01.png`. Pass when ไฟล์ถูกชุด
- [ ] Lane 2. ผู้ขอ · Save `r10-02.png`. Pass when เห็นในขอบเขต
- [ ] Lane 3. ผู้อนุมัติ · Save `r10-03.png`. Pass when ตามสิทธิ์
- [ ] Lane 4. การเงิน · Save `r10-04.png`. Pass when กระทบยอดผ่าน
- [ ] Lane 5. Vault · Save `r10-05.png`. Pass when กู้ไฟล์ได้
- [ ] Lane 6. นำเข้า · Save `r10-06.png`. Pass when ไม่มีแถวซ้ำ
- [ ] Lane 7. Export · Save `r10-07.png`. Pass when ข้อความปลอดภัย
- [ ] Lane 8. API · Save `r10-08.png`. Pass when ข้อผิดพลาดเป็น JSON
- [ ] Lane 9. ย้อนรุ่น · Save `r10-09.png`. Pass when เปิดได้
- [ ] Lane 10. หลังติดตั้ง · Save `r10-10.png`. Pass when ยอดตรง

**Verify, perf.** Tests alone are not sufficient verification. A PR is verified only when its unit, live, and perf boxes are all checked.

- [ ] Metric. เวลาที่ใช้เปิด Dashboard 1 ปีจนเห็นผล หน่วยมิลลิวินาที
- [ ] Probe. สลับฐานและรุ่นใหม่ 5 รอบในเครื่องเดียวกัน ใช้ข้อมูลจำลองชุดเดียวกัน
- [ ] Baseline. บันทึกค่ามัธยฐานของฐานก่อนตัดสิน ระบุ SHA และขนาดชุด
- [ ] Rule. ตรวจเพิ่มเมื่อช้าลงเกิน 20% ถ้างานใหม่เทียบตรงไม่ได้ ใช้งบเวลาทดลอง 3 วินาทีรวมจนเห็นผล บันทึกเวลาขั้นใหม่แยก

**Review gate.** None. PR-10 is not review-gated.

**Merge.**

- [ ] ตรวจผลที่ head SHA ปัจจุบัน ปิดข้อทักท้วงที่กระทบความถูกต้องและส่งผู้ดูแลรวมผ่าน PR ตามลำดับ

## Close the program

- [ ] ตรวจรายการ R01 ถึง R10 พร้อมแนบหลักฐาน ข้อยกเว้น และรายการรอรับรอง แยก P2 ที่เลื่อนส่งออกจากผลตรวจ P0
- [ ] ส่งคู่มือ บันทึกผลตรวจและแผนกู้คืนให้เจ้าของงาน ยืนยันผลบน production เฉพาะเมื่อได้รับอนุญาต

## Appendix A. Prototype evidence

ฐานตรวจ `fix/login-input-ids` ที่ `087ec72` ตรวจย้อน Git พบชื่อเดิมใน `6a23964` และพบความเสียหายใน `2cd9dae` การอ่านเอกสารสะสม 24 งวดผ่านในเครื่อง ตัวอ่าน P4 ปฏิเสธ ง.001 เพราะไม่มี Lists การทดสอบ Chromium เปิดเมนู 22 รายการในเครื่องและ 7 รายการกับไฟล์เว็บสาธารณะโดยจำลอง API ยังไม่มี trace ของ session ที่พบอาการหรือผลนับฐานจริง รายละเอียดอยู่ในสรุปภายในเครื่องชื่อ `2026-12-12_hr-budget-work-scope.md`

## Appendix B. Alternatives rejected

การใช้ฐานเก่าทับทั้งชุดเสี่ยงทำลายรายการใหม่ การเปลี่ยน charset กู้ไบต์ที่เสียแล้วไม่ได้ การแบ่งยอดสะสมลงกิจกรรมโดยไม่มีรหัสทำให้ตรวจย้อนกลับไม่ได้ การแก้ z-index ก่อนจับจุดคลิกอาจซ่อนสาเหตุจริง

## Appendix C. Risks

| ชุดงาน | เงื่อนไขหยุด | วิธีถอย |
|---|---|---|
| 01 และ 02 | ฐานผิด ชื่อกำกวม หรือผลลัพธ์เกินรายการอนุมัติ | หยุดเขียน คืนค่าเฉพาะแถวที่ยังตรงกับผลหลังแก้ เก็บแถวที่คนแก้ต่อไว้ตรวจ |
| 03 ถึง 05 และ 07 | ปีผิด ยอดต่าง ไม่มีรหัสหรือเจ้าของ | ยกเลิกธุรกรรม กักชุดที่ยังไม่รับรอง คืนรุ่นที่เผยแพร่ก่อนหน้า |
| 06 และ 08 | เมนูใช้งานไม่ได้หรือสูตรเสีย | คืน build และแม่แบบรุ่นเดิม ตรวจการเปิดซ้ำ |
| 09 และ 10 | โอนข้างเดียว สิทธิ์ผิด หรือไฟล์ไม่ตรง SHA | ปิดการเขียน ย้อนรายการตามบัญชี ตรวจยอดก่อนเปิดใหม่ ซ้อมกู้คืนแยกจากการย้อนโค้ด |

## Appendix D. Links and reading list

อ่าน กติกาใน `AGENTS.md` และขั้นตอนใน `DEPLOY.md` ที่ราก repo ใช้ `skills/how/SKILL.md` เมื่อไล่เส้นทางข้อมูล และ `skills/interrogate/SKILL.md` เมื่อมีทางเลือกด้านแบบจำลองที่ยังขัดกัน เก็บหลักฐานการตัดสินใจแยกตาม PR ตาม `skills/show-me-your-work/SKILL.md`

แนวทาง R09 มาจากการตรวจรุ่นเอกสารใน `รหัส.gs` การส่งซ้ำและโอนสองฝั่งใน `apps-script.txt` และทะเบียนคุมจาก `SPEC-school-finance.md` กับ `SPEC-smart-budget.md` ใช้สิทธิ์และประวัติในระบบเดิม

## Appendix E. ตรวจหลักฐานตามขอบเขตที่เปลี่ยน

| งาน | จุดตรวจและเกณฑ์เพิ่มจากรายการด้านบน |
|---|---|
| PR-01 | ตรวจคำขอ รายการย่อย ชื่อหน่วยงาน โครงการ กิจกรรม ประเภทรายจ่าย และคอลัมน์ข้อความอื่น ตรวจทั้งอักขระแทนที่และข้อความถูกตัด ตรวจ `scripts/seed_expense_type_fiscal_codes.php` เป็นแหล่งชื่ออ้างอิง ห้ามปลดเงื่อนไขฐานทดสอบ |
| PR-02 | เทียบ schema กับ `database/migrations/migrations.manifest` และผลจริง กักรายการที่ยังจำแนกไม่ได้ ตรวจการแยกข้อมูลจาก API รายงานและไฟล์ส่งออก ระบุผู้อนุมัติให้คืนรายการได้ |
| PR-03 | ทดสอบ `python -B -m unittest discover -s python -p test_etl_budget_documents.py` และ `frontend/src/components/__tests__/BudgetSnapshotImportDialog.spec.ts` ตรวจการแปลงรหัสหน่วยงานเป็น ID ของฐานเป้าหมายก่อนยืนยัน |
| PR-04 | ตรวจ `config/import_fiscal_codes.php` และ `tests/e2e/fiscal-code-reports-smoke.spec.ts` คงรหัสเป็นข้อความ ตรวจชื่อเดิมแม้พบรหัสซ้ำ แยกการตรวจปีของไฟล์กิจกรรมกับไฟล์รหัส |
| PR-05 | ตรวจ `src/Repositories/PlanVsActualRepository.php`, `src/Repositories/BudgetExecutionRepository.php`, `src/Services/DashboardService.php` และ `frontend/src/pages/BudgetExecutionPage.vue` รันชุดทดสอบบริการทั้งสี่ตามคำสั่งใต้ตาราง |
| PR-06 | รัน `npx playwright test tests/e2e/mtef-navigation.spec.ts --project=chromium` เมื่อเพิ่มไฟล์แล้ว ตรวจเมนูใต้ `#app-sidebar nav` แยกจากตัวแบ่งหน้าของตาราง ทดสอบ 22 เมนูสำหรับผู้ดูแลที่มีสิทธิ์ครบ และเฉพาะเมนูที่มองเห็นสำหรับบทบาทอื่น |
| PR-07 | ตรวจ `src/Services/QuarterlyPlanService.php` และ `src/Repositories/MtefRepository.php` เทียบแผน 7 แผนต่อปี ตรวจงวดและเจ้าของร่วมของ KPI ให้ครบก่อนเผยแพร่ ปิดการรวมยอดซ้ำที่ต่างระดับ |
| PR-08 | ใช้ต้นแบบที่ผ่านการยืนยัน 19 ชีต ตรวจสูตรเดิม 4,472 เซลล์เป็นฐาน แยกความต่างจากจำนวนแถวที่เพิ่ม เก็บไฟล์ทดสอบที่ไม่มีชื่อจริงและผลคำนวณใหม่ |
| PR-09 | เริ่มจากการบันทึกร่างและการส่งซ้ำ ต่อด้วยวงเงินและโอนสองฝั่ง แล้วแยกงาน P2 ตรวจ `tests/e2e/budget-request-workflow.spec.ts` และ `tests/e2e/disbursement-tracking-workflow.spec.ts` เพิ่มกรณีแข่งขันพร้อมกันด้วยการเชื่อมต่อฐานข้อมูลแยก |
| PR-10 | รัน `php vendor/bin/phpunit --testsuite Integration` บนฐานทดสอบ นอกเหนือจากการตรวจตอนเปิด PR ใช้ `node scripts/check-deploy-artifact.mjs --git SHA` โดยแทน SHA ด้วยรหัส commit เต็ม ตรวจรุ่นที่ Plesk ใช้อยู่จริงและเอกสาร Vault หลัง deploy |

คำสั่งสำหรับ PR-05 ที่รากโครงการบนฐานทดสอบ

```powershell
php vendor/bin/phpunit --filter "DashboardServiceTest|AnalyticsServiceTest|BudgetExecutionServiceTest|PlanVsActualServiceTest"
```

บันทึกผลแต่ละกรณีด้วยรหัส R และ Lane, SHA ฐานกับรุ่นทดสอบ, บทบาท, ปีและหน่วยงาน, ผลคาดหมายและผลจริง, ผู้ตรวจ และตำแหน่งหลักฐานที่ปิดข้อมูลส่วนตัวแล้ว เก็บสถานะยังไม่ตรวจแยกจากผ่านและไม่ผ่าน ชื่อไฟล์ที่ระบุว่าสร้างใหม่เป็นงานในแผน
