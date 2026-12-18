# ขอบเขตสิทธิ์รายงานรหัสงบประมาณ — บันทึกสำหรับการยืนยันของเจ้าของข้อมูล

อ้างอิง issue #100, PR #101 และ issue #103 · ตรวจโค้ด `main` ที่ `dd389f1` (18 ธันวาคม 2569) · อัปเดตหลัง PR #203, #204 · 19 ธันวาคม 2569

สถานะ: **เจ้าของข้อมูลยืนยันแล้ว 18 ธันวาคม 2569** (ข้อ 5–6) เอกสารนี้บันทึกว่าลำดับขั้นสิทธิ์ในโค้ดวันนี้ทำงานอย่างไร ข้อมูลต้นทางรหัสงบระบุหน่วยงานอะไร และคำตอบที่เจ้าของข้อมูลยืนยัน

## 1. แหล่งสิทธิ์ (permission source)

รายงานยอดจัดสรร `by-expense-category` ใช้ `AccessScopeResolver::orgScopeFilter()` เป็นแหล่งสิทธิ์เดียว ([FiscalCodeReportService.php:21](../src/Services/FiscalCodeReportService.php#L21)) ผู้ใช้ทุกคนต้องผ่าน `AuthMiddleware::require()` ก่อน ([FiscalCodeReportController.php](../src/Api/Controllers/FiscalCodeReportController.php))

| ผู้ใช้ | เห็นแถว `budget_line_items` ใด |
| --- | --- |
| `role = admin` (super admin) | ทุกแถว (`1=1`) |
| มี grant `scope_type = all` ที่ role นั้นถือสิทธิ์ `budget.view` | ทุกแถว (`1=1`) |
| มี grant `scope_type = organization` ที่ role นั้นถือสิทธิ์ `budget.view` | หน่วยงานใน `scope_ref_id` และหน่วยงานลูกทั้งหมด (recursive CTE `organizations.parent_id` สูงสุด 50 ชั้น) |
| grant อื่น (เช่น role ที่ไม่มี `budget.view`), `category`, `region` | ไม่มีผลกับรายงานนี้ |
| ไม่มี grant ที่เข้าเงื่อนไข | ไม่เห็นแถวใด (`1=0`) |

กฎทั้งหมดอยู่ใน [AccessScopeResolver.php:32](../src/Services/AccessScopeResolver.php#L32) (`SHARED_REACH_PERMISSIONS`) และ [:284](../src/Services/AccessScopeResolver.php#L284) (`orgScopeFilter`)

ขอบเขตนี้กรอง **เฉพาะยอดเงิน `allocated_pba` / `net_budget`** ใน `by-expense-category` (`FiscalCodeReportService.php:12-21`) อีกสามรายงาน (`by-activity`, `by-parent-rollup`, `by-agency`) นับจำนวนรหัสจาก `budget_categories` / `plans` ไม่กรองตามหน่วยงาน ([Controller:68-96](../src/Api/Controllers/FiscalCodeReportController.php#L68))

ทั้ง 5 endpoint (`years` + 4 รายงาน) ตรวจ `report.view` ผ่าน `AccessScopeResolver::can()` หลัง `AuthMiddleware::require()` ผู้ที่ไม่มีสิทธิ์ได้รับ 403 `ไม่มีสิทธิ์เข้าถึงรายงานรหัสงบประมาณ` ส่วน super admin (`role = admin`) ผ่านได้โดยไม่ต้องมี grant

## 2. คอลัมน์หน่วยงานที่ใช้ตัดสินขอบเขต

โค้ดเลือกคอลัมน์แรกที่ไม่เป็น NULL ตามลำดับนี้ ([FiscalCodeReportService.php:12](../src/Services/FiscalCodeReportService.php#L12))

```
CAST(COALESCE(bli.division_id, bli.department_id, bli.ministry_id) AS SIGNED)
```

`PersonnelBudgetService` ระบุว่าแกนหน่วยงานของแถวที่คำนวณคือ `department_id` ([PersonnelBudgetService.php:15](../src/Services/PersonnelBudgetService.php#L15)) ส่วนแถวอื่นอาจมีเฉพาะระดับที่ละเอียดกว่า

ตรวจฐาน dev `hr_budget` เมื่อ 18 ธันวาคม 2569 (อ่านอย่างเดียว) พบ 110 แถวที่ยังไม่ถูกลบ

| คอลัมน์ที่มีค่า | จำนวนแถว |
| --- | --- |
| ministry + department | 79 |
| ministry + department + division + section | 30 |
| division เท่านั้น | 1 |

## 3. ข้อมูลต้นทางรหัสงบ (`secrets/fisical-code/`, ไม่ขึ้น Git)

| ไฟล์ | สิ่งที่ตรวจได้ |
| --- | --- |
| `16002_รหัสงบประมาณ.xlsx` | 90 รหัส ทุกแถว `AGC = 16002`, ปี ค.ศ. 2026 (พ.ศ. 2569): รหัสแม่ 13 หลัก 15 รหัส และรหัสลูก 20 หลัก 75 รหัส หลัก 5 ตัวแรกของทุกรหัสคือ 16002 |
| `16002_กิจกรรมหลัก.xls` | 15 รหัสกิจกรรมหลัก 17 หลัก บรรทัดหัว "หน่วยงาน 16002 : สำนักงานปลัดกระทรวงยุติธรรม" |
| `รหัสงบประมาณ 2570.pdf` | คู่มือสำนักงบประมาณปี 2570 ครอบทุกกระทรวง ข้อความไทยสกัดไม่ครบ ไม่ใช้เป็นแหล่ง import ([fiscal-code-analysis.md](fiscal-code-analysis.md)) |

รหัส 16002 ถูก seed เป็น `divisions.code` ชื่อ "สำนักงานปลัดกระทรวงยุติธรรม" ใน [096_seed_fiscal_agency_division.sql:18](../database/migrations/096_seed_fiscal_agency_division.sql#L18) และ `by-agency` ใช้ `SUBSTR(fiscal_code, 1, 5)` จับคู่คอลัมน์นั้น ([FiscalCodeReportService.php:87](../src/Services/FiscalCodeReportService.php#L87)) ข้อมูลต้นทางระบุหน่วยงานได้เพียงระดับ AGC (16002) เท่านั้น ไม่มีระดับกระทรวง/กอง/กลุ่มงาน

### แผนปฏิบัติการและแผนการใช้จ่ายงบประมาณ พ.ศ. 2570 (`secrets/docs/`, ไม่ขึ้น Git)

`secrets/docs/แผนปฏิบัติการและแผนการใช้จ่ายงบประมาณ_ประจำปีงบประมาณ_พ.ศ._2570_สำนักงานปลัดกระทรวงยุติธรรม.md` (873 บรรทัด) มีคอลัมน์ **รหัส** ในตารางรายละเอียดส่วนที่ 2 พบรหัส 313 ครั้ง / 310 รหัสไม่ซ้ำ รูปแบบ 6 กลุ่ม เช่น `สก F 10 0 10 01`, `ปสจ E 20 1 20 01`, `กก I 20 1 31 80`

| ส่วนของรหัส | ค่าที่พบ |
| --- | --- |
| ตัวย่อหน่วยงาน (กลุ่มแรก) | 24 แบบ เช่น `ปสจ.` 82, `พธ.` 35, `พบ` 29, `สก` 28, `กค` 22, `ยผ.` 21, `ศท` 18, `กก` 12 (มีแบบมีจุดและไม่มีจุดปนกัน) |
| ตัวอักษรกลุ่มที่สอง | `P` 104, `I` 92, `E` 37, `C` 32, `F` 27, `U` 9, `S` 6 |
| ตัวเลข 4 กลุ่ม | `dd d dd dd` ทุกแถว |

- ตัวอักษรกลุ่มที่สองแยกตามคำอธิบายรายการ: `F` เงินเดือน/บุคลากร, `E` ค่าตอบแทนใช้สอยวัสดุ, `U` ค่าสาธารณูปโภค, `C` ค่าเช่า/จ้างเหมาบริการ, `P` โครงการ/รายจ่ายอื่น, `I` ครุภัณฑ์/สิ่งก่อสร้าง, `S` เงินอุดหนุน
- แผนจำแนกยอดตามหน่วยงานระดับกอง/สำนัก (ส่วนที่ 3 "จำแนกตามงบรายจ่ายและหน่วยงาน") เช่น กองกลาง, กองประสานราชการยุติธรรมจังหวัด, กองยุทธศาสตร์และแผนงาน, ศูนย์เทคโนโลยีสารสนเทศและการสื่อสาร ซึ่งตรงกับชื่อในตาราง `divisions`
- ไม่มีรหัสตัวเลข 13/20 หลักและไม่มีเลข `16002` ในไฟล์นี้ เป็นรหัสคนละระบบกับ `budget_categories.fiscal_code` และไม่ใช่แหล่งสิทธิ์ผู้ใช้
- แผนปี 2569 (`..._2569_...md`) ใช้รูปแบบรหัสเดียวกัน พบ 287 รหัสไม่ซ้ำ

## 4. สิ่งที่เคยไม่ตรงกันระหว่างข้อกำหนดกับโค้ด (ปิดแล้วใน PR #203, #204)

- ~~issue #100 เขียนว่า "กรองยอดใน `budget_line_items` ด้วย `department_id`" แต่โค้ดใช้ `COALESCE(section_id, division_id, department_id, ministry_id)`~~ → แก้เป็น `COALESCE(division_id, department_id, ministry_id)` แล้ว (PR #204)
- ~~รายงานนับรหัสอีกสามรายงานไม่ได้กรองตามหน่วยงาน~~ → คงไม่กรองตามที่เจ้าของข้อมูลยืนยัน (Q3) และใช้ `report.view` จำกัดผู้เข้าดู (PR #203)
- ~~หน้า `/fiscal-code-reports` ยังแสดงคำอธิบายขอบเขตเดิมที่ยังไม่ระบุว่ายอดจัดสรรกรองตามหน่วยงาน~~ → แก้ข้อความตาม Q4 แล้ว (PR #204)
- ยังเปิด: แถว `budget_line_items` ที่ยังไม่มี `division_id` (79/110 แถวใน dev) และ `divisions.short_name` ยังว่าง 17/19 หลัง migration 119 — งานข้อมูลของเจ้าของ (ดูข้อ 7)

## 5. คำตอบของเจ้าของข้อมูล (ยืนยัน 18 ธันวาคม 2569)

- [x] **Q1 ผู้ใช้ใดเห็นยอดใด — ยืนยันกฎในข้อ 1**: ใช้กฎข้อ 1 (admin/`scope_type = all` ที่มี `budget.view` เห็นทั้งหมด; grant `organization` เห็นเฉพาะหน่วยงานและลูกหลาน; ไม่มี grant เห็น 0) และให้ super admin เปิดปิดได้ว่า role ไหนเห็นอะไร ผ่าน RBAC ที่มีอยู่: role ต้องมี `budget.view` (แก้ที่ `RoleListPage`) และกำหนดขอบเขตด้วย grant `organization`/`all` (แก้ที่ `UserAccessGrantsPage`) — ทั้ง 5 endpoint (`years` + 4 รายงาน) ตรวจ `report.view` แล้ว (PR #203): ผู้ไม่มีสิทธิ์ได้ 403 `ไม่มีสิทธิ์เข้าถึงรายงานรหัสงบประมาณ` และ super admin ผ่านได้เสมอ
- [x] **Q2 คอลัมน์หน่วยงาน — ใช้ระดับกอง (`division`) เป็นค่าเริ่มต้น**: คอลัมน์ชื่อย่อมีอยู่แล้วคือ `divisions.short_name` (ฟอร์มแก้ที่ `DivisionListPage.vue:270`) แต่ยังว่าง 19/19 แถว; `organizations.abbreviation` มีค่า 2/118 แถว — กรอกชื่อย่อจากตัวย่อในแผน 2570 (ข้อ 3) ได้เลย แถวที่ไม่มี `division_id` มี 79/110 แถว จึงต้องใช้ division ก่อนแล้ว fallback ขึ้นบน (department → ministry) และเติมข้อมูล
- [x] **Q3 ขอบเขตของอีกสามรายงาน — ไม่กรองตามหน่วยงาน**: `by-activity`, `by-parent-rollup`, `by-agency` เป็นจำนวนรหัสของ master data ไม่มีเงิน; ถ้าต้องจำกัดผู้เข้าดูให้ใช้ permission `report.view`
- [x] **Q4 คำอธิบายบนหน้ารายงาน — ยืนยันข้อความ**:
  - ข้อความหน้า (บนสุด ต่อจากข้อความเดิม): `ยอดจัดสรรแสดงเฉพาะหน่วยงานตามสิทธิ์ของผู้ใช้ (ผู้ดูแลระบบเห็นทุกหน่วยงาน) · จำนวนรหัสแสดงเป็นข้อมูลกลางทั้งระบบ`
  - scope ของตาราง `รหัสตามประเภทรายจ่าย`: `ปีที่เลือกใช้เฉพาะยอดจัดสรร จำนวนรหัสไม่กรองตามปี · ยอดจัดสรรกรองตามหน่วยงานในขอบเขตสิทธิ์`
  - อีก 3 ตาราง: คงข้อความเดิม

## 6. การลงนาม

| ผู้ยืนยัน | บทบาท | ผล (ยืนยัน / แก้ไข) | วันที่ |
| --- | --- | --- | --- |
| เจ้าของข้อมูล | เจ้าของข้อมูล | ยืนยัน Q1–Q4 ตามข้อ 5 | 2026-12-18 |

## 7. งานที่ต้องทำต่อหลังการยืนยัน

- [x] เพิ่มการตรวจสิทธิ์ `report.view` ที่ `FiscalCodeReportController` ทั้ง 5 actions (`years` + 4 รายงาน) — ทำแล้วใน PR #203 (`AccessScopeResolver::can()`, 403 `ไม่มีสิทธิ์เข้าถึงรายงานรหัสงบประมาณ`, super admin ผ่านเสมอ)
- [x] เปลี่ยนนิยามหน่วยงานของยอดเป็นระดับกอง (`division_id`) ก่อน แล้ว fallback ขึ้นบน (department → ministry) — คอลัมน์ `section_id` ไม่ใช้แล้ว แถวที่สามคอลัมน์เป็น NULL จะไม่ถูกนับในขอบเขตของผู้ใช้ที่ถูกจำกัด (fail-closed)
- [x] เติม `divisions.short_name` เท่าที่พิสูจน์ได้ (migration 119): `OPS-PROV` = `ปสจ.` และ `OPS-ACT` = `ศปท.` (ยืนยันด้วยยอดรวมตรงกับตารางหน่วยงานในแผน 2570 ข้อ 3) — ไม่ทับค่าที่เจ้าของกรอกไว้
- [ ] **เหลือของเจ้าของข้อมูล**: เติม `divisions.short_name` ของอีก 17 หน่วยงานผ่าน UI (`DivisionListPage.vue` ช่อง "ชื่อย่อ") — ตัวย่อในแผน 2570 เช่น `สก`, `พธ.`, `พบ`, `กค`, `ศท`, `กก` ยังไม่ยืนยันว่าแมปกับ `divisions` แถวใด
- [ ] **เหลือของเจ้าของข้อมูล**: แถว `budget_line_items` ที่ไม่มี `division_id` (79/110 แถวใน dev เป็นยอด 0.00 ทั้งหมด) ยังไม่มีหลักฐานว่าจะเป็นกองใด จึงคงไม่กำหนด — รายงานใช้ `COALESCE(division_id, department_id, ministry_id)` แถวเหล่านี้จึงนับเป็นของ `department_id=2` (สำนักงานปลัดกระทรวงยุติธรรม) ตามขอบเขตของผู้ใช้ ไม่ใช่ fail-closed (fail-closed ใช้เฉพาะแถวที่ทั้งสามคอลัมน์เป็น NULL)
- [x] ปรับข้อความบนหน้า `/fiscal-code-reports` ตาม Q4
- [x] **งบสุทธิ (หมายเหตุเจ้าของข้อมูล)**: เพิ่มคอลัมน์ `net_budget = SUM(COALESCE(allocated_received,0) + COALESCE(transfer_in,0) - COALESCE(transfer_out,0))` (`BudgetCeilingGuard.php:65`) ใน `by-expense-category` คู่กับ `allocated_pba` โดยใช้ขอบเขตหน่วยงานเดียวกัน เปลี่ยนป้าย `allocated_pba` เป็น "งบตาม พ.ร.บ. (บาท)" และเพิ่ม "งบสุทธิ (บาท)"
