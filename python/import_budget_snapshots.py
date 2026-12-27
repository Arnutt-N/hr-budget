# -*- coding: utf-8 -*-
"""Import the cumulative (YTD) budget snapshots of the monthly budget-execution PDFs.

Outputs:

  * SQL (default)            idempotent UPSERT into budget_monthly_snapshots
                             (needs migrations 103, 129, 131 and 132), closed by a check query.
  * --output-json PATH       {"rows": [...]} for POST /api/v1/budget-snapshots/import,
                             with organization ids supplied by --org-ids.
  * --check                  assertion gate: the personnel budget at 2025-09-30 must match the
                             published งบตาม พ.ร.บ. / โอน / เบิกจ่ายสะสม figures.

One PDF is one snapshot date. budget_report_tables reads the tables; this file maps
them to organizations, in four scopes:

  * org_total            what a unit holds and spends itself;
  * transfer_recipient   what it moved to provincial offices, and what they spent.
                         The report often names no province: code is None then.
  * expense_type         the budget of an owner once more, split by งบบุคลากร,
                         งบดำเนินงาน and so on. The types add up to the two scopes
                         above, except for money the report gives no type.
  * report_line          named rows of the owner's table: the items an admin can count
                         as capital spending, and (without a type) the integrated plans.
                         They repeat money and overlap; they are never added up.

No output is written unless every table was read, every total row adds up, transfers
cancel out inside each report, and พ.ร.บ. is the same in every report of a year. A
figure the document itself prints wrong is replaced through --corrections, which
needs the printed value and a reason; the reason travels with the row. When the row of
an expense type carries the same mistake, the correction names that type as well.
"""
import argparse
import datetime
import glob
import hashlib
import json
import os
import re
import sys
from dataclasses import dataclass, field, replace
from multiprocessing import Pool, cpu_count

import budget_report_tables as report
from budget_expense_types import TYPE_BY_HEADING, split_by_type
from budget_report_lines import ReportLine, integrated_plans, item_lines
from budget_report_tables import norm, squeeze
from province_offices import code_for

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
# The full reports. The older folder ผลเบิกจ่าย has the personnel budget only: SQL made from
# it would delete the provincial rows of that budget.
DOCS_DIR = os.path.join(ROOT, "secrets", "docs", "ผลเบิกจ่าย-all")
YEARS = ("2568", "2569")
OUT_SQL = os.path.join(ROOT, "python", "import_budget_snapshots.sql")

# PR-03 (R03): content hash binds a batch to file+parser+year+org. Bump on any
# parser change that can alter row values; same hash == same file re-import.
PARSER_VERSION = "6"
BATCH_META_SCHEMA = "pr03-batch-v2"
# 24 monthly close-of-period points: 2 fiscal years x 12 months.
EXPECTED_PERIOD_COUNT = 24

# The month token carries Thai vowels/tone marks (มี.ค., เม.ย., มิ.ย.) that a
# ก-ฮ class misses, so match any non-space, non-digit run instead.
DATE_RE = re.compile(r"วันที่\s*(\d{1,2})\s*([^\s\d]+?)\s*(\d{4}|\d{2})(?!\d)")

TH_MONTH = {
    "ม.ค.": 1, "ก.พ.": 2, "มี.ค.": 3, "เม.ย.": 4, "พ.ค.": 5, "มิ.ย.": 6,
    "ก.ค.": 7, "ส.ค.": 8, "ก.ย.": 9, "ต.ค.": 10, "พ.ย.": 11, "ธ.ค.": 12,
}

UNIT_CODE = {
    "กองยุทธศาสตร์และแผนงาน": "OPS-STRAT",
    "กองยุทธศาสตร์และแผนงาน (บริหารส่วนกลาง)": "OPS-STRAT-CENTRAL",
    "กองยุทธศาสตร์และแผนงาน ส่วนนโยบายและยุทธศาสตร์จังหวัดชายแดนภาคใต้": "OPS-STRAT-SBPAC",
    "กองประสานราชการยุติธรรมจังหวัด": "OPS-PROV",
    "กองประสานราชการยุติธรรมจังหวัด (ค่าใช้จ่ายส่วนกลาง)": "OPS-PROV-CENTRAL",
    "สำนักงานส่งเสริมสัมมาชีพและผลิตภัณฑ์เพื่อการพัฒนาพฤตินิสัย": "OPS-VOC",
    "ศูนย์บริการร่วม กระทรวงยุติธรรม": "OPS-SC",
    "กองการต่างประเทศ": "OPS-INTL",
    "สถาบันพัฒนาบุคลากรกระทรวงยุติธรรม": "OPS-HRD",
    "กองกฎหมาย": "OPS-LAW",
    "กองกลาง": "OPS-CENTRAL",
    "สำนักงานรัฐมนตรี": "OPS-MIN",
    "กลุ่มตรวจสอบภายใน": "OPS-AUDIT",
    "สำนักผู้ตรวจราชการกระทรวงยุติธรรม": "OPS-INSP",
    "กองบริหารทรัพยากรบุคคล": "OPS-HR",
    "กองออกแบบและก่อสร้าง": "OPS-CONS",
    "ศูนย์เทคโนโลยีสารสนเทศและการสื่อสาร": "OPS-ICT",
    "กองบริหารการคลัง": "OPS-FIN",
    "กองบริหารการคลัง (ค่าใช้จ่ายส่วนกลาง)": "OPS-FIN-CENTRAL",
    "กลุ่มพัฒนาระบบบริหาร กระทรวงยุติธรรม": "OPS-PSDG",
    "ศูนย์ปฏิบัติการต่อต้านการทุจริต กระทรวงยุติธรรม": "OPS-ACT",
    "กองพัฒนานวัตกรรมการยุติธรรม": "OPS-INNO",
    # Since the reports of 2570; OPS-VOC until 2569.
    "ศูนย์การเรียนรู้ระหว่างประเทศด้านกระบวนการยุติธรรม": "OPS-ILC",
    "กลุ่มภารกิจพัฒนาพฤตินิสัย": "OPS-REHAB",
    "เนติบัณฑิตยสภา/สภาทนายความ": "MOJ-EXT-LAW",
}

