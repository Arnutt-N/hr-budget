# -*- coding: utf-8 -*-
"""Tests for reading the budget report tables and turning them into snapshot rows.

Run from the repo root:
    python -B -m unittest discover -s python -p "test_budget_report_tables.py"

The pages are built from words with positions, the shape PyMuPDF returns, so no PDF
and no real amount is needed.
"""
import os
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
if HERE not in sys.path:
    sys.path.insert(0, HERE)

import budget_report_tables as report  # noqa: E402
import import_budget_snapshots as ibs  # noqa: E402
from province_offices import code_for  # noqa: E402

FILE = "12-เบิกจ่ายสะสม วันที่ 30 ก.ย. 69.pdf"
DATE = "2026-09-30"
UNIT_TITLE = "รายละเอียดงบประมาณที่ได้รับจัดสรร และการเบิกจ่าย"
ALLOCATE_TITLE = "รายละเอียดโอนจัดสรรให้หน่วยเบิกจ่าย"
ON_BEHALF_TITLE = "รายละเอียดโอนงบประมาณเบิกแทนกัน"
EDGES = [255, 313, 366, 428, 482, 538, 589, 646, 709, 768, 794, 819]
PLAIN_EDGES = EDGES[:2] + EDGES[3:]
PROV = "กองประสานราชการยุติธรรมจังหวัด"
LAW = "กองกฎหมาย"
HR = "กองบริหารทรัพยากรบุคคล"


def money(value):
    return "-" if value == 0 else f"{value:,.2f}"


def cells(pba=0, received=None, returned=0, transfer=0, disbursed=0, pending=0, po=0, plain=False):
    """The 12 (or 11) printed cells of a row that adds up."""
    received = pba if received is None else received
    net = received + returned + transfer
    used = disbursed + pending + po
    row = [pba, received, returned, transfer, net, disbursed, pending, po, used, net - used, 1, 1]
    if plain:
        del row[2]
    return [money(v) for v in row]


def page(number, title, unit, rows, plain=False):
    """rows: list of (name, printed cells or None)."""
    edges = PLAIN_EDGES if plain else EDGES
    words, y = [], 80.0

    def line(text, amounts=None):
        nonlocal y
        words.append((60.0, y, 180.0, y + 8, text))
        for edge, value in zip(edges, amounts or []):
            if isinstance(value, tuple):  # (sign, number): the sign stands apart
                words.append((edge - 50.0, y, edge - 47.0, y + 8, value[0]))
                value = value[1]
            if value is not None:
                words.append((edge - 4.0 * len(value) / 2, y, float(edge), y + 8, value))
        y += 13

    line(title)
    line(unit)
    line("แผนงาน/ผลผลิต/กิจกรรม/รายการ" + ("" if plain else " พรบ.โอนกลับ"))
    for name, amounts in rows:
        line(name, amounts)
    return report.page_from_words(number, words)


def total(**kwargs):
    return ("รวมงบประมาณทั้งสิ้น", cells(**kwargs))


def read(*pages, corrections=()):
    return ibs.entries_from_pages(FILE, list(pages), list(corrections))


def by_key(result):
    return {(e.key.code, e.key.holder, e.key.channel): e.amounts for e in result.entries}


class ColumnTests(unittest.TestCase):
    def test_returned_column_is_read_apart_from_the_transfer(self):
        result = read(page(1, UNIT_TITLE, LAW, [total(pba=1000, returned=-300, disbursed=200)]))
        amounts = by_key(result)[("OPS-LAW", None, None)]
        self.assertEqual((-300, 0), (amounts["act_returned"], amounts["transfer"]))
        self.assertEqual(500, amounts["remaining"])
        self.assertEqual([], result.issues)

    def test_header_without_the_returned_column_shifts_nothing(self):
        result = read(page(1, UNIT_TITLE, LAW, [
            total(pba=1000, disbursed=200, po=50, plain=True)], plain=True))
        amounts = by_key(result)[("OPS-LAW", None, None)]
        self.assertEqual((0, 200, 50), (
            amounts["act_returned"], amounts["disbursed"], amounts["po_commitment"]))

    def test_dash_is_zero_and_shifts_nothing(self):
        # H7: "-" in disbursed/pending/po means 0.0, not "skip to remaining".
        amounts = by_key(read(page(1, UNIT_TITLE, LAW, [total(pba=1000)])))[("OPS-LAW", None, None)]
        self.assertEqual((0, 0, 0, 1000), tuple(
            amounts[f] for f in ("disbursed", "pending", "po_commitment", "remaining")))

    def test_minus_sign_printed_apart_from_its_number(self):
        # Dec 2568 and Apr 2569: "-   5,749,094.00" is one negative amount.
        moved = cells(pba=1000, transfer=-400, disbursed=100)
        moved[3] = ("-", "400.00")
        result = read(
            page(1, UNIT_TITLE, LAW, [("รวมงบประมาณทั้งสิ้น", moved)]),
            page(2, UNIT_TITLE, "กองกลาง", [total(pba=1000, transfer=400)]),
        )
        self.assertEqual([], result.issues)
        self.assertEqual(-400, by_key(result)[("OPS-LAW", None, None)]["transfer"])


