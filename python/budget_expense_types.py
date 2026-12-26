# -*- coding: utf-8 -*-
"""Split one report table by expense type (งบบุคลากร, งบดำเนินงาน, ...).

The type headings carry amounts, and in most tables they add up to the total row.
The rest follow a few habits of the documents:

  * a heading without amounts, or with zeros above rows that have amounts, takes what
    the other headings leave of the total;
  * "งบรายจ่ายอื่น (กิจกรรมที่ N)" below a plain "งบรายจ่ายอื่น" is already part of it;
  * headings nested under another one repeat its amount as a breakdown;
  * one heading alone can be such a part of งบรายจ่ายอื่น too, beside rows that name no
    type: then the headings exceed the total row by exactly its amounts;
  * a plan or a table that names no type at all is reported as untyped, never guessed.

Whatever is still left over is a problem: the caller must not store the split. So is a
heading that would have to take a negative budget or a negative spending.
"""
import re
from dataclasses import dataclass

from budget_report_tables import (
    MEASURES, TOLERANCE, Amounts, Line, Table, complete, is_plan, is_zero, measures, plus, squeeze,
)

PERSONNEL, OPERATIONS, INVESTMENT, OTHER, SUBSIDY = 1, 2, 3, 4, 5
# Ids are the first five rows of expense_types (migration 022), equal in every database.
TYPE_BY_HEADING = {
    "งบบุคลากร": PERSONNEL,
    "งบดำเนินงาน": OPERATIONS,
    "งบลงทุน": INVESTMENT,
    "งบรายจ่ายอื่น": OTHER,
    "งบเงินอุดหนุน": SUBSIDY,
    "งบเงินอุหนุน": SUBSIDY,  # misspelled in the reports of one unit
}
# Everything but the two movement columns: these cannot be negative.
STOCKS = tuple(field for field in MEASURES if field not in ("act_returned", "transfer"))
# A list dash, or vowels and tone marks of a hidden text layer, before the heading.
HEADING_NOISE_RE = re.compile("^[ใ\u0e31\u0e34-\u0e3a\u0e47-\u0e4e\\-–•]+")
ACTIVITY_PART = "(กิจกรรมที่"


@dataclass(frozen=True)
class Heading:
    type_id: int
    amounts: Amounts
    is_part: bool
    has_rows: bool  # rows with amounts stand between it and the next heading or plan


@dataclass(frozen=True)
class Split:
    by_type: dict[int, Amounts]
    untyped: Amounts | None = None
    problem: str | None = None
    nested: Amounts | None = None  # of the one heading counted under งบรายจ่ายอื่น


def type_of(name: str) -> int | None:
    text = HEADING_NOISE_RE.sub("", squeeze(name))
    return next((id_ for heading, id_ in TYPE_BY_HEADING.items() if text.startswith(heading)), None)


def _headings(lines: list[Line]) -> list[Heading]:
    found = []
    for index, line in enumerate(lines):
        type_id = type_of(line.name)
        if type_id is None:
            continue
        has_rows = False
        for below in lines[index + 1:]:
            if type_of(below.name) is not None or is_plan(below):
                break
            has_rows = has_rows or not is_zero(measures(below.amounts))
        found.append(Heading(
            type_id, measures(line.amounts), ACTIVITY_PART in squeeze(line.name), has_rows))
    return found


def _without_repeats(headings: list[Heading]) -> list[Heading]:
    """Headings that count: no activity part of a plain heading, no breakdown."""
    own: list[Heading] = []
    for heading in headings:
        if heading.is_part and any(
                h.type_id == heading.type_id and not h.is_part for h in own):
            continue
        own.append(heading)

    kept = []
    index = 0
    while index < len(own):
        kept.append(own[index])
        index += 1 + _breakdown_length(own[index], own[index + 1:])
    return kept


def _breakdown_length(outer: Heading, following: list[Heading]) -> int:
    """How many of the next headings add up to this one; one alone proves nothing."""
    if is_zero(outer.amounts):
        return 0
    total = measures({})
    for count, heading in enumerate(following, start=1):
        total = plus(total, heading.amounts)
        if count >= 2 and is_zero(plus(outer.amounts, total, -1)):
            return count
    return 0


