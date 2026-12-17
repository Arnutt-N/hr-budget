# แผนงาน frontend: องค์ประกอบที่ใช้ร่วมและนำกลับมาใช้ซ้ำ

วันที่: 2026-12-13 · branch ที่เสนอ: `refactor/frontend-notify-and-row-actions` (แตกจาก `68adfef`)
ขอบเขต: `frontend/src` (38 หน้า, 21 component, 29 ไฟล์ queries, 29 ไฟล์ api, 46 spec) ไม่รวม backend

## 0. อ่านก่อน

**เป้าหมาย** รวมสิ่งที่ซ้ำกันให้เหลือจุดเดียว เพื่อให้หน้าจอทั้งระบบมีหน้าตาและพฤติกรรมเหมือนกัน และแก้จุดที่แสดงวันที่เป็น ค.ศ. ให้เป็น พ.ศ.

**วิธีสำรวจ** นับด้วย `grep` และสคริปต์ node บนไฟล์ `.vue`/`.ts` ที่ไม่ใช่เทสต์ ตัวเลขคือจำนวนข้อความที่ตรงรูปแบบ ไม่ใช่การวิเคราะห์ AST จึงอาจคลาดเคลื่อนเล็กน้อย

**ยังไม่ได้ทำ** ไม่ได้เปิดดูหน้าจอจริงในเบราว์เซอร์ ไม่ได้ตรวจการแสดงวันที่ในไฟล์ส่งออก (PDF, Excel, CSV) ที่ backend สร้าง ไม่ได้เทียบเนื้อหา api/queries ทีละไฟล์ ไม่ได้ตรวจ `types/` (27 ไฟล์), router, การเข้าถึง (accessibility) และข้อความภาษาไทยที่ซ้ำกัน

**ชนิดของรายการ** `ร่วมเต็ม` = รวมเป็นอันเดียวได้ · `ร่วมบางส่วน` = รวมแกนกลาง ส่วนที่ต่างกันเป็น prop/slot · `บั๊ก` = ผลลัพธ์ผิด ต้องแก้ ไม่ใช่แค่จัดระเบียบ

**ขนาดงาน** S = ไม่กี่ไฟล์ · M = ราว 5-15 ไฟล์ · L = 20 ไฟล์ขึ้นไป หรือแตะ data layer

## 1. สรุปรายการทั้งหมด

