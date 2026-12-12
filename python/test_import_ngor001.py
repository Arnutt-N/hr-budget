#!/usr/bin/env python3
"""Synthetic-workbook tests for import_ngor001.py — no real personnel data.

Run: python -B -m unittest discover -s python -p test_import_ngor001.py
"""
import sys
import tempfile
import unittest
from pathlib import Path

import openpyxl

sys.path.insert(0, str(Path(__file__).resolve().parent))
from import_ngor001 import (  # noqa: E402
    BACK_REF_YEARS,
    REQUEST_YEAR,
    SHEET_SPECS,
    parse_workbook,
)

# original names as HR saves them — note leading space on summary (kept verbatim)
SHEET_NAMES = [
    "สรุปคำขอ", "รายละเอียดโครงการ", "เบิกจ่าย70%", "กรอบอัตรากำลัง",
    "เกษียณอายุ", "เงินเดือน ค่าราชการ 1.1", "เงินเดือน 1.2 ขรก.",
    "เงินเดือน 1.3 ขรก.", "เงินเดือน 1.4 ขรก.", "ค่าจ้างประจำ 2.1",
    "ค่าจ้างประจำ 2.2", "ค่าจ้างชั่วคราว (ข้อ 3)", "พนักงานราชการ 4.1",
    "พนักงานราชการ 4.2", "ตัวอย่าง 1.1 เงินเดือน", "อัตรากำลังคน",
    "กรอบอัตรากำลัง รายละเอียด", "รายชื่อผู้เกษียณ", "เอกสารแนบ",
]


def build_workbook(with_lists=True, drop=(), pad_summary=True, years=True):
    """19-sheet synthetic workbook. Each sheet: A1=label, B2=input, C2=formula."""
    wb = openpyxl.Workbook()
    wb.remove(wb.active)
    names = list(SHEET_NAMES)
    if pad_summary:
        names[0] = " " + names[0] + "  "
    for i, name in enumerate(names):
        if i in drop:
            continue
        ws = wb.create_sheet(name)
        ws["A1"] = f"ปีงบประมาณ {REQUEST_YEAR}" if years else "แบบคำขอ"
        if years and i in (0, 4, 18):
            ws["A2"] = "อ้างอิง " + " และ ".join(str(y) for y in BACK_REF_YEARS)
        ws["B2"] = 100 * (i + 1)
        ws["C2"] = "=B2*2"
    if with_lists:
        ws = wb.create_sheet("Lists")
        ws["A1"] = "dropdown-source"
    return wb


def parse(wb):
    with tempfile.TemporaryDirectory() as d:
        p = Path(d) / "ngor001.xlsx"
        wb.save(p)
        return parse_workbook(p)


class Ngor001ParseTest(unittest.TestCase):
    def test_all_19_sheets_matched(self):
        res = parse(build_workbook())
        self.assertEqual(res.errors, [])
        self.assertEqual(len(res.sheets), 19)
        self.assertEqual(res.missing_keys, [])
        self.assertEqual({s.key for s in res.sheets}, {s.key for s in SHEET_SPECS})

    def test_trim_only_for_matching_original_preserved(self):
        res = parse(build_workbook(pad_summary=True))
        summary = res.sheet("summary")
        self.assertIsNotNone(summary)
        self.assertEqual(summary.original_name, " สรุปคำขอ  ")

    def test_no_lists_sheet_still_parses(self):
        res = parse(build_workbook(with_lists=False))
        self.assertEqual(res.errors, [])
        self.assertEqual(len(res.sheets), 19)

    def test_lists_sheet_not_unknown(self):
        res = parse(build_workbook(with_lists=True))
        self.assertEqual(res.unknown_sheets, [])

    def test_example_excluded_from_totals(self):
        res = parse(build_workbook())
        ex = res.sheet("example_1_1")
        self.assertFalse(ex.include_in_totals)
        all_sum = round(sum(s.numeric_total for s in res.sheets), 2)
        self.assertEqual(res.total_included, round(all_sum - ex.numeric_total, 2))
        self.assertGreater(ex.numeric_total, 0)  # example has data, just excluded

    def test_formula_cells_counted_not_summed(self):
        res = parse(build_workbook())
        self.assertEqual(res.formula_total, 19)
        s = res.sheet("summary")
        self.assertEqual(s.numeric_total, 100.0)  # B2 only; C2 formula not summed

    def test_permission_gated_sheets(self):
        res = parse(build_workbook())
        gated = {s.key for s in res.sheets if s.permission_gated}
        self.assertIn("retiree_names", gated)
        self.assertIn("salary_1_1", gated)
        self.assertIn("frame_detail", gated)
        self.assertNotIn("summary", gated)
        self.assertNotIn("example_1_1", gated)

    def test_unit_and_rounding_per_group(self):
        res = parse(build_workbook())
        self.assertEqual((res.sheet("summary").unit, res.sheet("summary").decimals), ("บาท", 2))
        self.assertEqual((res.sheet("salary_1_1").unit, res.sheet("salary_1_1").decimals), ("บาท/เดือน", 2))
        self.assertEqual((res.sheet("frame").unit, res.sheet("frame").decimals), ("คน", 0))
        self.assertEqual(res.sheet("wage_3").group, "wage")
        self.assertEqual(res.sheet("gov_employee_4_1").group, "gov_employee")

    def test_years_found(self):
        res = parse(build_workbook())
        self.assertEqual(res.years_found, {2569, 2570, 2571})

    def test_missing_request_year_is_error(self):
        res = parse(build_workbook(years=False))
        self.assertTrue(any(str(REQUEST_YEAR) in e for e in res.errors))

    def test_missing_backref_year_is_error(self):
        wb = build_workbook()
        wb["เกษียณอายุ"]["A2"] = None
        wb["เอกสารแนบ"]["A2"] = None
        wb[" สรุปคำขอ  "]["A2"] = None
        res = parse(wb)
        self.assertTrue(any("2569" in e for e in res.errors))

    def test_missing_sheet_reported(self):
        res = parse(build_workbook(drop=(18,)))  # drop attachments
        self.assertIn("attachments", res.missing_keys)
        self.assertEqual(len(res.sheets), 18)

    def test_unknown_sheet_warned_not_error(self):
        wb = build_workbook()
        wb.create_sheet("ชีต_extra")
        res = parse(wb)
        self.assertEqual(res.unknown_sheets, ["ชีต_extra"])
        self.assertEqual(res.errors, [])

    def test_duplicate_match_is_error(self):
        wb = build_workbook()
        wb.create_sheet("สรุปย่อ")
        res = parse(wb)
        self.assertTrue(any("ซ้ำ" in e for e in res.errors))


if __name__ == "__main__":
    unittest.main()
