# -*- coding: utf-8 -*-
"""Read the amount tables of a monthly budget-execution report by column position.

The text order of these PDFs is not the visual order, so every value is placed by
its x position: the amount columns are right-aligned and share the same right edge
on every page of a file. The header decides which columns exist (พรบ.โอนกลับ is in
the reports of June 2569 to September 2569 only), never the file date.

A report holds three kinds of table:

  * unit table       รายละเอียดงบประมาณที่ได้รับจัดสรร..., one unit, usually with a
                     "รวมงบประมาณทั้งสิ้น" row;
  * recipient table  รายละเอียด...โอนจัดสรร / โอนเบิกแทน..., money the unit moved to
                     provincial offices, spent there;
  * notes            plain text, no amount columns.

Nothing is dropped silently: a table that cannot be read becomes an Issue, and a
table whose total row does not add up says so in Table.problem.
"""
import re
import statistics
import unicodedata
from collections.abc import Iterable
from dataclasses import dataclass, field

TOLERANCE = 0.05
# Two pieces of text belong to one row when their centers are this close (points);
# the row pitch of the reports is about 13 points.
ROW_GAP = 4.5
# Row names end left of this x; amounts end right of it.
NAME_LIMIT = 195.0
AMOUNT_LIMIT = 205.0
COLUMN_REACH = 16.0
HEADER_ROWS = 14
TITLE_ROWS = 4
# A row with fewer cells is a title or a note that mentions a number.
AMOUNT_CELLS = 5

COLUMNS_RETURNED = (
    "allocated_pba", "allocated_received", "act_returned", "transfer", "net_budget",
    "disbursed", "pending", "po_commitment", "total_used", "remaining", "pct_spent", "pct_used",
)
COLUMNS_PLAIN = tuple(c for c in COLUMNS_RETURNED if c != "act_returned")
MONEY = COLUMNS_RETURNED[:10]
DERIVED = ("net_budget", "total_used", "remaining")
# Columns a row states itself; complete() works out the others.
MEASURES = tuple(c for c in MONEY if c not in DERIVED)

UNIT_TITLE = "รายละเอียดงบประมาณที่ได้รับจัดสรร"
UNIT_TOTAL = "รวมงบประมาณทั้งสิ้น"
NOTES = "หมายเหตุ"
# The quarterly targets below a table; some tables print them without the word above.
NOTE_RE = re.compile(rf"^({NOTES}|[-–]?ไตรมาสที่\d+ร้อยละ)")
RECIPIENT_TOTAL_RE = re.compile(r"^รวม.*ทั้งสิ้น")
PLAN_RE = re.compile(r"^แผนงาน(?!/)")  # "แผนงาน/ผลผลิต/..." is the column header
NUMBER_RE = re.compile(r"^\(?-?[\d,]+(\.\d+)?\)?$")
DASHES = ("-", "–")

# A recipient table leaves the columns of the act budget blank.
RECIPIENT_BLANK = ("allocated_pba", "allocated_received", "act_returned")

# word: (x0, y0, x1, y1, text), the shape PyMuPDF returns.
Word = tuple[float, float, float, float, str]
Amounts = dict[str, float]


@dataclass(frozen=True)
class Row:
    name: str
    text: str
    cells: tuple[tuple[float, str], ...]


@dataclass(frozen=True)
class Page:
    number: int
    title: str
    unit: str
    has_returned: bool
    rows: tuple[Row, ...]


@dataclass(frozen=True)
class Line:
    name: str
    amounts: Amounts


@dataclass
class Table:
    """One table. ``printed`` is its total row as the document shows it."""
    unit: str
    channel: str | None
    pages: list[int]
    printed: Amounts
    lines: list[Line] = field(default_factory=list)

    @property
    def total(self) -> Amounts:
        return complete(self.printed)

    @property
    def problem(self) -> str | None:
        blank = RECIPIENT_BLANK if self.channel else ("act_returned",)
        return identity_error(self.printed, blank)


@dataclass(frozen=True)
class Issue:
    page: int
    message: str


def norm(text: str) -> str:
    text = unicodedata.normalize("NFC", text.replace("ํา", "ำ"))
    return re.sub(r"\s+", " ", text).strip()


def squeeze(text: str) -> str:
    """Text without spaces: the PDFs split Thai words at arbitrary places."""
    return re.sub(r"\s+", "", norm(text))


def to_number(text: str) -> float:
    if text in DASHES:
        return 0.0
    value = float(text.strip("()").replace(",", ""))
    return -value if text.startswith("(") else value


def join_signs(cells: list[tuple[float, str]]) -> tuple[tuple[float, str], ...]:
    """Put a loose minus sign back on its number.

    Some cells print the sign at their left edge, apart from the number. It then
    stands just right of the column before, much closer than the next column can be;
    a dash that means zero stands at the right edge of its own column.
    """
    joined: list[tuple[float, str]] = []
    sign = ""
    for x, text in cells:
        if text in DASHES and joined and not sign and x - joined[-1][0] <= COLUMN_REACH:
            sign = "-"
            continue
        joined.append((x, sign + text if text not in DASHES else text))
        sign = ""
    return tuple(joined)