UNIT_BY_NAME = {squeeze(name): code for name, code in UNIT_CODE.items()}
# The ministry building budget is held by the central fund of the finance division.
HOLDER_BY_NAME = {
    **UNIT_BY_NAME,
    squeeze("ค่าใช้จ่ายในการบริหารจัดการอาคารบูรณาการกระทรวงยุติธรรม"): "OPS-FIN-CENTRAL",
}
CENTRAL_EXPENSE = "ค่าใช้จ่ายส่วนกลาง"
# The personnel budget is reported under the title of the HR division; it has its own unit.
HR_CODE = "OPS-HR"
PERSONNEL_CODE = "OPS-HR-PERSONNEL"
PERSONNEL_PLAN = "พัฒนาบุคลากรภาครัฐ"
# Reports on money carried over from the year before share the folder.
CARRY_OVER_MARK = "เงินกัน"

AMOUNT_FIELDS = (
    "allocated_pba", "allocated_received", "act_returned", "transfer", "disbursed",
    "pending", "po_commitment", "remaining", "net_budget",
)
STORED_FIELDS = AMOUNT_FIELDS[:-1]

# --check gate (PRP-1 §6.3): the published 30 ก.ย. 68 figures of the personnel budget.
CHECK_CODE = PERSONNEL_CODE
CHECK_DATE = "2025-09-30"
CHECK_EXPECTED = {
    "allocated_pba": 246684200.00,
    "transfer": -2905649.94,
    "disbursed": 247771011.08,
}
CHECK_TOLERANCE = 0.01

BLOCKED_ACTIVITY_ITEM = (
    "BLOCKED: activity_item snapshots cannot be derived reliably from these PDFs.\n"
    "  * activity/item rows carry free-text Thai names but no stable plan/project/\n"
    "    activity/expense-type/expense-item ids;\n"
    "  * inventing ids or name->id guesses would corrupt the per-activity breakdown\n"
    "    BudgetExecutionService reads.\n"
    "Provide a source that maps each row to catalog ids, or extend this extractor\n"
    "with a reviewed name->id map, before importing activity_item rows."
)


@dataclass(frozen=True)
class Key:
    """One stored row. holder and channel are set for transfer_recipient only,
    expense_type for expense_type and report_line, line for report_line only."""
    code: str | None
    fiscal_year: int
    snapshot_date: str
    holder: str | None = None
    channel: str | None = None
    expense_type: int | None = None
    line: str = ""

    @property
    def repeats_money(self) -> bool:
        return self.scope in ("expense_type", "report_line")

    @property
    def scope(self) -> str:
        if self.line:
            return "report_line"
        if self.expense_type:
            return "expense_type"
        return "transfer_recipient" if self.holder else "org_total"

    @property
    def order(self) -> tuple:
        return (self.fiscal_year, self.snapshot_date, self.scope,
                self.holder or "", self.channel or "", self.code or "", self.expense_type or 0,
                self.line)


@dataclass(frozen=True)
class Entry:
    key: Key
    amounts: dict[str, float]
    note: str = ""
    line_group: str = ""


@dataclass(frozen=True)
class Correction:
    """A reviewed replacement for one figure the document prints wrong."""
    snapshot_date: str
    code: str
    field: str
    printed: float
    value: float
    reason: str
    expense_type: str = ""  # heading of the type whose row has the same mistake


@dataclass(frozen=True)
class FileResult:
    name: str
    entries: list[Entry] = field(default_factory=list)
    issues: list[str] = field(default_factory=list)
    unmatched: list[str] = field(default_factory=list)
    applied: list[Correction] = field(default_factory=list)
    notes: list[str] = field(default_factory=list)


