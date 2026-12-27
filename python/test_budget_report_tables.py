# -*- coding: utf-8 -*-
"""Tests for reading the budget report tables and turning them into snapshot rows.

Run from the repo root:
    python -B -m unittest discover -s python -p "test_budget_report_tables.py"

The pages are built from words with positions, the shape PyMuPDF returns, so no PDF
and no real amount is needed.
"""
import hashlib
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


def table_words(title, unit, rows, plain=False, y=80.0):
    """Words of one table from height y down. rows: list of (name, printed cells or None)."""
    edges = PLAIN_EDGES if plain else EDGES
    words = []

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

    if title:
        line(title)
        line(unit)
    line("แผนงาน/ผลผลิต/กิจกรรม/รายการ" + ("" if plain else " พรบ.โอนกลับ"))
    for name, amounts in rows:
        line(name, amounts)
    return words


def page(number, title, unit, rows, plain=False):
    return report.page_from_rows(
        number, report.rows_from_words(table_words(title, unit, rows, plain)))


def loose_title(title, unit, y=500.0):
    return [(60.0, y, 180.0, y + 8, title), (60.0, y + 13, 180.0, y + 21, unit)]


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
        self.assertEqual(1000, sum(
            e.amounts["allocated_pba"] for e in result.entries if not e.key.repeats_money))

    def test_numbers_in_the_notes_are_no_budget_of_a_plan(self):
        for last_plan in (cells(pba=0, transfer=50), None):
            result = read(
                page(1, UNIT_TITLE, LAW, [
                    total(pba=1000), ("แผนงาน : พื้นฐาน", cells(pba=700)),
                    ("แผนงานยุทธศาสตร์", last_plan), ("หมายเหตุ เป้าหมาย", None),
                    ("- ไตรมาสที่ 1 ร้อยละ 27", ["75.00"])]),
                page(2, UNIT_TITLE, LAW, [("แผนงาน : บูรณาการรัฐบาลดิจิทัล", cells(pba=300))]),
            )
            self.assertEqual(1000, sum(
                e.amounts["allocated_pba"] for e in result.entries if e.key.scope == "org_total"))

    def test_plan_after_a_plan_that_fills_the_total_is_a_table_of_its_own(self):
        # 2570: the plan row is blank, its amounts stand on the row of the output.
        result = read(
            page(1, UNIT_TITLE, LAW, [
                total(pba=1000), ("แผนงาน : พื้นฐาน", None), ("ผลผลิต : สนับสนุน", cells(pba=1000)),
                ("งบดำเนินงาน", cells(pba=1000))]),
            page(2, UNIT_TITLE, LAW, [
                ("แผนงาน : บูรณาการรัฐบาลดิจิทัล", cells(pba=300, disbursed=20)),
                ("งบรายจ่ายอื่น", cells(pba=300, disbursed=20))]),
        )
        self.assertEqual([], result.issues)
        amounts = ibs.aggregate([result])[ibs.Key("OPS-LAW", 2569, DATE)].amounts
        self.assertEqual((1300, 20), (amounts["allocated_pba"], amounts["disbursed"]))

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