def rows_from_words(words: list[Word]) -> tuple[Row, ...]:
    groups: list[list[Word]] = []
    center = 0.0
    for word in sorted(words, key=lambda w: (w[1] + w[3]) / 2):
        middle = (word[1] + word[3]) / 2
        if groups and middle - center <= ROW_GAP:
            groups[-1].append(word)
        else:
            groups.append([word])
            center = middle
    rows = []
    for group in groups:
        group.sort(key=lambda w: w[0])
        amounts = [
            w for w in group
            if w[2] > AMOUNT_LIMIT and (NUMBER_RE.match(w[4]) or w[4] in DASHES)
        ]
        name = " ".join(w[4] for w in group if w[0] < NAME_LIMIT and w not in amounts)
        cells = join_signs([(w[2], w[4]) for w in amounts])
        rows.append(Row(norm(name), norm(" ".join(w[4] for w in group)), cells))
    return tuple(rows)


def page_from_rows(number: int, rows: tuple[Row, ...]) -> Page:
    title = unit = ""
    for index, row in enumerate(rows[:TITLE_ROWS]):
        if squeeze(row.text).startswith("รายละเอียด"):
            title = squeeze(row.text)
            unit = rows[index + 1].text if index + 1 < len(rows) else ""
            break
    has_returned = any("โอนกลับ" in squeeze(row.text) for row in rows[:HEADER_ROWS])
    return Page(number, title, unit, has_returned, rows)


def pages_from_sheets(sheets: Iterable[list[Word]]) -> list[Page]:
    """One Page per table title, numbered by its sheet.

    Since the reports of 2570 a sheet can hold two tables, and the title of a table can
    stand alone at the foot of the sheet before it.
    """
    pages: list[Page] = []
    loose: Page | None = None  # a title that waits for its table
    for number, words in enumerate(sheets, start=1):
        rows = rows_from_words(words)
        if loose:
            if page_from_rows(number, rows).title:
                pages.append(loose)
            else:
                rows = (*loose.rows, *rows)
        starts = [i for i, row in enumerate(rows) if _is_title(row) and (
            i >= TITLE_ROWS or any(len(above.cells) >= AMOUNT_CELLS for above in rows[:i]))]
        parts = [page_from_rows(number, rows[start:end])
                 for start, end in zip([0, *starts], [*starts, len(rows)])]
        loose = None
        if starts and all(len(row.cells) < AMOUNT_CELLS for row in parts[-1].rows):
            loose = parts.pop()
        pages.extend(parts)
    return [*pages, loose] if loose else pages


def _is_title(row: Row) -> bool:
    text = squeeze(row.text)
    return text.startswith(UNIT_TITLE) or (
        text.startswith("รายละเอียด") and channel_of(text) is not None)


def read_pages(path: str) -> list[Page]:
    import pymupdf  # imported here so the table rules can be tested without it

    with pymupdf.open(path) as document:
        return pages_from_sheets([w[:5] for w in page.get_text("words")] for page in document)


def columns_of(page: Page) -> tuple[str, ...]:
    return COLUMNS_RETURNED if page.has_returned else COLUMNS_PLAIN


def column_edges(pages: list[Page]) -> dict[bool, list[float]]:
    """Right edge of each column, from the rows that fill every column."""
    edges = {}
    for has_returned in {page.has_returned for page in pages}:
        width = len(COLUMNS_RETURNED if has_returned else COLUMNS_PLAIN)
        full = [
            [x for x, _ in row.cells]
            for page in pages if page.has_returned == has_returned and page.title
            for row in page.rows if len(row.cells) == width
        ]
        if full:
            edges[has_returned] = [statistics.median(column) for column in zip(*full)]
    return edges


def read_amounts(page: Page, row: Row, edges: dict[bool, list[float]]) -> Amounts:
    """Amounts of a row by column; a missing cell is absent from the result."""
    columns = columns_of(page)
    positions = edges.get(page.has_returned)
    if positions is None:
        return {}
    amounts: Amounts = {}
    for x, text in row.cells:
        index = min(range(len(positions)), key=lambda i: abs(positions[i] - x))
        if abs(positions[index] - x) <= COLUMN_REACH and columns[index] not in amounts:
            amounts[columns[index]] = to_number(text)
    return amounts


def complete(amounts: Amounts) -> Amounts:
    """All money columns, with the two derived ones computed.

    The report drops the minus sign of an overspent คงเหลือ, so remaining is
    recomputed and only its size is compared.
    """
    full = {column: round(amounts.get(column, 0.0), 2) for column in MONEY}
    full["net_budget"] = round(
        full["allocated_received"] + full["act_returned"] + full["transfer"], 2)
    full["total_used"] = round(full["disbursed"] + full["pending"] + full["po_commitment"], 2)
    full["remaining"] = round(full["net_budget"] - full["total_used"], 2)
    return full


def measures(amounts: Amounts) -> Amounts:
    return {field: round(amounts.get(field, 0.0), 2) for field in MEASURES}