def parse_date(filename):
    m = DATE_RE.search(norm(filename))
    if not m:
        return None
    day = int(m.group(1))
    mon = TH_MONTH.get(m.group(2).strip())
    if not mon:
        return None
    yr_raw = int(m.group(3))
    be_year = yr_raw if yr_raw >= 2400 else 2500 + yr_raw
    ce_year = be_year - 543
    try:
        datetime.date(ce_year, mon, day)
    except ValueError:
        return None
    fy = be_year + 1 if mon >= 10 else be_year
    return f"{ce_year:04d}-{mon:02d}-{day:02d}", fy


def _unit_code(table: report.Table, previous_unit: str) -> str | None:
    names = HOLDER_BY_NAME if table.channel else UNIT_BY_NAME
    unit = squeeze(table.unit)
    if unit == CENTRAL_EXPENSE:
        # Some reports leave the division out of this heading; it is the one before.
        unit = f"{squeeze(previous_unit)}({CENTRAL_EXPENSE})"
    code = names.get(unit)
    is_personnel = any(PERSONNEL_PLAN in squeeze(line.name) for line in table.lines)
    if code == HR_CODE and is_personnel:
        return PERSONNEL_CODE
    return code


def _offices(table: report.Table) -> dict[str, dict[str, float]]:
    """Amounts of the rows that name a provincial office, summed per office."""
    offices: dict[str, dict[str, float]] = {}
    for line in table.lines:
        code = code_for(line.name)
        if code:
            offices[code] = _add(offices.get(code), report.complete(line.amounts))
    return offices


def _add(left: dict[str, float] | None, right: dict[str, float]) -> dict[str, float]:
    return {f: round((left or {}).get(f, 0.0) + right[f], 2) for f in AMOUNT_FIELDS}


def recipient_entries(
    table: report.Table, holder: str, channel: str, fiscal_year: int, snapshot_date: str
) -> tuple[list[Entry], str | None]:
    """Split a transfer table by office; what names no office keeps code None."""
    offices = _offices(table)
    rest = {f: table.total[f] for f in AMOUNT_FIELDS}
    for amounts in offices.values():
        rest = {f: round(rest[f] - amounts[f], 2) for f in AMOUNT_FIELDS}
    if min(rest["disbursed"], rest["po_commitment"], rest["pending"]) < -report.TOLERANCE:
        return [], "ยอดรายจังหวัดรวมกันมากกว่ายอดรวมของตาราง"
    split = [*offices.items(), (None, rest)]
    return [
        Entry(Key(code, fiscal_year, snapshot_date, holder, channel), amounts)
        for code, amounts in split if any(amounts.values())
    ], None


def _apply_corrections(
    table: report.Table, code: str, snapshot_date: str, corrections: list[Correction]
) -> tuple[report.Table, list[Correction]]:
    applied = []
    for item in corrections:
        if (item.snapshot_date, item.code) != (snapshot_date, code) or table.channel:
            continue
        if abs(table.printed.get(item.field, 0.0) - item.printed) > report.TOLERANCE:
            continue  # another table of the unit, or a document that changed
        table = replace(table, printed={**table.printed, item.field: item.value})
        applied.append(item)
    return table, applied


def _corrected_types(corrected: list[Correction]) -> dict[int, dict[str, float]]:
    """What the corrections add to the printed amounts of the types they name."""
    return {
        TYPE_BY_HEADING[item.expense_type]: {item.field: round(item.value - item.printed, 2)}
        for item in corrected if item.expense_type
    }


def type_entries(
    table: report.Table, code: str, fiscal_year: int, snapshot_date: str,
    corrected_types: dict[int, dict[str, float]],
) -> tuple[list[Entry], str | None, str | None]:
    """The table once more, per expense type of its owner; then a problem and a note."""
    split = split_by_type(table, corrected_types)
    notes = []
    if split.untyped:
        notes.append(f"เอกสารไม่ระบุประเภทงบ: งบสุทธิ {split.untyped['net_budget']:,.2f}")
    if split.nested:
        notes.append(f"หัวข้อซ้อนนับอยู่ในงบรายจ่ายอื่นแล้ว: งบสุทธิ {split.nested['net_budget']:,.2f}")
    return [
        Entry(Key(code, fiscal_year, snapshot_date, expense_type=type_id),
              {f: amounts[f] for f in AMOUNT_FIELDS})
        for type_id, amounts in split.by_type.items()
    ], split.problem, "; ".join(notes) or None


def line_entries(
    lines: list[tuple[str, ReportLine]], fiscal_year: int, snapshot_date: str
) -> list[Entry]:
    """One entry per owner, type and name: the spaces inside a name mean nothing."""
    merged: dict[tuple, Entry] = {}
    for code, line in lines:
        identity = (code, line.type_id, squeeze(line.name))
        held = merged.get(identity) or Entry(
            Key(code, fiscal_year, snapshot_date, expense_type=line.type_id, line=line.name),
            {}, line_group=line.parent)
        merged[identity] = replace(held, amounts=_add(held.amounts, report.complete(line.amounts)))
    return list(merged.values())


