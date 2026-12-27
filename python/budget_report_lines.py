# -*- coding: utf-8 -*-
"""Read the named rows of a report table: budget items, and integrated plans.

The type headings (budget_expense_types) say how much each expense type has. Two more
questions need the rows below and above them:

  * which part of a type is capital spending: the plan book of each year decides that
    item by item (computer maintenance and long car rentals are in งบดำเนินงาน, yet it
    counts them as รายจ่ายลงทุน), so an admin picks the items and this module names them;
  * how much belongs to the integrated plans (แผนงานบูรณาการ), a part of the same money.

A row is reported as printed. Groups and their items both appear, with ``parent`` naming
the group when its amounts equal the sum of the rows below it; nothing here adds up to
the type, and nothing may be added up that includes a group and its items.
"""
import re
from dataclasses import dataclass, replace

from budget_expense_types import OPERATIONS, OTHER, SUBSIDY, owning_types, type_of
from budget_report_tables import (
    HEADER_ROWS, NOTES, UNIT_TITLE, Amounts, Line, Table, is_note, is_plan, is_zero, measures,
    norm, plus, squeeze,
)

# งบบุคลากร is always recurring and งบลงทุน always capital: their items are not needed.
ITEM_TYPES = (OPERATIONS, OTHER, SUBSIDY)
NAME_MAX_LENGTH = 255
MARKER_RE = re.compile(r"^\s*(?:[-–•]\s*|\d+[.)]\s*)+")
NUMBERS_ONLY_RE = re.compile(r"^[\d,.()\-–\s]+$")
# The last rows of the column header; one page may lack either.
HEADER_ENDS = ("แผนงาน/", "ตามพรบ")
INTEGRATED_RE = re.compile(r"^แผนงาน:?บูรณา")
BELOW_PLAN_RE = re.compile(r"^(โครงการ|ผลผลิต|กิจกรรม|แผนงาน)")


@dataclass(frozen=True)
class ReportLine:
    """type_id is None for an integrated plan."""
    type_id: int | None
    name: str
    amounts: Amounts
    parent: str = ""


@dataclass(frozen=True)
class _Row:
    name: str
    amounts: Amounts
    is_item: bool  # printed with a dash or a number


def _body(lines: list[Line]) -> list[Line]:
    """The rows without the title and column headers that every page repeats."""
    body = []
    header_end = -1
    for index, line in enumerate(lines):
        if squeeze(line.name).startswith(UNIT_TITLE):
            header_end = index + max(
                offset for offset, row in enumerate(lines[index:index + HEADER_ROWS])
                if offset == 0 or squeeze(row.name).startswith(HEADER_ENDS))
        if index > header_end:
            body.append(line)
    return body


def _rows(lines: list[Line]) -> list[_Row]:
    """Rows with amounts; a name that wraps over two or three lines is put together."""
    rows: list[_Row] = []
    above = ""  # a first line of a name whose amounts stand on the next line
    for line in lines:
        is_marked = bool(MARKER_RE.match(line.name)) and not NUMBERS_ONLY_RE.match(line.name)
        if not line.amounts:
            if is_marked or not rows or above:
                above = f"{above} {line.name}".strip()
            else:
                rows[-1] = replace(rows[-1], name=f"{rows[-1].name} {line.name}")
            continue
        name = above if NUMBERS_ONLY_RE.match(line.name) else line.name
        rows.append(_Row(name, measures(line.amounts), bool(MARKER_RE.match(name))))
        above = ""
    return [
        replace(row, name=norm(MARKER_RE.sub("", row.name))[:NAME_MAX_LENGTH])
        for row in rows if not is_zero(row.amounts)
    ]


def _parents(rows: list[_Row]) -> list[int | None]:
    """Index of the innermost group around each row.

    A row is a group when the rows below it add up to its amounts. One row alone proves
    it only for a heading: two items next to each other may well cost the same.
    """
    ends = [index + 1 for index in range(len(rows))]
    for index in range(len(rows) - 1, -1, -1):
        total, below, count = measures({}), index + 1, 0
        while below < len(rows):
            total = plus(total, rows[below].amounts)
            below, count = ends[below], count + 1
            if is_zero(plus(rows[index].amounts, total, -1)) and (
                    count > 1 or not rows[index].is_item):
                ends[index] = below
                break
    return [
        max((group for group in range(index) if ends[group] > index), default=None)
        for index in range(len(rows))
    ]


def _block_lines(type_id: int, rows: list[_Row]) -> list[ReportLine]:
    parents = _parents(rows)
    found = []
    for index, row in enumerate(rows):
        around, parent = [], parents[index]
        while parent is not None:
            around.append(rows[parent].name)
            parent = parents[parent]
        # The plan book classifies the act budget, so a row without any is never picked.
        if not row.name or row.amounts["allocated_pba"] <= 0:
            continue
        if squeeze(row.name) in map(squeeze, around):
            continue  # a group and its only item print the same name
        found.append(ReportLine(type_id, row.name, row.amounts, around[0] if around else ""))
    return found


def item_lines(table: Table, corrected: dict[int, Amounts] | None = None) -> list[ReportLine]:
    """Rows with an act budget under the types whose items can be capital spending."""
    found: list[ReportLine] = []
    owners = iter(owning_types(table, corrected))
    type_id, block = None, []
    for line in [*_body(table.lines), Line(NOTES, {})]:
        is_heading = type_of(line.name) is not None
        if not (is_heading or is_plan(line) or is_note(line)):
            block.append(line)
            continue
        if type_id in ITEM_TYPES:
            found.extend(_block_lines(type_id, _rows(block)))
        type_id, block = next(owners) if is_heading else None, []
    return found


def integrated_plans(table: Table) -> list[ReportLine]:
    """Integrated plans of a table; a transfer table has its amounts at the types."""
    found: list[ReportLine] = []
    body = _body(table.lines)
    starts = [index for index, line in enumerate(body) if is_plan(line)]
    for start, end in zip(starts, [*starts[1:], len(body)]):
        if not INTEGRATED_RE.match(squeeze(body[start].name)):
            continue
        name = body[start].name
        for line in body[start + 1:end]:
            if NUMBERS_ONLY_RE.match(line.name):
                continue  # the amounts of the plan, printed between two lines of its name
            if line.amounts or BELOW_PLAN_RE.match(squeeze(line.name)):
                break
            name = f"{name} {line.name}"
        amounts = measures(body[start].amounts)
        if is_zero(amounts):
            for line in body[start + 1:end]:
                if type_of(line.name) is not None:
                    amounts = plus(amounts, measures(line.amounts))
        if not is_zero(amounts):
            found.append(ReportLine(None, plan_name(name), amounts))
    return found


def plan_name(text: str) -> str:
    """One spelling per plan: units write the same plan in several ways."""
    text = norm(text).replace("ดิจิตอล", "ดิจิทัล").replace(" :", "").replace(":", "")
    return re.sub(r"^แผนงาน\s*บูรณา(?:การ)?\s*", "แผนงานบูรณาการ", text)[:NAME_MAX_LENGTH]