| ID | รายการ | หลักฐาน | ชนิด | ขนาด | เฟส |
|---|---|---|---|---|---|
| A1 | วันที่ "ข้อมูลสะสม ณ วันที่" แสดง ISO ค.ศ. | 6 ไฟล์ 7 จุด + ป้ายตัวเลือกวันที่ 2 จุด | บั๊ก | S | 1 — **เสร็จ (commit แยก)** |
| A2 | `completed_at` แสดงข้อความดิบ | SalaryRaisePage:174 | บั๊ก | S | 1 — **เสร็จ (commit แยก)** |
| A3 | `<InputText type="date">` แสดงตามภาษาเบราว์เซอร์ | 11 ช่อง ใน 8 ไฟล์ | บั๊ก (ต้อง spike) | M | 1 |
| A4 | `DatePicker` แสดงปี ค.ศ. | KpiActualEntryModal | บั๊ก (ต้อง spike) | S | 1 |
| A5 | `formatDate` ท้องถิ่น 3 ตัว ไม่ผ่าน `formatThaiDate` | 3 ไฟล์ | ร่วมเต็ม | S | 1 — **เสร็จ (commit แยก)** |
| B1 | `useNotify` (toast) | 142 จุด ใน 32 ไฟล์ | ร่วมเต็ม | L | 0 (เสร็จ) |
| B2 | `useAppConfirm` + `AppConfirmDialog` | 7 จุด + ลบ ~21 ไฟล์ | ร่วมเต็ม | — | เสร็จแล้ว |
| B3 | ขั้นตอนลบ (confirm → mutate → toast) | 21 ไฟล์ | ร่วมบางส่วน | M | 4 |
| B4 | ขั้นตอนฟอร์มใน Dialog (เปิด/แก้/บันทึก/ปิด) | 20 ไฟล์ | ร่วมบางส่วน | L | 4 |
| B5 | โรงงานสร้าง api + queries แบบ CRUD | 29+29 ไฟล์ | ร่วมบางส่วน | L | 5 |
| B6 | การแบ่งหน้าแบบ server | 8 ตาราง | ร่วมบางส่วน | M | 4 |
| B7 | ตัวเลือกปีงบประมาณและหน่วยงาน | 21 / 16 ไฟล์ | ร่วมบางส่วน | M | 4 |
| B8 | ค่าคงที่ปฏิทินไทย (เดือน, ไตรมาส) | 3+ ไฟล์ | ร่วมเต็ม | S | 2 |
| B9 | ป้ายสถานะ/สี (`Tag`) | 22 ไฟล์ 31 จุด, helper 4+ ตัว | ร่วมบางส่วน | M | 3 |
| B10 | จัดรูปแบบตัวเลข/เงิน/เปอร์เซ็นต์ | 9 ไฟล์ inline + 8 ฟังก์ชันท้องถิ่น | ร่วมเต็ม | S | 2 |
| B11 | `InputNumber` แบบเงิน/ปี/จำนวนเต็ม | ≥36 จุด ใน 11 หน้า | ร่วมเต็ม | M | 3 |
| C1 | `RowActions` (แก้ไข/ลบ) | 22 ลบ + 15 แก้ไข | ร่วมเต็ม | M | 0 (เสร็จ) |
| C2 | `AppDataTable` (กรอบตาราง + ค่าปริยาย) | 36 ตาราง, กรอบซ้ำ 22 ไฟล์ | ร่วมบางส่วน | M | 3 |
| C3 | `FormDialog` (ขนาด + ปุ่มท้าย) | 30 Dialog | ร่วมบางส่วน | M | 3 |
| C4 | `SurfaceCard` | 21 จุด ใน ~14 ไฟล์ | ร่วมเต็ม | S | 3 |
| C5 | สถานะว่าง/กำลังโหลด/ผิดพลาด | skeleton เขียนเอง 9 ไฟล์, empty เขียนเอง 4 ไฟล์ | ร่วมบางส่วน | M | 3 |
| C6 | `DataSourceNotice` (ป้ายข้อมูลสะสม) | 5 ไฟล์ | ร่วมเต็ม | S | 1 |
| C7 | สไตล์ข้อความ (หัวข้อ, ข้อความช่วย, หัวตาราง) | ≥6 รูปแบบซ้ำ | ร่วมบางส่วน | M | 6 |
| C8 | แถวตัวกรองและกริดฟอร์ม | ≥4 รูปแบบซ้ำ | ร่วมบางส่วน | M | 6 |
| C9 | ปุ่มหลักที่เขียน class เอง | 7 จุด ใน 4 ไฟล์ | ร่วมเต็ม | S | 3 |
| C10 | ธีมกราฟ (สี + ตัวเลือก) | 6 component, hex 92 ค่า | ร่วมเต็ม | M | 2 |
| C11 | สีนอก token (palette มาตรฐานของ Tailwind) | 106 จุด vs token 464 จุด | ร่วมบางส่วน | M | 6 |
| D1 | ตัวช่วยเทสต์ (mock toast/confirm/pinia) | 8 / 6 / 13 spec | ร่วมเต็ม | S | 7 |
| E1 | ไฟล์ขยะใน `frontend/` | 3 โฟลเดอร์ว่างชื่อแปลก (ลบแล้ว) + stackdump ที่ git ignore (เก็บไว้) | งานเก็บกวาด | S | 0 — **เสร็จ** |

## 2. กลุ่ม A: วันที่ต้องแสดงเป็น พ.ศ.

หลักการ: **แสดงผลเป็น พ.ศ. ส่งให้ API เป็น ISO ค.ศ. (`YYYY-MM-DD`) เสมอ** ส่วนปีงบประมาณเป็นเลข พ.ศ. อยู่แล้ว (`fiscal_year.current = 2570` ใน AGENTS.md) จึงไม่ต้องแปลง

ตัวช่วยที่มีอยู่: `lib/date.ts` → `formatThaiDate()` ใช้ dayjs + `buddhistEra` ได้รูปแบบ `12 มิ.ย. 2569` ใช้อยู่ 12 ไฟล์ (26 จุด) ทำงานถูกต้อง

