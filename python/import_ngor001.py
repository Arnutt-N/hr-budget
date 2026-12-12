#!/usr/bin/env python3
"""Reader/validator for the ง.001 (3.1) personnel-budget request workbook.

Separate from the P4 importer (import_p4_template.py) — different template,
different fiscal years: request year 2571, back-reference years 2569/2570.
No DB writes: this tool only parses, validates, and prints a per-sheet
cell map (input cells, formula count, unit, rounding, gated flag).

Usage (from repo root): python import_ngor001.py path.xlsx
"""
from __future__ import annotations

import argparse
import re
import sys
from dataclasses import dataclass, field
from pathlib import Path

import openpyxl

sys.stdout.reconfigure(encoding="utf-8")

REQUEST_YEAR = 2571
BACK_REF_YEARS = (2569, 2570)
YEAR_RE = re.compile(r"(?<!\d)(2569|2570|2571)(?!\d)")
LISTS_SHEET = "Lists"  # never required; ignored when present (unlike P4)


@dataclass(frozen=True)
class SheetSpec:
    key: str
    tokens: tuple[str, ...]  # all substrings must appear in the trimmed name
    group: str
    unit: str
    decimals: int
    permission_gated: bool  # True = rows identify a person; needs permission
    include_in_totals: bool


# ponytail: sheet tokens/gated flags are assumed from the 3.1 sheet-group list
# (no real template in repo yet). Confirm against the real file, then tighten
# tokens to exact cell ranges per sheet.
SHEET_SPECS: tuple[SheetSpec, ...] = (
    SheetSpec("example_1_1", ("ตัวอย่าง",), "example", "บาท/เดือน", 2, False, False),
    SheetSpec("frame_detail", ("กรอบอัตรา", "รายละเอียด"), "frame_detail", "คน", 0, True, True),
    SheetSpec("retiree_names", ("รายชื่อ",), "retiree_names", "คน", 0, True, True),
    SheetSpec("salary_1_1", ("1.1", "เงินเดือน"), "salary", "บาท/เดือน", 2, True, True),
    SheetSpec("salary_1_2", ("1.2", "เงินเดือน"), "salary", "บาท/เดือน", 2, True, True),
    SheetSpec("salary_1_3", ("1.3", "เงินเดือน"), "salary", "บาท/เดือน", 2, True, True),
    SheetSpec("salary_1_4", ("1.4", "เงินเดือน"), "salary", "บาท/เดือน", 2, True, True),
    SheetSpec("wage_2_1", ("2.1", "ค่าจ้าง"), "wage", "บาท/เดือน", 2, True, True),
    SheetSpec("wage_2_2", ("2.2", "ค่าจ้าง"), "wage", "บาท/เดือน", 2, True, True),
    SheetSpec("wage_3", ("ค่าจ้างชั่วคราว",), "wage", "บาท/เดือน", 2, True, True),
    SheetSpec("gov_employee_4_1", ("4.1",), "gov_employee", "บาท/เดือน", 2, True, True),
    SheetSpec("gov_employee_4_2", ("4.2",), "gov_employee", "บาท/เดือน", 2, True, True),
    SheetSpec("summary", ("สรุป",), "summary", "บาท", 2, False, True),
    SheetSpec("detail", ("รายละเอียด",), "detail", "บาท", 2, False, True),
    SheetSpec("disbursement70", ("เบิกจ่าย70",), "disbursement70", "บาท", 2, False, True),
    SheetSpec("frame", ("กรอบอัตรา",), "frame", "คน", 0, False, True),
    SheetSpec("retirement", ("เกษียณ",), "retirement", "คน", 0, False, True),
    SheetSpec("manpower", ("อัตรากำลัง",), "manpower", "คน", 0, False, True),
    SheetSpec("attachments", ("เอกสารแนบ",), "attachments", "รายการ", 0, False, True),
)


@dataclass(frozen=True)
class SheetSnapshot:
    key: str
    original_name: str  # preserved exactly as in the file
    group: str
    unit: str
    decimals: int
    permission_gated: bool
    include_in_totals: bool
    input_cells: int
    formula_cells: int
    numeric_total: float


@dataclass
class Ngor001Result:
    sheets: list[SheetSnapshot] = field(default_factory=list)
    missing_keys: list[str] = field(default_factory=list)
    unknown_sheets: list[str] = field(default_factory=list)
    years_found: set[int] = field(default_factory=set)
    errors: list[str] = field(default_factory=list)
    warnings: list[str] = field(default_factory=list)

    def sheet(self, key: str) -> SheetSnapshot | None:
        return next((s for s in self.sheets if s.key == key), None)

    @property
    def total_included(self) -> float:
        return round(sum(s.numeric_total for s in self.sheets if s.include_in_totals), 2)

    @property
    def formula_total(self) -> int:
        return sum(s.formula_cells for s in self.sheets)