def _part_of_the_one_before(
    headings: list[Heading], rest: Amounts
) -> tuple[Heading, Heading] | None:
    """(outer, inner) when leaving out one heading makes the others reach the total row,
    and it follows a งบรายจ่ายอื่น large enough to hold it. Two such headings prove nothing,
    and neither does a transfer alone: it can balance another row by chance."""
    found = [
        (outer, inner) for outer, inner in zip(headings, headings[1:])
        if outer.type_id == OTHER
        and any(inner.amounts[f] > TOLERANCE for f in STOCKS)
        and all(outer.amounts[f] >= inner.amounts[f] - TOLERANCE for f in STOCKS)
        and is_zero(plus(rest, inner.amounts))
    ]
    return found[0] if len(found) == 1 else None


def owning_types(table: Table, corrected: dict[int, Amounts] | None = None) -> list[int]:
    """For each type heading, in order, the type its money is counted under: a heading
    nested as a breakdown belongs to the one around it."""
    headings = _headings(table.lines)
    owners: list[int] = []
    for index, heading in enumerate(headings):
        if index < len(owners):
            continue
        nested = _breakdown_length(heading, headings[index + 1:])
        owners.extend([heading.type_id] * (1 + nested))
    _, _, part = _tally(table, _without_repeats(headings), corrected)
    if part:
        outer, inner = part
        start = next(i for i, heading in enumerate(headings) if heading is inner)
        end = start + 1 + _breakdown_length(inner, headings[start + 1:])
        owners[start:end] = [outer.type_id] * (end - start)
    return owners


def _tally(
    table: Table, headings: list[Heading], corrected: dict[int, Amounts] | None
) -> tuple[dict[int, Amounts], Amounts, tuple[Heading, Heading] | None]:
    """Sums per type, what they leave of the total row, and the nested heading if any."""
    by_type: dict[int, Amounts] = {}
    for type_id, amounts in [
        *((h.type_id, h.amounts) for h in headings), *(corrected or {}).items(),
    ]:
        by_type[type_id] = plus(by_type.get(type_id, measures({})), measures(amounts))
    rest = measures(table.total)
    for amounts in by_type.values():
        rest = plus(rest, amounts, -1)
    return by_type, rest, _part_of_the_one_before(headings, rest)


def _untyped_plans(lines: list[Line]) -> Amounts:
    """Sum of the plans that have amounts but no type heading below them."""
    total = measures({})
    plans = [i for i, line in enumerate(lines) if is_plan(line)]
    for start, end in zip(plans, [*plans[1:], len(lines)]):
        if all(type_of(line.name) is None for line in lines[start:end]):
            total = plus(total, measures(lines[start].amounts))
    return total


def split_by_type(table: Table, corrected: dict[int, Amounts] | None = None) -> Split:
    """Amounts per expense type, adding up to the total row of the table.

    ``corrected`` holds what a reviewed correction adds to the printed amounts of a type.
    """
    headings = _without_repeats(_headings(table.lines))
    by_type, rest, part = _tally(table, headings, corrected)
    nested = None
    if part:
        _, inner = part
        nested = complete(inner.amounts)
        by_type[inner.type_id] = plus(by_type[inner.type_id], inner.amounts, -1)
        rest = plus(rest, inner.amounts)
    untyped = None
    if not is_zero(rest):
        open_types = {h.type_id for h in headings if is_zero(h.amounts) and h.has_rows}
        is_plausible = all(rest[field] >= -TOLERANCE for field in STOCKS)
        if len(open_types) == 1 and is_plausible:
            type_id = open_types.pop()
            by_type[type_id] = plus(by_type[type_id], rest)
        elif not headings or is_zero(plus(rest, _untyped_plans(table.lines), -1)):
            untyped = complete(rest)
        else:
            shown = ", ".join(f"{field} {value:,.2f}" for field, value in rest.items() if value)
            return Split({}, problem=f"ยอดแยกประเภทงบไม่ครบยอดรวมของตาราง ต่างกัน {shown}")
    return Split(
        {type_id: complete(amounts) for type_id, amounts in by_type.items()
         if not is_zero(amounts)},
        untyped, nested=nested)