### A1 ข้อมูลสะสม ณ วันที่ (บั๊ก, ชัดเจน)
ข้อความ `ข้อมูลสะสม ณ วันที่ {{ asOfDate }}` พิมพ์ค่าดิบ `as_of_date` (เช่น `2026-12-12`) ตรงๆ
- `BudgetExecutionPage.vue:208`, `DashboardPage.vue:171`, `KpiDashboardPage.vue:134`, `PlanVsActualPage.vue:310`, `QuarterlyPlanPage.vue:309`
- `AnalyticsPage.vue:159` และ `:164` (สองข้อความที่ประกอบสตริงใน script)

แก้: ครอบด้วย `formatThaiDate()` ทำพร้อม C6 เพื่อให้แก้ที่เดียว ต้องแก้เทสต์ที่ยืนยันข้อความเดิม (ถ้ามี)

### A2 วันที่เสร็จของ SalaryRaise (บั๊ก)
`SalaryRaisePage.vue:174` แสดง `data.completed_at ?? '—'` เป็นข้อความดิบ แก้ด้วยฟังก์ชันวันที่+เวลา (ดู A5)

### A3 ช่องวันที่แบบ `type="date"` (บั๊ก, ต้องทำ spike ก่อน)
11 ช่องใน 8 ไฟล์: AllowanceTypeListPage:340, FiscalYearListPage:222,233, PersonnelAllowancePage:189, PersonnelAssignmentPage:156, PersonnelBudgetPolicyPage:181, PositionListPage:562,626,759, SalaryScaleListPage:211, VacancyRecruitmentPage:184

ช่องแบบ native แสดงปีตามภาษาของเบราว์เซอร์/ระบบปฏิบัติการ จึงเป็น ค.ศ. ได้ และโค้ดบังคับให้เป็น พ.ศ. ไม่ได้ **ยังไม่ได้ตรวจว่า Chrome บนเครื่องผู้ใช้แสดงอย่างไร ต้องดูในเบราว์เซอร์จริงยืนยันก่อนลงมือ**

ตัวเลือก (ต้องเลือกหลัง spike):
1. component `ThaiDateInput` ที่รับ/ส่งค่า ISO แต่แสดงช่องกรอก `วว/ดด/ปปปป` เป็น พ.ศ. พร้อม validate (คุมเองทั้งหมด)
2. PrimeVue `DatePicker` ที่ครอบให้แสดงปีเป็น พ.ศ. (**ยังไม่ได้ตรวจ**ว่า PrimeVue 4.5.5 รองรับผ่าน `dateFormat`/slot หรือไม่ ต้องอ่านเอกสารก่อน)
3. คง native แล้วแสดงข้อความ พ.ศ. ใต้ช่อง (ถูกสุด แต่ตัว control ยังเป็น ค.ศ.)

### A4 DatePicker ใน KpiActualEntryModal (บั๊ก, spike เดียวกับ A3)
`KpiActualEntryModal.vue:135` ใช้ `date-format="dd/mm/yy"` ปีที่แสดงเป็น ค.ศ. ทั้งในช่องและหัวปฏิทิน ใช้ผลของ spike A3

### A5 ฟังก์ชันวันที่ท้องถิ่น 3 ตัว
`ApprovalChainPanel.vue:66`, `RequestDetailPage.vue:39`, `NotificationListPage.vue:46` เรียก `toLocaleDateString('th-TH')`/`toLocaleString('th-TH')` เอง ปกติให้ พ.ศ. แต่ขึ้นกับ ICU ของเบราว์เซอร์ และรูปแบบไม่ตรงกับ `formatThaiDate` (มีเวลา ต่างกัน 3 แบบ)
แก้: เพิ่ม `formatThaiDateTime()` ใน `lib/date.ts` แล้วลบฟังก์ชันท้องถิ่น

### กันไม่ให้กลับมา
- เทสต์ใน `lib/__tests__/date.spec.ts`: วันที่คงที่ต้องได้ปี `25xx` ทั้งแบบมี/ไม่มีเวลา
- เทสต์ตรวจโค้ด: ห้ามมี `toLocaleDateString`, `toLocaleString(` กับวันที่, หรือ `{{ ...as_of_date }}` นอก `lib/date.ts`

### ยังไม่ได้ตรวจ
วันที่ในไฟล์ส่งออกที่ backend สร้าง (PDF/Excel/CSV) และป้ายแกนกราฟที่เป็นวันที่ ให้เพิ่มเป็นงานตรวจแยก

## 3. กลุ่ม B: ตัวช่วยตรรกะ (composable / lib)