def _match_spec(trimmed: str) -> SheetSpec | None:
    for spec in SHEET_SPECS:  # order matters: example/frame_detail first
        if all(t in trimmed for t in spec.tokens):
            return spec
    return None


def _scan_sheet(ws, spec: SheetSpec, original_name: str) -> tuple[SheetSnapshot, set[int]]:
    # ponytail: generic scan — sum every numeric input cell. Replace with
    # per-sheet cell ranges once the real 3.1 template layout is confirmed.
    inputs = formulas = 0
    total = 0.0
    years: set[int] = set()
    for row in ws.iter_rows():
        for cell in row:
            v = cell.value
            if v is None or v == "":
                continue
            if cell.data_type == "f":
                formulas += 1
                continue
            inputs += 1
            if isinstance(v, (int, float)):
                total += float(v)
            if isinstance(v, str):
                years.update(int(m.group(1)) for m in YEAR_RE.finditer(v))
            elif isinstance(v, (int, float)) and float(v).is_integer():
                years.update(int(m.group(1)) for m in YEAR_RE.finditer(str(int(v))))
    snap = SheetSnapshot(
        key=spec.key, original_name=original_name, group=spec.group,
        unit=spec.unit, decimals=spec.decimals,
        permission_gated=spec.permission_gated,
        include_in_totals=spec.include_in_totals,
        input_cells=inputs, formula_cells=formulas,
        numeric_total=round(total, spec.decimals),
    )
    return snap, years


def parse_workbook(path: str | Path) -> Ngor001Result:
    wb = openpyxl.load_workbook(path, read_only=True, data_only=False)
    try:
        return _parse_loaded(wb)
    finally:
        wb.close()


def _parse_loaded(wb) -> Ngor001Result:
    result = Ngor001Result()
    seen: dict[str, str] = {}
    for original in wb.sheetnames:
        if original.strip() == LISTS_SHEET:
            continue  # not required, not an unknown sheet
        spec = _match_spec(original.strip())  # trim only for matching
        if spec is None:
            result.unknown_sheets.append(original)
            continue
        if spec.key in seen:
            result.errors.append(
                f"ชีต '{original}' ซ้ำกับ '{seen[spec.key]}' — จับคู่ '{spec.key}' ได้แผ่นเดียว"
            )
            continue
        seen[spec.key] = original
        snap, years = _scan_sheet(wb[original], spec, original)
        result.sheets.append(snap)
        result.years_found |= years

    result.missing_keys = [s.key for s in SHEET_SPECS if s.key not in seen]
    if result.missing_keys:
        result.errors.append(
            f"ขาดชีต {len(result.missing_keys)} แผ่นจาก 19 ชีต: {', '.join(result.missing_keys)}"
        )
    if result.unknown_sheets:
        result.warnings.append(f"ชีตที่ไม่รู้จัก (ไม่รวมในแผนที่เซลล์): {', '.join(result.unknown_sheets)}")
    if REQUEST_YEAR not in result.years_found:
        result.errors.append(f"ไม่พบปีคำขอ {REQUEST_YEAR} ในไฟล์ — ใช้แบบ ง.001 ปี {REQUEST_YEAR}")
    missing_back = [y for y in BACK_REF_YEARS if y not in result.years_found]
    if missing_back:
        result.errors.append(f"ไม่พบปีย้อนหลัง {missing_back} ในไฟล์ (ต้องการ {list(BACK_REF_YEARS)})")
    return result


def main(argv=None) -> int:
    parser = argparse.ArgumentParser(description="ตรวจอ่านสมุดงาน ง.001 (19 ชีต, คำขอ 2571)")
    parser.add_argument("path", help="ไฟล์ xlsx แบบ ง.001")
    args = parser.parse_args(argv)
    if not Path(args.path).exists():
        print(f"ไม่พบไฟล์: {args.path}")
        return 2
    res = parse_workbook(args.path)
    print("=" * 72)
    print(f"ง.001 คำขอ {REQUEST_YEAR} (ย้อนหลัง {BACK_REF_YEARS[0]}/{BACK_REF_YEARS[1]})")
    print("=" * 72)
    for s in res.sheets:
        gate = " [permission-gated]" if s.permission_gated else ""
        excl = " [ไม่รวมยอด]" if not s.include_in_totals else ""
        print(f"  {s.key:18s} '{s.original_name}'{gate}{excl} "
              f"input={s.input_cells} formula={s.formula_cells} "
              f"หน่วย={s.unit} ปัด={s.decimals} ทศนิยม ยอด={s.numeric_total:g}")
    print(f"ยอดรวม (ไม่รวมชีตตัวอย่าง): {res.total_included:g} · สูตรรวม: {res.formula_total} เซลล์")
    for w in res.warnings:
        print(f"  ⚠ {w}")
    if res.errors:
        print()
        for e in res.errors:
            print(f"  ✗ {e}")
        return 1
    print("\nผ่านตรวจสอบ — ไม่มี Lists ก็อ่านได้")
    return 0


if __name__ == "__main__":
    sys.exit(main())