def _plans_of_owners(
    own: list[tuple[str, ReportLine]], moved: list[tuple[str, ReportLine]],
    entries: list[Entry],
) -> tuple[list[tuple[str, ReportLine]], list[str]]:
    """Integrated plans with the money their owner moved to other units.

    The transfer tables keep plan names of earlier years: a plan that its owner's own
    table does not call integrated is not one, whatever the transfer table says. They
    also write a name in another way, or none at all. That is no matter for a plan with
    all the money of its owner's own table: whatever the owner moved is of that plan.
    """
    totals: dict[str, dict[str, float]] = {}
    for entry in entries:
        if entry.key.scope == "org_total":
            totals[entry.key.code] = _add(totals.get(entry.key.code), entry.amounts)
    whole = {
        code: line.name for code, line in own
        if report.is_zero(report.plus(line.amounts, totals[code], -1))}
    known = {(code, squeeze(line.name)) for code, line in own}
    kept, ignored = list(own), set()
    kept.extend(
        (entry.key.holder, ReportLine(None, whole[entry.key.holder], entry.amounts))
        for entry in entries if entry.key.holder in whole)
    for code, line in moved:
        if code in whole:
            continue  # counted from the amounts of the recipients
        if (code, squeeze(line.name)) in known:
            kept.append((code, line))
        else:
            ignored.add(f"{code} {line.name}")
    return kept, [f"ชื่อแผนในตารางโอนไม่ตรงกับแผนบูรณาการของเจ้าของงบ ไม่นับเป็นงบบูรณาการ: {name}"
                  for name in sorted(ignored)]


def entries_from_pages(
    name: str, pages: list[report.Page], corrections: list[Correction]
) -> FileResult:
    parsed = parse_date(name)
    if not parsed:
        return FileResult(name, issues=[f"unparsable snapshot date in filename: {name}"])
    snapshot_date, fiscal_year = parsed
    tables, found = report.read_tables(pages)
    issues = [f"หน้า {issue.page}: {issue.message}" for issue in found]
    entries: list[Entry] = []
    unmatched: list[str] = []
    applied: list[Correction] = []
    notes: list[str] = []
    items: list[tuple[str, ReportLine]] = []
    own_plans: list[tuple[str, ReportLine]] = []
    moved_plans: list[tuple[str, ReportLine]] = []

    for previous, table in zip([None, *tables], tables):
        where = f"หน้า {table.pages[0]} ({table.unit[:50]})"
        code = _unit_code(table, previous.unit if previous else "")
        if not code:
            unmatched.append(table.unit)
            continue
        table, corrected = _apply_corrections(table, code, snapshot_date, corrections)
        applied.extend(corrected)
        if table.problem:
            issues.append(f"{where}: {table.problem}")
            continue
        corrected_types = _corrected_types(corrected)
        types, problem, note = type_entries(
            table, code, fiscal_year, snapshot_date, corrected_types)
        if problem:
            issues.append(f"{where}: {problem}")
        if note:
            notes.append(f"{where}: {note}")
        entries.extend(types)
        total = table.total
        # The personnel tables use the unit title for the provincial part too.
        is_provincial = not total["allocated_pba"] and not total["allocated_received"] \
            and bool(_offices(table))
        plans = [(code, plan) for plan in integrated_plans(table)]
        if table.channel or is_provincial:
            moved_plans.extend(plans)
            rows, problem = recipient_entries(
                table, code, table.channel or "allocate", fiscal_year, snapshot_date)
            if problem:
                issues.append(f"{where}: {problem}")
            entries.extend(rows)
            continue
        own_plans.extend(plans)
        items.extend((code, item) for item in item_lines(table, corrected_types))
        entries.append(Entry(
            Key(code, fiscal_year, snapshot_date), {f: total[f] for f in AMOUNT_FIELDS},
            "; ".join(item.reason for item in corrected)))

    plans, ignored = _plans_of_owners(own_plans, moved_plans, entries)
    notes.extend(ignored)
    entries.extend(line_entries([*items, *plans], fiscal_year, snapshot_date))
    stock = [entry for entry in entries if not entry.key.repeats_money]
    moved = round(sum(entry.amounts["transfer"] for entry in stock), 2)
    # A single-unit file cannot show the other side of its transfers.
    if len({entry.key.code for entry in stock}) > 1 and abs(moved) > report.TOLERANCE:
        issues.append(f"ยอดโอนภายในรวมทั้งรายงานได้ {moved:,.2f} ต้องเป็น 0")
    return FileResult(name, entries, issues, unmatched, applied, notes)


def process_file(job: tuple[str, list[Correction]]) -> FileResult:
    """Pool worker; a PDF that cannot be opened is an issue, not a crash."""
    path, corrections = job
    name = os.path.basename(path)
    try:
        return entries_from_pages(name, report.read_pages(path), corrections)
    except Exception as error:  # noqa: BLE001
        return FileResult(name, issues=[f"{type(error).__name__}: {error}"])