### B1 `useNotify` (เสร็จแล้ว ยังไม่ commit)
- สถานะ: สร้าง `composables/useNotify.ts` + เทสต์ 9 ข้อ ย้ายจุดเรียกครบ 32 ไฟล์ (129 จุดด้วยสคริปต์ที่ตรงเป๊ะ + 16 จุดแก้ด้วยสคริปต์ที่ตรวจจำนวน) ไม่เหลือ `useToast` หรือ `toast.add` นอก `useNotify.ts` · `npm run verify` ผ่าน
- ข้อควรรู้: `error(summary)` ที่ไม่ส่ง cause/fallback จะไม่มี detail line (ใช้กับข้อความตรวจสอบฟอร์ม) และส่งข้อความสำเร็จรูปเป็น `cause` แบบ string ได้
- หลักฐาน: 142 จุด `toast.add` ใน 32 ไฟล์ · สำเร็จ 3 วินาที 73 จุด · ผิดพลาด 5 วินาที 67 จุด · นอกแบบ 2 จุด (6 วินาที `RequestCreatePage`, 4 วินาที `DocumentVaultPage`) · ประโยค `e instanceof Error ? e.message : 'เกิดข้อผิดพลาด'` ซ้ำ 74 ครั้ง
- API: `success(summary, detail?)`, `warn(summary, detail?)`, `error(summary, cause?, fallback?)` ใช้ `lib/errorMessage.ts` ที่มีอยู่ (ข้อความว่างจะใช้ข้อความสำรอง ต่างจากเดิมเล็กน้อย)
- กฎเวลาแสดง: สำเร็จ 3 วินาที (ถ้ามี detail 5 วินาที) · เตือน/ผิดพลาด 5 วินาที
- ที่จะเปลี่ยนจริง: `DocumentVaultPage` 4→5 วินาที, `RequestCreatePage` 6→5 วินาที, `ComputeBudgetPage` (สำเร็จ 5 วินาทีไม่มี detail) ย้ายจำนวนไปเป็น detail เพื่อคงเวลา 5 วินาที
- วิธีย้าย: สคริปต์ย้ายรูปแบบที่ตรงเป๊ะ ที่เหลือแก้มือ แล้วใช้ `vue-tsc` จับตัวแปร `message` ที่ลบแล้ว
- เสร็จเมื่อ: ไม่เหลือ `toast.add` นอก `useNotify.ts` และ `npm run verify` ผ่าน

### B3 ขั้นตอนลบ
21 ไฟล์เรียก `confirmDelete({ message, accept })` แล้วเขียน try/mutate/toast สำเร็จ/toast ผิดพลาดซ้ำ
แนวทาง: `useDeleteAction()` รับ `{ message, run, successMessage, failureTitle }` ทำหลัง B1 เพราะใช้ `useNotify`

### B4 ขั้นตอนฟอร์มใน Dialog
`showDialog` เป็นชื่อ `v-model:visible` 20 ครั้ง · `openCreate` 20 ไฟล์ · `openEdit` 15 ไฟล์ · `saving` 21 ไฟล์ · บล็อก `onSave` (สร้าง/แก้ → toast → ปิด) เหมือนกัน
แนวทาง: `useFormDialog()` คืน `visible`, `editingId`, `isEditing`, `title`, `open(item?)`, `close()` ส่วน schema ของ vee-validate และ `resetForm` อยู่ที่หน้า ย้ายทีละหน้า เริ่มจากหน้าตรงแบบ (Division, TargetType, Plan)
ความเสี่ยง: ปานกลาง ต้องไม่ทำให้ลำดับ reset/เปิด Dialog เปลี่ยน

### B5 โรงงานสร้าง api + queries แบบ CRUD
- `queries/` 29 ไฟล์ 2,795 บรรทัด · `onSuccess: () => qc.invalidateQueries({ queryKey: QUERY_KEY })` ซ้ำ 26 ครั้ง · 22 ไฟล์ใช้ `useMutation`
- `api/` มี 5 ไฟล์ขนาด 23 บรรทัดเท่ากัน (divisions, organizations, plans, targets, targetTypes) น่าจะเป็นโครงเดียวกัน **ยังไม่ได้เทียบเนื้อหาทั้ง 5 ไฟล์**
- แนวทาง: `createCrudApi('/divisions')` และ `createCrudQueries(...)` เฉพาะ resource ที่เป็น CRUD ล้วน ส่วนที่มีตรรกะเฉพาะ (budgetDocuments, personnel, kpi) ไม่แตะ
- เสี่ยงที่สุดในแผน (generic type) และได้ผลน้อยกว่า C1-C3 ต่อความพยายาม จึงวางไว้ท้าย และให้ผู้ใช้ตัดสินใจก่อนทำ

