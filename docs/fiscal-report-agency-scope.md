# ขอบเขตสิทธิ์รายงานรหัสงบประมาณ — บันทึกสำหรับการยืนยันของเจ้าของข้อมูล

อ้างอิง issue #100, PR #101 และ issue #103 · ตรวจโค้ด `main` ที่ `dd389f1` · 18 ธันวาคม 2569

สถานะ: **รอเจ้าของข้อมูลยืนยัน** (ข้อ 5) เอกสารนี้บันทึกว่าลำดับขั้นสิทธิ์ในโค้ดวันนี้ทำงานอย่างไร และข้อมูลต้นทางรหัสงบระบุหน่วยงานอะไร เพื่อให้เจ้าของข้อมูลตรวจและลงนามในที่เดียว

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

ขอบเขตนี้กรอง **เฉพาะยอดเงิน `allocated_pba`** ใน `by-expense-category` (`FiscalCodeReportService.php:12-21`) อีกสามรายงาน (`by-activity`, `by-parent-rollup`, `by-agency`) นับจำนวนรหัสจาก `budget_categories` / `plans` และตรวจเพียงการเข้าสู่ระบบ ไม่กรองตามหน่วยงาน ([Controller:55-67](../src/Api/Controllers/FiscalCodeReportController.php#L55))

## 2. คอลัมน์หน่วยงานที่ใช้ตัดสินขอบเขต

โค้ดเลือกคอลัมน์แรกที่ไม่เป็น NULL ตามลำดับนี้ ([FiscalCodeReportService.php:12](../src/Services/FiscalCodeReportService.php#L12))

```
CAST(COALESCE(bli.section_id, bli.division_id, bli.department_id, bli.ministry_id) AS SIGNED)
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

## 4. สิ่งที่ยังไม่ตรงกันระหว่างข้อกำหนดกับโค้ด

- issue #100 เขียนว่า "กรองยอดใน `budget_line_items` ด้วย `department_id`" แต่โค้ดใช้ `COALESCE(section_id, division_id, department_id, ministry_id)` (ข้อ 2)
- รายงานนับรหัสอีกสามรายงานไม่ได้กรองตามหน่วยงาน (ข้อ 1)
- หน้า `/fiscal-code-reports` ยังแสดงคำอธิบายขอบเขตเดิมที่ยังไม่ระบุว่ายอดจัดสรรกรองตามหน่วยงาน

## 5. คำถามที่รอเจ้าของข้อมูลยืนยัน

- [ ] **Q1 ผู้ใช้ใดเห็นยอดใด**: ใช้กฎในข้อ 1 (admin/`scope_type = all` ที่มี `budget.view` เห็นทั้งหมด; grant `organization` เห็นเฉพาะหน่วยงานและลูกหลาน; ไม่มี grant เห็น 0) หรือไม่
- [ ] **Q2 คอลัมน์หน่วยงานที่ถือเป็นทางการ**: ใช้ `department_id` อย่างเดียวตาม #100 หรือใช้ลำดับ `COALESCE(section → division → department → ministry)` อย่างในโค้ดปัจจุบัน
- [ ] **Q3 ขอบเขตของอีกสามรายงาน**: `by-activity`, `by-parent-rollup`, `by-agency` ควรกรองตามหน่วยงานด้วยหรือไม่ (ปัจจุบันตรวจเพียงการเข้าสู่ระบบ)
- [ ] **Q4 คำอธิบายบนหน้ารายงาน**: ข้อความขอบเขตที่ต้องการให้แสดงบนหน้า `/fiscal-code-reports`

## 6. การลงนาม

| ผู้ยืนยัน | บทบาท | ผล (ยืนยัน / แก้ไข) | วันที่ |
| --- | --- | --- | --- |
|  | เจ้าของข้อมูล |  |  |