def pdf_files(docs_dir: str = DOCS_DIR, years: tuple[str, ...] = YEARS) -> list[str]:
    files = []
    for year in years:
        files.extend(glob.glob(os.path.join(docs_dir, year, "*.pdf")))
    return sorted(f for f in files if CARRY_OVER_MARK not in os.path.basename(f))


def aggregate(results: list[FileResult]) -> dict[Key, Entry]:
    """Sum the tables of each stored row: a unit can have several per report."""
    total: dict[Key, Entry] = {}
    for result in results:
        for entry in result.entries:
            held = total.get(entry.key)
            note = "; ".join(filter(None, (held.note if held else "", entry.note)))
            total[entry.key] = Entry(
                entry.key, _add(held.amounts if held else None, entry.amounts), note,
                entry.line_group)
    return total


def unused_corrections(
    results: list[FileResult], corrections: list[Correction]
) -> list[str]:
    """A reviewed correction that met no figure: a typing error, or a changed document."""
    applied = [item for result in results for item in result.applied]
    return [
        f"การแก้ไขที่ไม่ตรงกับเอกสาร: {item.code} {item.snapshot_date} {item.field}"
        for item in corrections if item not in applied
    ]


def year_issues(agg: dict[Key, Entry], expected_pba: dict[int, float]) -> list[str]:
    """พ.ร.บ. never changes inside a year; it must also match the plan book if given."""
    sums: dict[int, dict[str, float]] = {}
    for entry in agg.values():
        if entry.key.repeats_money:
            continue
        dates = sums.setdefault(entry.key.fiscal_year, {})
        date = entry.key.snapshot_date
        dates[date] = round(dates.get(date, 0.0) + entry.amounts["allocated_pba"], 2)
    issues = []
    for year, dates in sorted(sums.items()):
        if len(set(dates.values())) > 1:
            shown = ", ".join(f"{d} = {v:,.2f}" for d, v in sorted(dates.items()))
            issues.append(f"พ.ร.บ. ปี {year} ไม่เท่ากันทุกงวด: {shown}")
        expected = expected_pba.get(year)
        off = [d for d, v in dates.items() if expected is not None and abs(v - expected) > 0.01]
        if off:
            issues.append(f"พ.ร.บ. ปี {year} ไม่ตรงกับเล่มแผนใน {len(off)} งวด")
    return issues


def _sql_text(text: str) -> str:
    return "'" + text.replace("\\", "\\\\").replace("'", "''") + "'"


def _sql_row(entry: Entry) -> str:
    key, columns = entry.key, ", ".join(STORED_FIELDS)
    values = ", ".join(f"{entry.amounts[f]:.2f}" for f in STORED_FIELDS)
    updates = ", ".join(f"{f}=VALUES({f})" for f in STORED_FIELDS)
    unit = "NULL" if key.code is None else "o.id"
    grain = [f"{key.fiscal_year}", f"'{key.scope}'", f"COALESCE({unit}, -1)",
             f"'{key.snapshot_date}'", *["-1"] * 4, str(key.expense_type or -1), "-1"]
    if key.line:  # the same hash as BudgetSnapshotRepository::grainKey()
        grain.append(f"'{hashlib.sha1(squeeze(key.line).encode('utf-8')).hexdigest()}'")
    if key.holder:
        grain += ["h.id", f"'{key.channel}'"]
        join = f" JOIN organizations o ON o.code='{key.code}'" if key.code else ""
        source = f"organizations h{join} WHERE h.code='{key.holder}'"
    else:
        source = f"organizations o WHERE o.code='{key.code}'"
    holder = f"h.id, '{key.channel}'" if key.holder else "NULL, NULL"
    line = f"{_sql_text(key.line)}, {_sql_text(entry.line_group)}" if key.line else "NULL, NULL"
    return (
        "INSERT INTO budget_monthly_snapshots\n"
        "  (organization_id, holder_organization_id, transfer_channel, expense_type_id,\n"
        "   line_name, line_group, fiscal_year,\n"
        f"   snapshot_scope, snapshot_date, fiscal_month, {columns}, source, grain_key)\n"
        f"SELECT {unit}, {holder}, {key.expense_type or 'NULL'}, {line}, {key.fiscal_year},\n"
        f"       '{key.scope}', '{key.snapshot_date}',\n"
        f"       {int(key.snapshot_date[5:7])}, {values}, 'pdf_import',\n"
        f"       CONCAT_WS('|', {', '.join(grain)})\n"
        f"FROM {source}\n"
        f"ON DUPLICATE KEY UPDATE {updates}, source='pdf_import';\n"
    )


def _owner_ids_sql(entries: list[Entry]) -> str:
    codes = ", ".join(f"'{code}'" for code in sorted({e.key.holder or e.key.code for e in entries}))
    return f"SELECT id FROM organizations WHERE code IN ({codes})"