### B6 การแบ่งหน้าแบบ server
8 ตารางใช้ชุด prop เดียวกัน (`lazy`, `first`, `rows`, `total-records`, `paginator`, `@page`) ตารางอื่นแบ่งหน้าฝั่ง client 20 หน้า
แนวทาง: `useServerPagination()` และให้ `AppDataTable` (C2) รับ

### B7 ตัวเลือกปีงบประมาณและหน่วยงาน
`useFiscalYear*` อยู่ 21 ไฟล์ · สร้าง `yearOptions` เอง 16 ไฟล์ · `selectedYear` 11 ไฟล์ · `useOrganization*` 16 ไฟล์ · `orgOptions` 10 ไฟล์ · `selectedOrg` 7 ไฟล์
แนวทาง: `useFiscalYearSelect()` (ตัวเลือก + ค่าเริ่มต้นเป็นปีปัจจุบัน) และ `OrganizationSelect`
**ต้องอ่านโค้ดทั้ง 16 ไฟล์ก่อนออกแบบ** เพราะยังไม่ทราบว่าค่าเริ่มต้นและการกรองเหมือนกันหรือไม่

### B8 ค่าคงที่ปฏิทินไทย
`QUARTER_MONTHS` ซ้ำใน `AnalyticsPage.vue:72` และ `DashboardPage.vue:105` (**ยังไม่ได้เทียบว่าค่าเหมือนกัน**) · ตัวเลือกไตรมาสใน `KpiDashboardPage.vue:31` · `MONTH_LABELS`/`MONTH_OPTIONS` อยู่ใน `types/disbursement`
แนวทาง: `lib/thaiCalendar.ts` รวมเดือน ไตรมาส และเดือนในแต่ละไตรมาสของปีงบประมาณ

### B9 ป้ายสถานะ/สี
`<Tag>` 31 จุดใน 22 ไฟล์ · helper แยก: `statusTagSeverity` (Commitments), `statusOf` (FiscalYear), `roleSeverity` (UserList), `activeSeverity` (lib/rbac), ตารางใน KpiDashboard, Commitments, QuarterlyPlan · `StatusBadge` ใช้เฉพาะสถานะคำขอ (2 ไฟล์)
แนวทาง: `StatusTag` รับ map `{ value → { label, severity } }` เป็น prop และรวม helper กลางใน `lib/status.ts` ต้องเทียบสีของแต่ละที่ก่อนว่าตั้งใจต่างกันหรือไม่

### B10 จัดรูปแบบตัวเลข/เงิน
`lib/format.ts` มี `formatBaht`, `numberFormats` (`baht`, `bahtPlain`, `compact`) มี 13 ไฟล์ใช้ แต่ยังมี `toLocaleString('th-TH')` เขียนเอง ใน AllowanceType (2), ComputeBudget (2), DisbursementWizard (1), PersonnelAllowance (1), PositionList (2), RequestDetail (3), SalaryScale (2), ItemEditor (1) และฟังก์ชันท้องถิ่น `formatPercent` (BudgetExecution, PlanVsActual), `formatPba`, `formatMoney` (DisbursementWizard), `formatCents`/`formatAmount` (ItemEditor)
แนวทาง: ย้ายเข้า `lib/format.ts` (เพิ่ม `formatPercent`) แล้วลบตัวท้องถิ่น ต้องระวังจุดที่ `formatPercent` สองตัวรับพารามิเตอร์ต่างกัน

### B11 `InputNumber`
ชุด prop ซ้ำ: `:min=1 :use-grouping=false` 8 ครั้ง · `:min=0 :max-fraction-digits=2` (เงิน) 8+ ครั้ง · ช่วงปี `:min=2500 :max=2600` 4 ครั้ง (ค่าปีฮาร์ดโค้ด)
แนวทาง: `MoneyInput`, `YearInput` (ช่วงปีมาจากค่าคงที่เดียว) และ `IntegerInput`