class SheetTests(unittest.TestCase):
    """Where the tables of a report stand on its sheets of paper."""

    def test_two_tables_on_one_sheet_are_both_counted(self):
        sheets = [
            table_words(UNIT_TITLE, PROV, [total(pba=1000, transfer=-500)]),
            table_words(ALLOCATE_TITLE, PROV, [("รวมทั้งสิ้น", cells(transfer=300, disbursed=30))])
            + table_words(ON_BEHALF_TITLE, PROV, [
                ("รวมทั้งสิ้น", cells(transfer=200, disbursed=20))], y=300.0),
        ]
        result = read(*report.pages_from_sheets(sheets))
        self.assertEqual([], result.issues)
        amounts = by_key(result)
        self.assertEqual((30, 20), tuple(
            amounts[(None, "OPS-PROV", channel)]["disbursed"]
            for channel in ("allocate", "on_behalf")))

    def test_title_at_the_foot_of_a_sheet_belongs_to_the_next_sheet(self):
        sheets = [
            table_words(UNIT_TITLE, LAW, [total(pba=1000)]) + loose_title(UNIT_TITLE, "กองกลาง"),
            table_words("", "", [total(pba=700, disbursed=50)]),
        ]
        pages = report.pages_from_sheets(sheets)
        self.assertEqual([(1, LAW), (2, "กองกลาง")], [(p.number, p.unit) for p in pages])
        result = read(*pages)
        self.assertEqual([], result.issues)
        self.assertEqual(50, by_key(result)[("OPS-CENTRAL", None, None)]["disbursed"])

    def test_amounts_above_the_first_title_are_reported_not_given_to_its_unit(self):
        carried = [(x0, y0 - 40, x1, y1 - 40, text) for x0, y0, x1, y1, text in table_words(
            None, None, [("- ค่าจ้าง", cells(pba=400))])[1:]]
        sheet = [*carried, *table_words(UNIT_TITLE, "กองกลาง", [total(pba=500)])]
        result = read(*report.pages_from_sheets([sheet]))
        self.assertEqual(["หน้า 1: ตารางยอดเงินที่ไม่มีหัวเรื่อง"], result.issues)
        self.assertEqual([], [e.key.line for e in result.entries if e.key.line])

    def test_loose_title_does_not_replace_the_title_of_the_next_sheet(self):
        sheets = [
            table_words(UNIT_TITLE, LAW, [total(pba=1000)]) + loose_title(UNIT_TITLE, PROV),
            table_words(UNIT_TITLE, "กองกลาง", [total(pba=700)]),
        ]
        self.assertEqual(
            [(1, LAW), (1, PROV), (2, "กองกลาง")],
            [(p.number, p.unit) for p in report.pages_from_sheets(sheets)])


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

    def test_personnel_budget_is_apart_from_the_budget_of_its_division_in_every_year(self):
        for year in ("68", "69"):
            with self.subTest(year=year):
                result = ibs.entries_from_pages(f"12-เบิกจ่ายสะสม วันที่ 30 ก.ย. {year}.pdf", [
                    page(1, UNIT_TITLE, HR, [
                        total(pba=1000, disbursed=900), ("แผนงาน : พัฒนาบุคลากรภาครัฐ", None)]),
                    page(2, UNIT_TITLE, HR, [total(pba=30, disbursed=20)]),
                ], [])
                act = {code: row["allocated_pba"] for (code, _, _), row in by_key(result).items()}
                self.assertEqual({"OPS-HR-PERSONNEL": 1000, "OPS-HR": 30}, act)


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