def write_sql(agg: dict[Key, Entry], path: str) -> None:
    """UPSERT of every row, then one line per date that says PASS or FAIL.

    The provincial rows, types and lines of an owner are replaced as a set for each date:
    one that a new reading no longer has would otherwise stay. Units that are not in
    these files are left alone. net_budget is derived, not a column."""
    entries = sorted(agg.values(), key=lambda e: e.key.order)
    dates = sorted({(e.key.fiscal_year, e.key.snapshot_date) for e in entries})
    checks = []
    for year, date in dates:
        rows = [e for e in entries if e.key.snapshot_date == date]
        owners = _owner_ids_sql(rows)
        count, spent = len(rows), sum(e.amounts["disbursed"] for e in rows)
        pba = sum(e.amounts["allocated_pba"] for e in rows)
        checks.append(
            f"SELECT '{date}' AS snapshot_date, COUNT(*) AS row_count, {count} AS expected_rows,\n"
            f"  IF(COUNT(*)={count} AND ABS(COALESCE(SUM(disbursed),0)-{spent:.2f})<0.01\n"
            f"     AND ABS(COALESCE(SUM(allocated_pba),0)-{pba:.2f})<0.01, 'PASS', 'FAIL') AS result\n"
            f"FROM budget_monthly_snapshots WHERE fiscal_year={year} AND snapshot_date='{date}'\n"
            "  AND snapshot_scope IN ('org_total','transfer_recipient','expense_type','report_line')\n"
            f"  AND COALESCE(holder_organization_id, organization_id) IN ({owners})"
        )
    tmp_path = path + ".tmp"
    with open(tmp_path, "w", encoding="utf-8") as fh:
        fh.write("SET NAMES utf8mb4;\nSTART TRANSACTION;\n")
        for year, date in dates:
            owners = _owner_ids_sql([e for e in entries if e.key.snapshot_date == date])
            for scope, owner in (("transfer_recipient", "holder_organization_id"),
                                 ("expense_type", "organization_id"),
                                 ("report_line", "organization_id")):
                fh.write(
                    f"DELETE FROM budget_monthly_snapshots WHERE snapshot_scope='{scope}'"
                    f" AND fiscal_year={year} AND snapshot_date='{date}'"
                    f"\n  AND {owner} IN ({owners});\n"
                )
        fh.writelines(_sql_row(entry) for entry in entries)
        fh.write("COMMIT;\n" + "\nUNION ALL\n".join(checks) + "\nORDER BY snapshot_date;\n")
    os.replace(tmp_path, path)


def dedupe_by_org_period(
    rows: list[dict],
) -> tuple[list[dict], list[tuple[int | str, int, str]]]:
    """Collapse rows on (org, period): PDF 24 point + markdown twin = one point.

    Key is (organization_id, fiscal_year, snapshot_date), plus the holder and the
    channel of a transfer_recipient row, the type of an expense_type row and the name of
    a report_line row. Identical twins collapse silently; conflicting twins keep the first
    and are reported so the caller can refuse rather than guess. Returns (kept, conflicts).
    """
    kept: list[dict] = {}
    conflicts: list[tuple[int | str, int, str]] = []
    for row in rows:
        point = (row["organization_id"], row["fiscal_year"], row["snapshot_date"])
        key = (*point, row.get("holder_organization_id"), row.get("transfer_channel"),
               row.get("expense_type_id"), row.get("line_name"))
        if key in kept:
            if kept[key] != row:
                conflicts.append(point)
            continue
        kept[key] = row
    return list(kept.values()), conflicts


def canonical_batch_hash(
    rows: list[dict], pdf_paths: list[str], parser_version: str
) -> str:
    """sha256 over canonical rows + per-file sha256 + parser version + year/org.

    Rows are sorted by (organization_id, period, scope) and dumped with
    sort_keys so row order never changes the hash. `pdf_paths` contributes
    only file-name + file-sha256 pairs, so a changed PDF forces a re-preview
    even before row values move.
    """
    def _file_sha256(p: str) -> str:
        with open(p, "rb") as fh:
            return hashlib.sha256(fh.read()).hexdigest()

    material = {
        "schema": BATCH_META_SCHEMA,
        "parser_version": parser_version,
        "files": [
            {"name": os.path.basename(p), "sha256": _file_sha256(p)}
            for p in sorted(pdf_paths)
        ],
        "years": sorted({int(r["fiscal_year"]) for r in rows}),
        "orgs": sorted({int(r["organization_id"] or 0) for r in rows}),
        "rows": sorted(
            rows,
            key=lambda r: (
                int(r["organization_id"] or 0),
                int(r["fiscal_year"]),
                str(r["snapshot_date"]),
                str(r["snapshot_scope"]),
                int(r.get("holder_organization_id") or 0),
                str(r.get("transfer_channel") or ""),
                int(r.get("expense_type_id") or 0),
                str(r.get("line_name") or ""),
            ),
        ),
    }
    payload = json.dumps(material, sort_keys=True, ensure_ascii=False).encode(
        "utf-8"
    )
    return hashlib.sha256(payload).hexdigest()