class NothingIsSkippedTests(unittest.TestCase):
    def test_new_table_without_a_total_row_is_counted(self):
        plan = ("แผนงาน : บูรณาการปฏิรูปกฎหมาย", cells(pba=300, disbursed=100))
        result = read(
            page(1, UNIT_TITLE, PROV, [plan, ("งบรายจ่ายอื่น", cells(pba=300, disbursed=100))]),
            page(2, UNIT_TITLE, PROV, [total(pba=700, disbursed=50)]),
        )
        agg = ibs.aggregate([result])
        self.assertEqual(1000, agg[ibs.Key("OPS-PROV", 2569, DATE)].amounts["allocated_pba"])

    def test_plan_already_inside_the_total_before_it_is_not_counted_twice(self):
        result = read(
            page(1, UNIT_TITLE, LAW, [
                total(pba=1000), ("แผนงาน : พื้นฐาน", cells(pba=700))]),
            page(2, UNIT_TITLE, LAW, [("แผนงาน : บูรณาการรัฐบาลดิจิทัล", cells(pba=300))]),
        )
        self.assertEqual(1000, sum(e.amounts["allocated_pba"] for e in result.entries))

    def test_unreadable_tables_are_reported(self):
        cases = {
            "no title": page(1, "ข้อความ", LAW, [total(pba=10)]),
            "unknown title": page(1, "รายละเอียดเงินทดรอง", LAW, [total(pba=10)]),
            "no total row": page(1, ALLOCATE_TITLE, PROV, [("งบลงทุน", cells(transfer=10))]),
        }
        good = page(9, UNIT_TITLE, "กองกลาง", [total(pba=1000)])
        for name, bad in cases.items():
            with self.subTest(name):
                self.assertEqual(1, len(read(good, bad).issues))

    def test_total_row_that_does_not_add_up_is_reported_and_not_stored(self):
        wrong = cells(pba=1000)
        wrong[4] = "600.00"
        result = read(page(1, UNIT_TITLE, LAW, [("รวมงบประมาณทั้งสิ้น", wrong)]))
        self.assertEqual(1, len(result.issues))
        self.assertEqual([], result.entries)

    def test_unknown_unit_is_reported(self):
        self.assertEqual(["หน่วยใหม่"], read(
            page(1, UNIT_TITLE, "หน่วยใหม่", [total(pba=1)])).unmatched)

    def test_heading_without_its_division_belongs_to_the_one_before(self):
        result = read(
            page(1, UNIT_TITLE, PROV, [total(pba=700)]),
            page(2, UNIT_TITLE, "ค่าใช้จ่ายส่วนกลาง", [total(pba=300)]),
        )
        self.assertIn(("OPS-PROV-CENTRAL", None, None), by_key(result))


class TransferTests(unittest.TestCase):
    def tables(self, moved=-500):
        return [
            page(1, UNIT_TITLE, PROV, [total(pba=1000, transfer=moved, disbursed=100)]),
            page(2, ON_BEHALF_TITLE, PROV, [
                ("รวมทั้งสิ้น", cells(transfer=500, disbursed=450)),
                ("- สยจ.ยะลา", cells(transfer=200, disbursed=200)),
                ("- สยจ.ยะลา", cells(transfer=100, disbursed=50)),
                ("ค่าจ้างเหมาของจังหวัดยะลา", cells(transfer=300, disbursed=250)),
            ]),
        ]

    def test_offices_are_split_and_the_rest_keeps_no_office(self):
        rows = by_key(read(*self.tables()))
        self.assertEqual(300, rows[("OPS-JP-YLA", "OPS-PROV", "on_behalf")]["transfer"])
        self.assertEqual(200, rows[(None, "OPS-PROV", "on_behalf")]["transfer"])
        self.assertEqual(550, sum(r["disbursed"] for r in rows.values()))

    def test_transfers_that_do_not_cancel_out_are_reported(self):
        self.assertEqual([], read(*self.tables()).issues)
        self.assertIn("ต้องเป็น 0", read(*self.tables(moved=-400)).issues[0])

    def test_offices_above_the_table_total_are_reported(self):
        table = page(1, ALLOCATE_TITLE, PROV, [
            ("รวมทั้งสิ้น", cells(transfer=100, disbursed=100)),
            ("- สยจ.ยะลา", cells(transfer=100, disbursed=300)),
        ])
        self.assertIn("มากกว่ายอดรวม", read(table).issues[0])

    def test_personnel_of_the_provinces_is_moved_out_of_the_central_row(self):
        plan = ("แผนงาน : พัฒนาบุคลากรภาครัฐ", None)
        rows = by_key(read(
            page(1, UNIT_TITLE, HR, [total(pba=1000, transfer=-50, disbursed=900), plan]),
            page(2, UNIT_TITLE, HR, [
                total(transfer=50, disbursed=50), plan,
                ("สำนักงานยุติธรรมจังหวัดเชียงใหม่", cells(transfer=50, disbursed=50))]),
        ))
        self.assertEqual({
            ("OPS-HR-PERSONNEL", None, None),
            ("OPS-JP-CMI", "OPS-HR-PERSONNEL", "allocate"),
        }, set(rows))