def plus(left: Amounts, right: Amounts, sign: int = 1) -> Amounts:
    return {field: round(left[field] + sign * right[field], 2) for field in MEASURES}


def is_zero(amounts: Amounts) -> bool:
    return all(abs(value) <= TOLERANCE for value in amounts.values())


def is_plan(row: Row | Line) -> bool:
    return bool(PLAN_RE.match(squeeze(row.name)))


def is_note(row: Row | Line) -> bool:
    return bool(NOTE_RE.match(squeeze(row.name)))


def identity_error(amounts: Amounts, may_be_blank: tuple[str, ...]) -> str | None:
    """Why the printed row cannot be trusted, or None."""
    missing = [c for c in MONEY if c not in amounts and c not in may_be_blank]
    if missing:
        return f"อ่านไม่ได้ {', '.join(missing)}"
    full = complete(amounts)
    for column in DERIVED:
        printed = amounts.get(column, 0.0)
        if abs(abs(printed) - abs(full[column])) > TOLERANCE:
            return f"{column} ในเอกสาร {printed:,.2f} คำนวณได้ {full[column]:,.2f}"
    return None


def channel_of(title: str) -> str | None:
    """Transfer channel of a recipient table title."""
    if "เบิกแทน" in title:
        return "on_behalf"
    return "allocate" if "โอนจัดสรร" in title else None


def _lines(page: Page, edges: dict[bool, list[float]]) -> list[Line]:
    """Every row of the page; a plan name often stands without amounts."""
    return [Line(row.name or row.text, read_amounts(page, row, edges)) for row in page.rows]


def _total_row(page: Page, is_unit: bool) -> Row | None:
    for row in page.rows:
        text = squeeze(row.text)
        if len(row.cells) < AMOUNT_CELLS:
            continue
        if text.startswith(UNIT_TOTAL) if is_unit else RECIPIENT_TOTAL_RE.match(text):
            return row
    return None


def _first_plan_amounts(page: Page, edges: dict[bool, list[float]]) -> Amounts | None:
    """Amounts of the plan that opens a page, when the page opens with a plan."""
    body = [row for row in page.rows if row.name or row.cells]
    start = next((i for i, row in enumerate(body) if is_plan(row)), None)
    if start is None:
        return None
    before = [row for row in body[:start] if read_amounts(page, row, edges).get("allocated_pba")]
    if before or start > HEADER_ROWS:
        return None
    for row in body[start:start + 4]:
        amounts = read_amounts(page, row, edges)
        if amounts.get("allocated_pba"):
            return amounts
    return None


def _plan_sum(table: Table) -> float:
    """พ.ร.บ. of the plans of a table. A plan row without amounts counts the first row
    below it that has some: part of the plan, so the sum is never too large."""
    total, is_open = 0.0, False
    for line in table.lines:
        if is_plan(line):
            is_open = True
        elif is_note(line):
            is_open = False
        amount = line.amounts.get("allocated_pba", 0.0)
        if is_open and (amount or is_plan(line) and not is_zero(line.amounts)):
            total, is_open = total + amount, False
    return round(total, 2)


def read_tables(pages: list[Page]) -> tuple[list[Table], list[Issue]]:
    edges = column_edges(pages)
    tables: list[Table] = []
    issues: list[Issue] = []
    current: Table | None = None

    for page in pages:
        width = len(columns_of(page))
        if not page.title:
            if any(len(row.cells) >= width for row in page.rows):
                issues.append(Issue(page.number, "ตารางยอดเงินที่ไม่มีหัวเรื่อง"))
            continue

        is_unit = page.title.startswith(UNIT_TITLE)
        channel = None if is_unit else channel_of(page.title)
        lines = _lines(page, edges)
        has_amounts = any(line.amounts for line in lines)
        if not is_unit and channel is None:
            if has_amounts:
                issues.append(Issue(page.number, f"หัวเรื่องที่ไม่รู้จัก: {page.title[:60]}"))
            continue

        unit = norm(page.unit)
        total_row = _total_row(page, is_unit)
        if total_row is not None:
            current = Table(unit, channel, [page.number], read_amounts(page, total_row, edges), lines)
            tables.append(current)
            continue

        same_table = (current is not None and current.channel == channel
                      and squeeze(current.unit) == squeeze(unit))
        opening = _first_plan_amounts(page, edges) if is_unit else None
        if opening is not None and not (same_table and _is_part_of(current, opening)):
            current = Table(unit, channel, [page.number], opening, lines)
            tables.append(current)
        elif same_table:
            current.pages.append(page.number)
            current.lines.extend(lines)
        elif has_amounts:
            issues.append(Issue(page.number, f"ตารางไม่มีแถวรวม: {unit[:60]}"))
    return tables, issues


def _is_part_of(table: Table, opening: Amounts) -> bool:
    """A plan that opens a page belongs to the table before it when the plans of
    that table do not yet reach its own total."""
    return _plan_sum(table) + opening["allocated_pba"] <= table.total["allocated_pba"] + TOLERANCE