def import_batch_meta(
    rows: list[dict], pdf_paths: list[str], parser_version: str = PARSER_VERSION
) -> dict:
    """Batch identity emitted beside rows: content hash + provenance."""
    return {
        "schema": BATCH_META_SCHEMA,
        "content_hash": canonical_batch_hash(rows, pdf_paths, parser_version),
        "parser_version": parser_version,
        "files": [os.path.basename(p) for p in sorted(pdf_paths)],
        "row_count": len(rows),
    }


def load_org_ids(path):
    with open(path, encoding="utf-8") as fh:
        raw = json.load(fh)
    if not isinstance(raw, dict):
        raise ValueError("ไฟล์ --org-ids ต้องเป็น JSON object แบบ {\"CODE\": id}")
    org_ids = {}
    for code, value in raw.items():
        if isinstance(value, bool):
            raise ValueError(f"รหัสหน่วยงานของ {code} ต้องเป็นตัวเลขจำนวนเต็มบวก")
        try:
            org_id = int(value)
        except (TypeError, ValueError):
            raise ValueError(f"รหัสหน่วยงานของ {code} ต้องเป็นตัวเลข") from None
        if org_id <= 0:
            raise ValueError(f"รหัสหน่วยงานของ {code} ต้องมากกว่า 0")
        org_ids[str(code)] = org_id
    return org_ids


def load_corrections(path: str) -> list[Correction]:
    """Reviewed corrections, a JSON list of objects with the Correction fields."""
    with open(path, encoding="utf-8") as fh:
        raw = json.load(fh)
    if not isinstance(raw, list):
        raise ValueError("ไฟล์ --corrections ต้องเป็น JSON list")
    corrections = []
    for number, item in enumerate(raw, start=1):
        try:
            correction = Correction(
                str(item["snapshot_date"]), str(item["code"]), str(item["field"]),
                float(item["printed"]), float(item["value"]), str(item["reason"]).strip(),
                str(item.get("expense_type", "")))
        except (KeyError, TypeError, ValueError) as error:
            raise ValueError(f"รายการแก้ที่ {number} ไม่ครบ: {error}") from None
        if correction.field not in STORED_FIELDS or not correction.reason:
            raise ValueError(f"รายการแก้ที่ {number}: field ไม่ถูกต้อง หรือไม่มีเหตุผล")
        if correction.expense_type and correction.expense_type not in TYPE_BY_HEADING:
            raise ValueError(f"รายการแก้ที่ {number}: ไม่รู้จักประเภทงบ")
        corrections.append(correction)
    return corrections


def _json_row(entry: Entry, org_ids: dict[str, int]) -> dict:
    key = entry.key
    row = {
        "organization_id": org_ids[key.code] if key.code else None,
        "fiscal_year": key.fiscal_year,
        "snapshot_scope": key.scope,
        "snapshot_date": key.snapshot_date,
        **{f: f"{entry.amounts[f]:.2f}" for f in AMOUNT_FIELDS},
    }
    if key.holder:
        row["holder_organization_id"] = org_ids[key.holder]
        row["transfer_channel"] = key.channel
    if key.expense_type:
        row["expense_type_id"] = key.expense_type
    if key.line:
        row["line_name"] = key.line
        row["line_group"] = entry.line_group
    if entry.note:
        row["note"] = entry.note
    return row


def write_json(
    agg: dict[Key, Entry], path: str, org_ids: dict[str, int], pdf_paths: list[str] | None = None
) -> int:
    codes = {code for key in agg for code in (key.code, key.holder) if code}
    missing = sorted(codes - org_ids.keys())
    if missing:
        raise ValueError(
            "ไม่พบ organization id ใน --org-ids สำหรับรหัส: " + ", ".join(missing)
            + "\nเพิ่มรหัสเหล่านี้ลงในไฟล์ map ก่อน (ห้ามเดา id)"
        )

    rows = [_json_row(e, org_ids) for e in sorted(agg.values(), key=lambda e: e.key.order)]

    # PR-03: a markdown twin of a PDF contributes the same (org, period) rows.
    # Dedupe before hashing/writing so 24 points, not 48, reach the import.
    rows, conflicts = dedupe_by_org_period(rows)
    if conflicts:
        raise ValueError(
            "แถวซ้ำที่ขัดแย้งกันเองสำหรับ (หน่วยงาน, ปี, งวด): "
            + ", ".join(f"{k[0]}/{k[1]}/{k[2]}" for k in conflicts)
        )

    batch = import_batch_meta(rows, pdf_paths or [])

    tmp_path = f"{path}.tmp"
    with open(tmp_path, "w", encoding="utf-8") as fh:
        json.dump(
            {"schema": BATCH_META_SCHEMA, "batch": batch, "rows": rows},
            fh,
            ensure_ascii=False,
            indent=2,
        )
        fh.write("\n")
    os.replace(tmp_path, path)
    return len(rows)