## 4. กลุ่ม C: component และสไตล์

### C1 `RowActions` (เสร็จแล้ว ยังไม่ commit)
สถานะ: สร้าง `components/RowActions.vue` + เทสต์ 6 ข้อ ย้ายแล้ว 18 ไฟล์ (คู่แก้ไข+ลบ 10 จุด, ลบอย่างเดียว 6, แก้ไขอย่างเดียว 1, มีปุ่มนำหน้าผ่าน slot `before` 3) · ที่ตั้งใจไม่ย้าย 3 จุด: `DisbursementListPage` (คอลัมน์จัดกลาง), `RoleListPage` (ปุ่มมีไอคอนและเงื่อนไข), `CategoryItemsPanel` (สลับกับปุ่มกู้คืน) · ผลข้างเคียง: `KpiManagePage` 2 จุดเคยใช้ `gap-2` ตอนนี้เป็น `gap-1` เหมือนที่อื่น · ยังไม่ได้ดูหน้าจอจริง

รายละเอียดเดิมก่อนทำ:
ปุ่ม "ลบ" 22 ปุ่ม และ "แก้ไข" 15 ปุ่ม แบ่งเป็น
- คู่แก้ไข+ลบ 15 จุด (กรอบ `flex justify-end gap-1` 8 จุด, `gap-2` 2 จุดใน KpiManage)
- มีปุ่มอื่นนำหน้า 4 จุด: FiscalYear (ตั้งเป็นปีปัจจุบัน), PositionList (สิทธิ์, เวอร์ชัน), UserList (ไอคอน Shield), CategoryItemsPanel (สลับโหมด)
- ลบอย่างเดียว 7 จุด (AllowanceType, PersonnelAllowance, PersonnelAssignment, SalaryScale, Vacancy, PositionList, DisbursementList ซึ่งอยู่คอลัมน์จัดกลาง)
- แบบมีไอคอน+`v-if` 1 จุด (RoleListPage)

ข้อเสนอ: `RowActions.vue` มี prop `showEdit`, `showDelete` (ค่าปริยาย true), slot `before`, event `edit`/`delete`, กรอบ `flex justify-end gap-1` ตัวเดียว (ทำให้ `gap-2` ใน KpiManage กลับมาเป็นแบบเดียวกัน)
ที่ยังไม่ย้าย: RoleListPage (ปุ่มมีไอคอนและเงื่อนไข) และ DisbursementList (จัดกลาง) ตัดสินหลังเห็นผลของ 35 จุดที่เหลือ

### C2 `AppDataTable`
36 ตาราง ใน 30 หน้า · คลาสกรอบ `overflow-hidden rounded-lg border border-dark-border shadow` ซ้ำ 22 ครั้งใน 22 ไฟล์ · `data-key="id"` ซ้ำเกือบทุกตาราง · ขนาดตัวอักษรต่างกัน (`text-sm` / `text-xs` / `size="small"`)
แนวทาง: ครอบ PrimeVue `DataTable` ให้มีกรอบ ค่าปริยาย `data-key="id"` และรับ pagination ของ B6 ข้อแลกเปลี่ยน: เสียความยืดหยุ่นของ prop ถ้า passthrough ไม่ดี ให้ทางเลือกเป็นตั้งค่ากลางผ่าน PrimeVue `pt` ใน `main.ts`

### C3 `FormDialog`
30 `<Dialog>` · ความกว้าง: `max-w-md` 18, `max-w-2xl` 5, `max-w-3xl` 4, `max-w-4xl` 1, `max-w-lg` 1, `max-w-sm` 1 · ปุ่มท้าย "ยกเลิก" แบบ `secondary text` 21 ครั้ง แต่ 2 จุดเป็น `text` ล้วน · **ไม่มี Dialog ใดตั้ง `:breakpoints`** (กล่องยืนยันตั้งแล้ว) จึงยังไม่ได้ตรวจบนจอเล็ก
แนวทาง: prop `size` (`sm | md | lg | xl`) แปลงเป็นความกว้างตัวเดียว ปุ่ม ยกเลิก/บันทึก มาตรฐาน พร้อมสถานะ `saving` และ slot ท้ายสำหรับกรณีพิเศษ