class ExpenseTypeTests(unittest.TestCase):
    """The same budget once more, split by the type headings of the table."""

    def types(self, rows, corrections=(), **totals):
        result = read(page(1, UNIT_TITLE, LAW, [total(**totals), *rows]), corrections=corrections)
        return result, {
            e.key.expense_type: e.amounts for e in result.entries if e.key.scope == "expense_type"}

    def test_every_heading_keeps_its_own_columns(self):
        result, types = self.types([
            ("งบดำเนินงาน", cells(pba=600, transfer=-100, disbursed=300)),
            ("- งบลงทุน (ครุภัณฑ์)", cells(pba=0, transfer=100, po=40)),
            ("งบเงินอุหนุน", cells(pba=400, received=0)),
        ], pba=1000, received=600, disbursed=300, po=40)
        self.assertEqual([], result.issues)
        self.assertEqual({2, 3, 5}, set(types))
        self.assertEqual((600, 500, 300, 200), tuple(types[2][f] for f in (
            "allocated_pba", "net_budget", "disbursed", "remaining")))
        self.assertEqual((100, 40, 60), tuple(types[3][f] for f in (
            "net_budget", "po_commitment", "remaining")))
        self.assertEqual((400, 0), (types[5]["allocated_pba"], types[5]["net_budget"]))

    def test_types_do_not_count_again_in_the_checks_of_the_report(self):
        result = read(*TransferTests().tables())
        with_types = read(
            page(1, UNIT_TITLE, PROV, [
                total(pba=1000, transfer=-500, disbursed=100),
                ("งบรายจ่ายอื่น", cells(pba=1000, transfer=-500, disbursed=100))]),
            page(2, ALLOCATE_TITLE, PROV, [
                ("รวมงบที่โอนจัดสรรทั้งสิ้น", cells(transfer=500, disbursed=30)),
                ("งบรายจ่ายอื่น", cells(transfer=500, disbursed=30))]))
        self.assertEqual([], result.issues + with_types.issues)
        typed = [e for e in ibs.aggregate([with_types]).values() if e.key.expense_type]
        # The owner's own table and the money it moved are one row of the owner.
        self.assertEqual([("OPS-PROV", 4)], [(e.key.code, e.key.expense_type) for e in typed])
        self.assertEqual((0, 130), (typed[0].amounts["transfer"], typed[0].amounts["disbursed"]))

    def test_heading_without_amounts_takes_what_the_others_leave(self):
        item = ("- โครงการ", cells(pba=300, disbursed=10))
        _, types = self.types([
            ("งบดำเนินงาน", cells(pba=700)), ("งบรายจ่ายอื่น", None), item,
        ], pba=1000, disbursed=10)
        self.assertEqual((300, 10), (types[4]["allocated_pba"], types[4]["disbursed"]))

    def test_printed_zeros_above_amounts_are_not_believed(self):
        _, types = self.types([
            ("งบดำเนินงาน", cells()), ("- จังหวัด", cells(pba=1000)), ("งบลงทุน", cells()),
        ], pba=1000)
        self.assertEqual({2}, set(types))

    def test_activity_parts_and_breakdowns_are_not_counted_twice(self):
        _, parts = self.types([
            ("งบรายจ่ายอื่น", cells(pba=1000)), ("งบรายจ่ายอื่น (กิจกรรมที่ 2)", cells(pba=400)),
        ], pba=1000)
        self.assertEqual(1000, parts[4]["allocated_pba"])
        _, alone = self.types([
            ("งบรายจ่ายอื่น (กิจกรรมที่ 1)", cells(pba=600)),
            ("งบรายจ่ายอื่น (กิจกรรมที่ 4)", cells(pba=400)),
        ], pba=1000)
        self.assertEqual(1000, alone[4]["allocated_pba"])
        _, nested = self.types([
            ("งบรายจ่ายอื่น โครงการพิเศษ", cells(pba=1000)),
            ("งบดำเนินงาน", cells(pba=900)), ("งบรายจ่ายอื่น", cells(pba=100)),
        ], pba=1000)
        self.assertEqual({4}, set(nested))

    def test_heading_inside_the_one_before_is_not_counted_twice(self):
        # 2570: a project under งบรายจ่ายอื่น has its own งบดำเนินงาน and one more group.
        project = [
            ("งบรายจ่ายอื่น โครงการพิเศษ", cells(pba=900, disbursed=90)),
            ("งบดำเนินงาน", cells(pba=500, disbursed=60)), ("- ค่าจ้าง", cells(pba=500, disbursed=60)),
            ("ค่าใช้จ่ายดำเนินโครงการ", cells(pba=400, disbursed=30)),
        ]
        result, types = self.types(
            [*project, ("- งบลงทุน", cells(pba=100))], pba=1000, disbursed=90)
        self.assertEqual([], result.issues)
        self.assertEqual({4: 900, 3: 100}, {k: v["allocated_pba"] for k, v in types.items()})
        items = {e.key.line: e.key.expense_type for e in result.entries if e.key.line}
        self.assertEqual({"ค่าจ้าง": 4, "ค่าใช้จ่ายดำเนินโครงการ": 4}, items)

    def test_the_heading_left_out_is_the_one_inside_other_expenses_and_is_noted(self):
        result, types = self.types([
            ("งบดำเนินงาน", cells(pba=500)), ("งบลงทุน", cells(pba=100)),
            ("งบรายจ่ายอื่น", cells(pba=900)), ("งบดำเนินงาน", cells(pba=100)),
        ], pba=1500)
        self.assertEqual({2: 500, 3: 100, 4: 900}, {k: v["allocated_pba"] for k, v in types.items()})
        self.assertEqual(([], 1), (result.issues, len(result.notes)))

    def test_an_excess_that_proves_no_nesting_is_reported(self):
        other = ("งบรายจ่ายอื่น", cells(pba=900))
        for rows, budget in (
            ([("งบดำเนินงาน", cells(pba=700)), ("งบลงทุน", cells(pba=300))], 700),
            ([other, ("งบดำเนินงาน", cells(pba=100)), other, ("งบลงทุน", cells(pba=100))], 1900),
        ):
            with self.subTest(budget=budget):
                result, types = self.types(rows, pba=budget)
                self.assertEqual((1, {}), (len(result.issues), types))

    def test_a_transfer_that_a_plan_without_type_receives_is_kept(self):
        result, types = self.types([
            ("งบดำเนินงาน", cells(pba=1000)), ("งบรายจ่ายอื่น", cells(transfer=-50)),
            ("แผนงานยุทธศาสตร์", cells(transfer=50)), ("- โครงการศึกษา", cells(transfer=50)),
        ], pba=1000)
        self.assertEqual(([], 1), (result.issues, len(result.notes)))
        self.assertEqual({2: 1000, 4: -50}, {k: v["net_budget"] for k, v in types.items()})

    def test_heading_larger_than_the_one_before_is_not_inside_it(self):
        result, types = self.types([
            ("งบรายจ่ายอื่น", cells(pba=300)), ("งบดำเนินงาน", cells(pba=700)),
        ], pba=300)
        self.assertEqual((1, {}), (len(result.issues), types))

    def test_plan_without_any_type_is_noted_not_guessed(self):
        result, types = self.types([
            ("งบดำเนินงาน", cells(pba=1000)),
            ("แผนงานยุทธศาสตร์", cells(transfer=50, po=50)), ("- โครงการศึกษา", cells(transfer=50, po=50)),
        ], pba=1000, transfer=50, po=50)
        self.assertEqual(([], 1), (result.issues, len(result.notes)))
        self.assertEqual({2: 1000}, {k: v["net_budget"] for k, v in types.items()})

    def test_types_that_do_not_reach_the_total_are_reported(self):
        result, types = self.types([("งบดำเนินงาน", cells(pba=900))], pba=1000)
        self.assertEqual((1, {}), (len(result.issues), types))
        result, _ = self.types([
            ("งบดำเนินงาน", cells(pba=1100)), ("งบรายจ่ายอื่น", None), ("- รายการ", cells(pba=9)),
        ], pba=1000)
        self.assertEqual(1, len(result.issues))

    def test_correction_of_the_total_also_corrects_the_type_it_names(self):
        wrong = cells(pba=1000, received=1000)
        wrong[4] = wrong[9] = "600.00"
        rows = [("รวมงบประมาณทั้งสิ้น", wrong), ("งบดำเนินงาน", wrong)]
        fix = ibs.Correction(
            DATE, "OPS-LAW", "allocated_received", 1000.0, 600.0, "รวมผิด", "งบดำเนินงาน")
        result = read(page(1, UNIT_TITLE, LAW, rows), corrections=[fix])
        self.assertEqual([], result.issues)
        self.assertEqual([600, 600], [e.amounts["allocated_received"] for e in result.entries])