def run_check(agg):
    print(f"\nCHECK {CHECK_CODE} {CHECK_DATE}")
    key = Key(CHECK_CODE, 2568, CHECK_DATE)
    if key not in agg:
        print(f"  FAIL: no {CHECK_CODE} snapshot at {CHECK_DATE} was extracted")
        return False

    values = agg[key].amounts
    ok = True
    for field, expected in CHECK_EXPECTED.items():
        actual = values[field]
        passed = abs(actual - expected) <= CHECK_TOLERANCE
        ok = ok and passed
        print(
            f"  {field}: actual {actual:.2f} | expected {expected:.2f} | "
            + ("PASS" if passed else "FAIL")
        )
    print("CHECK " + ("PASS" if ok else "FAIL"))
    return ok


def main(argv=None):
    parser = argparse.ArgumentParser(description="Import cumulative budget snapshots from PDFs")
    parser.add_argument("--output-json", metavar="PATH", help="write importer JSON rows")
    parser.add_argument("--org-ids", metavar="FILE", help="JSON object mapping organization code -> id")
    parser.add_argument("--check", action="store_true", help="verify the 30 ก.ย. 68 personnel figures")
    parser.add_argument(
        "--allow-unmatched",
        action="store_true",
        help="allow unmatched PDF organization names without failing",
    )
    parser.add_argument(
        "--scope",
        choices=("org_total", "activity_item"),
        default="org_total",
        help="snapshot grain to emit (activity_item is intentionally blocked)",
    )
    parser.add_argument("--docs-dir", default=DOCS_DIR, help="folder holding one folder per year")
    parser.add_argument("--years", nargs="+", default=list(YEARS), metavar="YYYY")
    parser.add_argument("--output-sql", default=OUT_SQL, metavar="PATH")
    parser.add_argument(
        "--expect-pba", action="append", default=[], metavar="YYYY=AMOUNT",
        help="act budget of the plan book for a year; every report must match it",
    )
    parser.add_argument(
        "--corrections", metavar="FILE",
        help="JSON list of reviewed replacements for figures the documents print wrong",
    )
    args = parser.parse_args(argv)

    if args.scope == "activity_item":
        print(BLOCKED_ACTIVITY_ITEM, flush=True)
        return 2

    if args.output_json and not args.org_ids:
        print(
            "--output-json requires --org-ids FILE.\n"
            "Provide a JSON object mapping each organization code to its numeric id, e.g.\n"
            '  {"OPS-HR": 12, "OPS-FIN": 3}\n'
            "Ids are never guessed.",
            flush=True,
        )
        return 2

    pdfs = pdf_files(args.docs_dir, tuple(args.years))
    if not pdfs:
        print(f"No PDFs found under {args.docs_dir}/{{{'|'.join(args.years)}}}/*.pdf", flush=True)
        return 2

    org_ids = {}
    try:
        if args.org_ids:
            org_ids = load_org_ids(args.org_ids)
        corrections = load_corrections(args.corrections) if args.corrections else []
        expected_pba = {int(y): float(v) for y, v in (e.split("=", 1) for e in args.expect_pba)}
    except (OSError, ValueError) as e:
        print(f"argument error: {e}", flush=True)
        return 2

    workers = min(4, cpu_count(), len(pdfs))
    print(f"Extracting {len(pdfs)} PDFs on {workers} workers...", flush=True)
    with Pool(processes=workers) as pool:
        results = pool.map(process_file, [(path, corrections) for path in pdfs])

    agg = aggregate(results)
    issues = [f"{r.name}: {issue}" for r in results for issue in r.issues]
    unmatched = sorted({unit for r in results for unit in r.unmatched})
    if not args.allow_unmatched:
        issues += [f"UNMATCHED unit: {unit}" for unit in unmatched]
    issues += unused_corrections(results, corrections)
    issues += year_issues(agg, expected_pba)
    if issues:
        for issue in issues:
            print(f"ERROR {issue}", flush=True)
        print(f"Aborting: no output written ({len(issues)} problems above).", flush=True)
        return 2

    for result in results:
        for note in result.notes:
            print(f"NOTE {result.name}: {note}", flush=True)

    if args.check and not run_check(agg):
        print("Aborting: no output written (--check failed).", flush=True)
        return 1

    if args.output_json:
        try:
            count = write_json(agg, args.output_json, org_ids, pdfs)
        except (OSError, ValueError) as e:
            print(f"--output-json error: {e}", flush=True)
            return 2
        print(f"JSON: {count} rows -> {args.output_json}", flush=True)

    write_sql(agg, args.output_sql)
    print(f"\nPDFs: {len(pdfs)} | rows: {len(agg)} | SQL -> {args.output_sql}", flush=True)
    print(f"Units left out: {', '.join(unmatched)}" if unmatched else "All units matched.")

    return 0


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    sys.exit(main())