### C4 `SurfaceCard`
`rounded-xl border border-dark-border bg-dark-card p-5 shadow-sm` 9 ครั้ง/7 ไฟล์ · แบบ `p-2` 8 ครั้ง/6 ไฟล์ · แบบ `mb-6 ... p-6 shadow` 4 ครั้ง · แนวทาง: prop `padding` (`none | sm | md | lg`)

### C5 สถานะว่าง กำลังโหลด ผิดพลาด
- ผิดพลาด: `QueryErrorState` ใช้ 37 ไฟล์ (ดี)
- ว่าง: `ListEmptyState` ใช้ 28 ไฟล์ แต่เป็นแค่ `<p>` เปล่า ส่วนอีก 4 ไฟล์ (AnalyticsPage, BudgetExecutionPage, MtefOverviewPage, PlanVsActualPage) เขียนกล่องมีกรอบเองซ้ำ 6 ครั้ง
- กำลังโหลด: ไม่มีการใช้ `<Skeleton>` ของ PrimeVue เลย มี `animate-pulse` เขียนเอง 9 ไฟล์
แนวทาง: `EmptyState` (variant `inline | bordered`) และ `SkeletonBlock` (prop ความสูง)

### C6 `DataSourceNotice`
ป้ายสีฟ้า `rounded-full border border-sky-800 bg-sky-950/50 ...` ซ้ำ 5 ครั้งใน 5 ไฟล์ และข้อความ "ข้อมูลสะสม ณ วันที่" 7 จุด (ตรงกับ A1)
แนวทาง: component รับ `asOfDate` และแปลงเป็น พ.ศ. ภายใน ทำพร้อม A1

### C7 สไตล์ข้อความ
ซ้ำ: `text-sm font-medium text-dark-muted` 6, `mt-1 text-sm text-dark-muted` 6, `text-2xl font-bold text-white` 5, `text-lg font-semibold text-white` 5, `mb-4 text-base font-semibold text-white` 4, หัวตารางที่เขียนเอง `px-3 py-2 text-left text-xs font-medium text-dark-muted` 6 (+ แบบชิดขวา 5)
แนวทาง: **ต้องเลือก** ระหว่าง component เล็ก (`SectionTitle`, `HintText`) กับคลาสใน `@layer components` ของ Tailwind แนะนำคลาส เพราะไม่มีพฤติกรรม

### C8 แถวตัวกรองและกริดฟอร์ม
`flex flex-wrap items-center gap-3` 10 ครั้ง/9 ไฟล์ · `flex flex-wrap items-end justify-between gap-4` 4 · กริดฟอร์ม `grid grid-cols-1 gap-4 sm:grid-cols-2` 6 และ `sm:grid-cols-3` 5 · แนวทาง: คลาสร่วม (`.filter-row`, `.form-grid-2`) หรือ component `FilterBar`/`FormGrid` ตัดสินพร้อม C7

### C9 ปุ่มหลักที่เขียน class เอง
`rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50` 7 ครั้งใน 4 ไฟล์ (QueryErrorState, DisbursementWizard ×4, RequestCreate, RequestEdit) แทน PrimeVue `Button` แนวทาง: เปลี่ยนเป็น `Button` เดียวกับที่เหลือของระบบ (ต้องดูว่าตั้งใจให้ต่างหรือไม่)

### C10 ธีมกราฟ
6 component กราฟ (`ComparisonChart`, `ForecastChart`, `GroupedBarChart`, `HorizontalBarChart`, `MonthlyExpenditureChart`, `RequestApprovalChart`) ฮาร์ดโค้ดสี hex รวม 92 ค่า (รวม 3 ไฟล์อื่น) ค่าที่ซ้ำ: `#334155` 28 ครั้ง (= `dark-border`), `#94a3b8` 16 ครั้ง (= `dark-muted`), `#cbd5e1`, `#f1f5f9` (= `dark-text`), `#1e293b` (= `dark-card`) · `lib/chart.ts` มีแค่การ re-export ตัวจัดรูปแบบ
แนวทาง: `lib/chartTheme.ts` เก็บสีจาก token และตัวสร้างตัวเลือกร่วม (grid, ticks, tooltip, legend) ไม่เปลี่ยนหน้าตา