class ProvinceNameTests(unittest.TestCase):
    def test_only_a_row_that_is_an_office_matches(self):
        for name, code in {
            "- สยจ.ยะลา": "OPS-JP-YLA",
            "- จังหวัดลพบุรี สาขาชัยบาดาล": "OPS-JP-LRI",
            "อำเภอเกาะสมุย จังหวัดสุราษฎร์ธานี": "OPS-JP-SRI",
            "สำนักงานยุติธรรมจังหวัดยะลา สาขาเบตง": "OPS-JP-YLA-BETONG",
            "- จังหวัดอุทัธานี": "OPS-JP-UTT",
            "ค่าใช้จ่ายของสยจ.ยะลา": None,
            "จังหวัดชายแดนภาคใต้": None,
        }.items():
            with self.subTest(name):
                self.assertEqual(code, code_for(name))


class CorrectionTests(unittest.TestCase):
    def correction(self, printed=1000.0):
        return ibs.Correction(DATE, "OPS-LAW", "allocated_received", printed, 600.0, "รวมผิด")

    def wrong_page(self):
        wrong = cells(pba=1000, received=1000)
        wrong[4] = wrong[9] = "600.00"
        return page(1, UNIT_TITLE, LAW, [("รวมงบประมาณทั้งสิ้น", wrong)])

    def test_a_reviewed_correction_replaces_the_figure_and_leaves_its_reason(self):
        result = read(self.wrong_page(), corrections=[self.correction()])
        self.assertEqual([], result.issues)
        self.assertEqual(600, result.entries[0].amounts["allocated_received"])
        self.assertEqual("รวมผิด", result.entries[0].note)

    def test_a_correction_for_another_printed_value_does_not_apply(self):
        result = read(self.wrong_page(), corrections=[self.correction(printed=999.0)])
        self.assertEqual(1, len(result.issues))

    def test_a_correction_that_met_no_figure_is_reported(self):
        used, unused = self.correction(), self.correction(printed=999.0)
        result = read(self.wrong_page(), corrections=[used, unused])
        self.assertEqual(1, len(ibs.unused_corrections([result], [used, unused])))
        self.assertEqual([], ibs.unused_corrections([result], [used]))


class YearTests(unittest.TestCase):
    def agg(self, second):
        out = {}
        for date, pba in (("2026-08-31", 1000), (DATE, second)):
            key = ibs.Key("OPS-LAW", 2569, date)
            out[key] = ibs.Entry(key, {**dict.fromkeys(ibs.AMOUNT_FIELDS, 0.0), "allocated_pba": pba})
        return out

    def test_act_budget_must_not_change_and_must_match_the_plan_book(self):
        self.assertEqual([], ibs.year_issues(self.agg(1000), {2569: 1000.0}))
        self.assertEqual(1, len(ibs.year_issues(self.agg(900), {})))
        self.assertEqual(1, len(ibs.year_issues(self.agg(1000), {2569: 1100.0})))


class SqlTests(unittest.TestCase):
    def test_provincial_rows_are_replaced_as_a_set_and_the_result_is_checked(self):
        agg = ibs.aggregate([read(*TransferTests().tables())])
        with tempfile.TemporaryDirectory() as folder:
            path = os.path.join(folder, "out.sql")
            ibs.write_sql(agg, path)
            with open(path, encoding="utf-8") as fh:
                sql = fh.read()
        self.assertLess(sql.index("DELETE FROM"), sql.index("INSERT INTO"))
        self.assertIn("snapshot_scope='transfer_recipient'", sql)
        # Only the owners in the files: a partial set must not remove other units' rows.
        self.assertEqual(2, sql.count("SELECT id FROM organizations WHERE code IN ('OPS-"))
        self.assertIn("AND holder_organization_id IN (SELECT id", sql)
        self.assertEqual(3, sql.count("INSERT INTO"))
        self.assertIn("3 AS expected_rows", sql)
        self.assertIn("'PASS', 'FAIL'", sql)


if __name__ == "__main__":
    unittest.main()