class LineTests(unittest.TestCase):
    """Named rows of a report: items under a type, and integrated plans."""

    def lines(self, *pages):
        result = read(*pages)
        self.assertEqual([], result.issues)
        return result, {
            (e.key.code, e.key.expense_type, e.key.line): (e.amounts["allocated_pba"], e.line_group)
            for e in result.entries if e.key.line}

    def law(self, rows, **totals):
        return self.lines(page(1, UNIT_TITLE, LAW, [total(**totals), *rows]))

    def test_items_with_an_act_budget_are_named_with_their_group(self):
        _, lines = self.law([
            ("งบดำเนินงาน", cells(pba=1000)),
            ("ค่าใช้สอย", cells(pba=1000)),
            ("- ค่าบำรุงรักษาระบบ", cells(pba=700)),
            ("- โครงการหนึ่ง", cells(pba=300)), ("- โครงการสอง", cells(pba=400)),
            ("- ค่าเช่ารถ", cells(pba=300)), ("- รับโอนมา", cells()),
        ], pba=1000)
        self.assertEqual({
            ("OPS-LAW", 2, "ค่าใช้สอย"): (1000, ""),
            ("OPS-LAW", 2, "ค่าบำรุงรักษาระบบ"): (700, "ค่าใช้สอย"),
            ("OPS-LAW", 2, "โครงการหนึ่ง"): (300, "ค่าบำรุงรักษาระบบ"),
            ("OPS-LAW", 2, "โครงการสอง"): (400, "ค่าบำรุงรักษาระบบ"),
            ("OPS-LAW", 2, "ค่าเช่ารถ"): (300, "ค่าใช้สอย"),
        }, lines)

    def test_equal_items_side_by_side_are_not_a_group(self):
        _, lines = self.law([
            ("งบดำเนินงาน", cells(pba=600)),
            ("- ค่าเช่ารถคันแรก", cells(pba=300)), ("- ค่าเช่ารถคันที่สอง", cells(pba=300)),
        ], pba=600)
        self.assertEqual({(300, "")}, set(lines.values()))

    def test_personnel_and_investment_items_and_notes_are_left_out(self):
        _, lines = self.law([
            ("งบบุคลากร", cells(pba=100)), ("- เงินเดือน", cells(pba=100)),
            ("งบลงทุน", cells(pba=200)), ("- อาคาร", cells(pba=200)),
            ("งบรายจ่ายอื่น", cells(pba=300)), ("- การประชุม", cells(pba=300)),
            ("หมายเหตุ เป้าหมาย", None), ("- ไตรมาสที่ 1", cells(pba=300)),
        ], pba=600)
        self.assertEqual({("OPS-LAW", 4, "การประชุม")}, set(lines))

    def test_quarterly_targets_without_the_word_for_notes_are_no_item(self):
        # 2570: the table of OPS-ILC printed them right below its last item.
        _, lines = self.law([
            ("งบดำเนินงาน", cells(pba=300)), ("- ค่าธรรมเนียม", cells(pba=300)),
            ("- ไตรมาสที่ 1 ร้อยละ 27 /ไตรมาสที่ 2 ร้อยละ 53 /ไตรมาสที่", ["75.00", "94.00"]),
        ], pba=300)
        self.assertEqual({("OPS-LAW", 2, "ค่าธรรมเนียม")}, set(lines))

    def test_a_name_over_several_rows_is_one_name(self):
        _, lines = self.law([
            ("งบเงินอุดหนุน", cells(pba=1000)),
            ("- เงินอุดหนุนองค์การ", None), ("", cells(pba=600)), ("ระหว่างประเทศ", None),
            ("- โครงการที่มีชื่อ", cells(pba=400)), ("ยาวมาก", None),
        ], pba=1000)
        self.assertEqual(
            ["เงินอุดหนุนองค์การ ระหว่างประเทศ", "โครงการที่มีชื่อ ยาวมาก"], [k[2] for k in lines])

    def test_the_same_name_in_two_places_is_one_line(self):
        _, lines = self.law([
            ("แผนงานพื้นฐาน", cells(pba=300)),
            ("งบดำเนินงาน", cells(pba=300)), ("- ค่าเบี้ยเลี้ยง ค่าที่พัก", cells(pba=300)),
            ("แผนงานยุทธศาสตร์", cells(pba=200)),
            ("งบดำเนินงาน", cells(pba=200)), ("- ค่าเบี้ยเลี้ยงค่าที่พัก", cells(pba=200)),
        ], pba=500)
        self.assertEqual({("OPS-LAW", 2, "ค่าเบี้ยเลี้ยง ค่าที่พัก"): (500, "")}, lines)
        _, lines = self.law([
            ("งบรายจ่ายอื่น", cells(pba=300)),
            ("โครงการหนึ่ง", cells(pba=300)), ("- โครงการหนึ่ง", cells(pba=300)),
        ], pba=300)
        self.assertEqual({("OPS-LAW", 4, "โครงการหนึ่ง"): (300, "")}, lines)

    def test_items_of_a_nested_heading_belong_to_the_type_that_counts_them(self):
        _, lines = self.law([
            ("งบรายจ่ายอื่น โครงการพิเศษ", cells(pba=1000)),
            ("งบดำเนินงาน", cells(pba=900)), ("- ค่าจ้าง", cells(pba=900)),
            ("งบรายจ่ายอื่น", cells(pba=100)), ("- ค่าใช้จ่าย", cells(pba=100)),
        ], pba=1000)
        self.assertEqual({4}, {type_id for _, type_id, _ in lines})

    def test_integrated_plan_counts_what_its_owner_moved_away(self):
        result, _ = self.lines(
            page(1, UNIT_TITLE, PROV, [
                total(pba=1000, transfer=-900),
                ("แผนงานพื้นฐาน", cells(pba=700, transfer=-600)),
                ("งบรายจ่ายอื่น", cells(pba=700, transfer=-600)),
                ("แผนงาน : บูรณาการรัฐบาลดิจิตอล", cells(pba=300, transfer=-300)),
                ("โครงการยกระดับทักษะ", None),
                ("งบรายจ่ายอื่น", cells(pba=300, transfer=-300))]),
            page(2, ALLOCATE_TITLE, PROV, [
                ("รวมงบที่โอนจัดสรรทั้งสิ้น", cells(transfer=900, disbursed=280)),
                ("แผนงานบูรณาการรัฐบาลดิจิทัล", None),
                ("งบรายจ่ายอื่น", cells(transfer=300, disbursed=250)),
                ("แผนงานบูรณาการของปีก่อน", None),
                ("งบรายจ่ายอื่น", cells(transfer=600, disbursed=30))]))
        plans = [e for e in result.entries if e.key.line and not e.key.expense_type]
        self.assertEqual(["แผนงานบูรณาการรัฐบาลดิจิทัล"], [e.key.line for e in plans])
        self.assertEqual((300, 300, 250), tuple(plans[0].amounts[f] for f in (
            "allocated_pba", "net_budget", "disbursed")))
        self.assertEqual(1, len([note for note in result.notes if "ของปีก่อน" in note]))

    def test_a_plan_with_its_owners_whole_budget_counts_every_transfer(self):
        unit = "กองยุทธศาสตร์และแผนงาน ส่วนนโยบายและยุทธศาสตร์จังหวัดชายแดนภาคใต้"
        result, _ = self.lines(
            page(1, UNIT_TITLE, unit, [
                total(pba=1000, transfer=-900, disbursed=60),
                ("แผนงาน : บูรณาการขับเคลื่อนการแก้ไข", None),
                ("", cells(pba=1000, transfer=-900, disbursed=60)),
                ("ปัญหาจังหวัดชายแดนภาคใต้", None),
                ("โครงการอำนวยความยุติธรรม", None),
                ("งบรายจ่ายอื่น", cells(pba=1000, transfer=-900, disbursed=60))]),
            page(2, ON_BEHALF_TITLE, unit, [
                ("รวมทั้งสิ้น", cells(transfer=500, disbursed=200)),
                ("งบรายจ่ายอื่น", cells(transfer=500, disbursed=200))]),
            page(3, ALLOCATE_TITLE, unit, [
                ("รวมงบที่โอนจัดสรรทั้งสิ้น", cells(transfer=400, disbursed=300)),
                ("แผนงาน : บูรณาการขับเคลื่อนแก้ไขปัญหา", None),
                ("จังหวัดชายแดนภาคใต้", None),
                ("งบรายจ่ายอื่น", cells(transfer=400, disbursed=300))]))
        plans = [e for e in result.entries if e.key.line and not e.key.expense_type]
        self.assertEqual(
            ["แผนงานบูรณาการขับเคลื่อนการแก้ไข ปัญหาจังหวัดชายแดนภาคใต้"],
            [e.key.line for e in plans])
        self.assertEqual((1000, 1000, 560), tuple(plans[0].amounts[f] for f in (
            "allocated_pba", "net_budget", "disbursed")))
        self.assertEqual([], [note for note in result.notes if "บูรณาการ" in note])

    def test_money_moved_from_another_plan_is_not_of_the_integrated_plan(self):
        unit = "สถาบันพัฒนาบุคลากรกระทรวงยุติธรรม"
        for pba in (0, 100):  # the other plan never has an act budget
            with self.subTest(pba=pba):
                result, _ = self.lines(
                    page(1, UNIT_TITLE, unit, [
                        total(pba=pba, received=300, transfer=-200, disbursed=50),
                        ("แผนงานพื้นฐาน", cells(received=200, transfer=-200)),
                        ("งบดำเนินงาน", cells(received=200, transfer=-200)),
                        ("แผนงาน : บูรณาการรัฐบาลดิจิทัล", cells(pba=pba, received=100, disbursed=50)),
                        ("งบรายจ่ายอื่น", cells(pba=pba, received=100, disbursed=50))]),
                    page(2, ALLOCATE_TITLE, unit, [
                        ("รวมงบที่โอนจัดสรรทั้งสิ้น", cells(transfer=200, disbursed=20)),
                        ("แผนงานพื้นฐาน", None),
                        ("งบดำเนินงาน", cells(transfer=200, disbursed=20))]))
                plans = [e for e in result.entries if e.key.line and not e.key.expense_type]
                self.assertEqual([(100, 50)], [
                    (e.amounts["net_budget"], e.amounts["disbursed"]) for e in plans])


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
        self.assertEqual(4, sql.count("SELECT id FROM organizations WHERE code IN ('OPS-"))
        self.assertIn("AND holder_organization_id IN (SELECT id", sql)
        self.assertEqual(3, sql.count("INSERT INTO"))
        self.assertIn("3 AS expected_rows", sql)
        self.assertIn("snapshot_scope='expense_type'", sql)
        self.assertIn("'PASS', 'FAIL'", sql)

    def test_a_line_keeps_its_name_and_gets_the_hash_php_computes(self):
        key = ibs.Key("OPS-LAW", 2569, DATE, expense_type=2, line="ค่า 'เช่า' รถ")
        sql = ibs._sql_row(ibs.Entry(key, ibs._add(None, dict.fromkeys(ibs.AMOUNT_FIELDS, 0.0)), "", "หมวด"))
        self.assertIn("'ค่า ''เช่า'' รถ', 'หมวด', 2569", sql)
        self.assertIn(hashlib.sha1("ค่า'เช่า'รถ".encode("utf-8")).hexdigest(), sql)


if __name__ == "__main__":
    unittest.main()