### C11 สีนอก token
token `dark-*` ใช้ 464 จุด แต่ palette มาตรฐานของ Tailwind ใช้ 106 จุด เช่น `text-red-400` 16 จุดใน 12 ไฟล์, `bg-slate-800` 12, `text-red-300` 10, `text-amber-300` 6
แนวทาง: เพิ่มสีเชิงความหมาย (`danger`, `warn`, `success`) ใน `tailwind.config.ts` แล้วค่อยแทนที่ ต้องดูทีละจุดว่าเป็นข้อความ error ในฟอร์ม (ควรอยู่ใน `FormField`) หรือสีตกแต่ง

## 5. กลุ่ม D และ E

### D1 ตัวช่วยเทสต์
spec 46 ไฟล์ · mock `primevue/usetoast` 8 ไฟล์ · mock `primevue/useconfirm` 6 ไฟล์ · `createPinia` 13 ไฟล์ · แนวทาง: `src/test/` มี `mockPrimeVueServices()` และตัวช่วย mount ทำหลัง B1 เพราะ mock ของ toast จะเปลี่ยนรูป

### E1 ไฟล์ขยะ
มีไฟล์ขนาด 0 ไบต์ 3 ไฟล์ใน `frontend/` ชื่อ `.exe`, `-c`, `npm run typecheck && npm run build` และ `bash.exe.stackdump` (538 ไบต์, ถูก ignore แล้ว) น่าเกิดจากคำสั่ง shell ที่พิมพ์ผิด ยังไม่ได้ลบ ขอให้ผู้ใช้ยืนยัน

## 6. ลำดับเฟส

| เฟส | เนื้อหา | หมายเหตุ |
|---|---|---|
| 0 | B1 `useNotify` · C1 `RowActions` (**เสร็จทั้งคู่ commit แล้ว: afe81fd, 9c0dd52**) · E1 เก็บกวาด (**เสร็จ**) | ผู้ใช้สั่งให้ทำแล้ว |
| 1 | กลุ่ม A (A1, A2, A5, C6 ก่อน; A3/A4 หลัง spike) | **บั๊กที่ผู้ใช้เห็น ทำก่อนการจัดระเบียบ** |
| 2 | B8 ปฏิทินไทย · B10 ตัวเลข · C10 ธีมกราฟ | ไม่เปลี่ยนหน้าตา ความเสี่ยงต่ำ |
| 3 | C2, C3, C4, C5, C9, B9, B11 | component ใหม่ ย้ายทีละหน้า |
| 4 | B3, B4, B6, B7 | ตรรกะ ต้องอ่านโค้ดทีละหน้า |
| 5 | B5 โรงงาน CRUD | ผู้ใช้ตัดสินใจก่อน |
| 6 | C7, C8, C11 สไตล์และ token | ต้องเลือกแนวทางก่อน |
| 7 | D1 ตัวช่วยเทสต์ | หลัง B1 |

## 7. เกณฑ์ผ่านของทุกเฟส
1. `npm run verify` (ตั้ง `VITE_BASE=/` ก่อนเสมอ ไม่เช่นนั้น build จะเขียนทับ `public/app`) ต้อง exit 0
2. `git status --porcelain -- public/app` ต้องว่าง
3. ทุก component/composable ใหม่มีเทสต์ที่ล้มได้จริง (ลองทำให้ล้มก่อนแล้วจึงยอมรับ)
4. ย้ายทีละหน้า คอมมิตแยกตามเฟส ไม่ push ไม่ merge โดยไม่ได้รับอนุมัติ
5. เฟสที่แตะหน้าจอ (1, 3, 6) ต้องเปิดดูในเบราว์เซอร์ที่ความกว้าง 1440, 768 และ 375 พิกเซล **ยังไม่เคยทำในงานนี้**

## 8. สิ่งที่ผู้ใช้ต้องตัดสิน
1. **A3/A4** ใช้วิธีไหนกับช่องกรอกวันที่ พ.ศ. (ดูตัวเลือก 1-3 ในหัวข้อ A3) หลัง spike
2. **C7/C8** สไตล์ข้อความและเลย์เอาต์ใช้คลาส `@layer components` หรือ component
3. **B5** ทำโรงงาน CRUD หรือไม่ (เสี่ยงที่สุด ได้ผลน้อยกว่าเฟสอื่น)
4. **E1** ลบไฟล์ขยะ 3 ไฟล์ได้หรือไม่
5. ย้ายงานนี้ไปอยู่ branch ใหม่ `refactor/frontend-notify-and-row-actions` (สร้างแล้ว) และคอมมิตแยกจาก PR 03 หรือไม่
