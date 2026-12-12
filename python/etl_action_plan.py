# -*- coding: utf-8 -*-
"""PR 3C ETL: แผนปฏิบัติการและแผนการใช้จ่ายงบประมาณ (สป.ยธ.) → staging JSON.

Reads the two markdown action-plan documents (2569 / 2570) and emits the rows
the budget-document schema expects:

  * budget_line_items        leaf รายการค่าใช้จ่าย rows (stable row shapes only)
  * kpi_definitions          ตัวชี้วัดระดับผลผลิต/โครงการ/กิจกรรม
  * kpi_targets              quarterly targets (period_type='quarterly')
  * kpi_target_organizations responsible units named by the indicator row
  * budget_quarterly_plans   activity rows whose Q1..Q4 baht sum to the annual

Reconciliation gates (--check):

  * the seven แผนงาน totals sum to the published total for each year. 2569's
    intro prints 1,022,300 for แผนงาน 7 but the document itself notes the
    detail tables say 879,500; the check uses the documented table value and
    reports the correction.
  * every parsed KPI indicator's quarterly targets sum to its annual target.
  * every emitted quarterly-plan row's Q1..Q4 sums to its annual amount, and
    the emitted rows cover each แผนงาน total exactly.

No database driver, no file writes unless --output-json is given. Stdlib only.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
from typing import Any

from etl_common import NUM_RE, fmt, parse_amount, read_lines, strip_md
from etl_common import find_documents as _find_documents

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOCS_DIR = os.path.join(ROOT, "secrets", "docs")
YEARS = (2569, 2570)
ORG_CODE = "MOJ-OPS"
KPI_SOURCE_CODE = "OPS_PLAN"
TOLERANCE = 0.01

PLAN_TOTAL_RE = re.compile(
    r"^\d+\.\s+(.+?)\s+จำนวนเงิน\s+\*\*([\d,]+(?:\.\d+)?)\s*บาท\*\*"
)
STATED_TOTAL_RE = re.compile(
    r"จำนวนเงินทั้งสิ้น\s+\*\*([\d,]+(?:\.\d+)?)\s*บาท\*\*"
)
CORRECTION_RE = re.compile(
    r"ในตารางรายละเอียด[^)]*?ระบุ\s+([\d,]+(?:\.\d+)?)\s*บาท"
)
ITEM_MARK_RE = re.compile(r"^(?:\d+(?:\.\d+)?\)|-)")

BLOCKED_MULTIYEAR = (
    "BLOCKED: the page-10 รายการผูกพันข้ามปี table is not emitted here.\n"
    "  * This ETL's documented output keys do not include multi_year_commitments;\n"
    "    the aggregate §7 table is extracted by python/etl_khaodaeng_moj.py.\n"
    "  * The page-10 rows carry construction-item names but no plan/project/\n"
    "    activity ids, so a loader would still need a reviewed name map."
)
BLOCKED_QUARTERLY_NOTE = (
    "NOTE: budget_quarterly_plans emits activity-level rows only. The §1.2\n"
    "  project/ผลผลิต subtotal rows are skipped because their quarterly amounts\n"
    "  do not add up to their own annual totals in the source document."
)

QUARTERLY_TOLERANCE = 0.05


def _amount(value: Any) -> float | None:
    if value is None:
        return None
    if isinstance(value, (int, float)):
        return float(value)
    return parse_amount(str(value))


def validate_detail_batch(rows: list[dict[str, Any]]) -> list[str]:
    """PR-07 grain gate: a publish batch holds detail rows only.

    Detail rows carry an expense_code; summary/subtotal rows (empty code,
    allocated_pba present) are never summed with detail rows. Mixed-grain
    batches and summary-only batches both fail.
    """
    errors: list[str] = []
    has_detail = any((r.get("expense_code") or "").strip() for r in rows)
    has_summary = any(
        not (r.get("expense_code") or "").strip() and r.get("allocated_pba") is not None
        for r in rows
    )
    if has_summary and has_detail:
        errors.append("mixed grain: summary rows must not be summed with detail rows")
    elif has_summary:
        errors.append("summary rows only: detail rows required")
    elif rows and not has_detail:
        errors.append("missing detail rows: expense_code required")
    return errors


def validate_kpi_linkage(batch: dict[str, Any]) -> list[str]:
    """PR-07 publish gate: every KPI target row needs org + period.

    Bridge rows (kpi_target_organizations) are the source of truth for
    ownership; a target without a bridge row (or with an unresolved
    organization_code) blocks publish. Quarterly targets need
    period_value 1-4; yearly targets need none.
    """
    errors: list[str] = []
    targets = batch.get("kpi_targets", [])
    bridges = batch.get("kpi_target_organizations", [])
    bridge_codes = {
        (b.get("kpi_code"), b.get("fiscal_year"))
        for b in bridges
        if (b.get("organization_code") or "").strip()
    }
    for t in targets:
        code = t.get("kpi_code") or t.get("code") or "?"
        year = t.get("fiscal_year")
        period_type = (t.get("period_type") or "").strip()
        period_value = t.get("period_value")
        if period_type == "quarterly":
            try:
                pv = int(period_value)  # type: ignore[arg-type]
            except (TypeError, ValueError):
                errors.append(f"{code}: quarterly target missing period_value")
                pv = -1
            if pv < 1 or pv > 4:
                errors.append(f"{code}: quarterly period_value must be 1-4")
        elif period_type == "yearly":
            if period_value is not None and str(period_value).strip() not in ("", "None"):
                errors.append(f"{code}: yearly target must not carry period_value")
        elif period_type:
            errors.append(f"{code}: unknown period_type {period_type!r}")
        else:
            errors.append(f"{code}: period_type required")
        if (code, year) not in bridge_codes:
            errors.append(f"{code}: missing organization bridge row for {year}")
    return errors


def validate_quarterly_batch(rows: list[dict[str, Any]]) -> list[str]:
    """PR-07 gate: q1+q2+q3+q4 equals total_amount within 0.05 baht."""
    errors: list[str] = []
    for r in rows:
        vals = [_amount(r.get(k)) for k in ("q1_amount", "q2_amount", "q3_amount", "q4_amount", "total_amount")]
        if any(v is None for v in vals):
            errors.append(f"{r.get('activity_name') or '?'}: missing quarter amount")
            continue
        if abs(sum(vals[:4]) - vals[4]) > QUARTERLY_TOLERANCE + 1e-9:
            errors.append(
                f"{r.get('activity_name') or '?'}: quarters do not sum to total within 0.05 baht"
            )
    return errors


def find_documents() -> dict[int, str]:
    return _find_documents(DOCS_DIR, YEARS, "*แผนปฏิบัติการ*{year}*.md")


def clean_name(s: str) -> str:
    s = strip_md(s)
    s = re.sub(r"\s*\(หน้า.*$", "", s)
    s = re.sub(r"\s*-\s*รวม\s+[\d,]+(?:\.\d+)?\s*บาท.*$", "", s)
    s = re.sub(r"\s*\([\d,]+(?:\.\d+)?\s*บาท\)\s*$", "", s)
    return s.strip(" :").strip()


def split_prefixed(s: str, prefix_re: str) -> str:
    m = re.match(prefix_re, s)
    return clean_name(m.group(1)) if m else clean_name(s)


def parse_plan_totals(lines: list[str], year: int) -> tuple[list[dict[str, Any]], float | None]:
    """Intro plan list -> [{name, intro_amount, amount}], stated grand total.

    `amount` applies the document's own "ในตารางรายละเอียดระบุ ..." correction.
    """
    head = lines[: next((i for i, l in enumerate(lines) if l.startswith("## สารบัญ")), 200)]
    plans: list[dict[str, Any]] = []
    stated = None
    for line in head:
        if stated is None:
            m = STATED_TOTAL_RE.search(line)
            if m:
                stated = parse_amount(m.group(1))
        m = PLAN_TOTAL_RE.match(line)
        if not m:
            continue
        name = clean_name(m.group(1))
        intro = parse_amount(m.group(2))
        correction = CORRECTION_RE.search(line)
        amount = parse_amount(correction.group(1)) if correction else intro
        plans.append(
            {
                "name": name,
                "intro_amount": intro,
                "amount": amount,
                "corrected": bool(correction),
            }
        )
    return plans, stated


def _table_cells(line: str) -> list[str]:
    return [c.strip() for c in line.strip().strip("|").split("|")]


def _is_table_sep(line: str) -> bool:
    return line.startswith("|") and set(line.replace("|", "").replace("-", "").strip()) <= {" ", ":"}


def _table_code(cell: str) -> bool:
    """A row code looks like 'สก F 10 0 10 01' or 'ปสจ. E 31 2 20 11'."""
    cell = strip_md(cell)
    return bool(cell) and bool(re.search(r"[A-Z]{1,3}\s+\d", cell))


def _item_from_cells(cells: list[str]) -> tuple[str, str, float] | None:
    if len(cells) < 3 or not _table_code(cells[0]):
        return None
    amount = parse_amount(cells[2])
    if amount is None or not re.fullmatch(r"[\d,]+(?:\.\d+)?", strip_md(cells[2])):
        return None
    return strip_md(cells[0]), strip_md(cells[1]), amount


def _parse_detail_candidates(lines: list[str]) -> list[dict[str, Any]]:
    """Stable line shapes -> candidate item rows, with subtotal lookahead."""
    candidates: list[dict[str, Any]] = []
    block = 0

    for i, line in enumerate(lines):
        if line.startswith("#"):
            block += 1
            continue
        if _is_table_sep(line) or "**รหัส**" in line:
            block += 1
            continue
        if line.startswith("* **") or line.startswith("* *"):
            block += 1
            continue
        if line.startswith("* ") and not line.startswith("* *"):
            # plain bullet: either an item with an expense code, or a grouped
            # summary line such as "* ค่าใช้สอย (4,226,200.00 บาท) : ...".
            m = re.match(
                r"^\*\s+(?!\*)(.+?)\(([^()]*)\)\s*:\s*(" + NUM_RE + r")\s*บาท",
                line,
            )
            if m and _table_code(m.group(2)):
                candidates.append(
                    {
                        "line": i,
                        "block": block,
                        "code": strip_md(m.group(2)),
                        "name": clean_name(m.group(1)),
                        "amount": parse_amount(m.group(3)),
                        "kind": "bullet_item",
                    }
                )
                continue
            m = re.match(
                r"^\*\s+(?!\*)(.+?)\s*\(([\d,]+(?:\.\d+)?)\s*บาท\)\s*:",
                line,
            )
            if m:
                candidates.append(
                    {
                        "line": i,
                        "block": block,
                        "code": "",
                        "name": clean_name(m.group(1)),
                        "amount": parse_amount(m.group(2)),
                        "kind": "summary",
                    }
                )
            continue
        if line.startswith("|"):
            cells = _table_cells(line)
            if len(cells) >= 3 and not _is_table_sep(line):
                first = strip_md(cells[0])
                if not first:
                    # An empty-code row starts a new group/subtotal block.
                    block += 1
                    continue
                item = _item_from_cells(cells)
                if item:
                    code, name, amount = item
                    marker = bool(ITEM_MARK_RE.match(name))
                    candidates.append(
                        {
                            "line": i,
                            "block": block,
                            "code": code,
                            "name": name,
                            "amount": amount,
                            "kind": "table_item" if marker else "table_group",
                        }
                    )
            continue
        m = re.match(
            r"^\s*\d+\.\s+(.+?)\(([^()]*)\)\s*:\s*(" + NUM_RE + r")\s*บาท",
            line,
        )
        if m:
            candidates.append(
                {
                    "line": i,
                    "block": block,
                    "code": strip_md(m.group(2)),
                    "name": clean_name(m.group(1)),
                    "amount": parse_amount(m.group(3)),
                    "kind": "list_item",
                }
            )

    # A group row directly followed by its own itemised rows is a subtotal;
    # skip it so the leaf amounts are not counted twice. A numbered
    # "N) โครงการ..." row is a project subtotal when its children are the
    # following "- กิจกรรม..." rows.
    keep: list[dict[str, Any]] = []
    for idx, cand in enumerate(candidates):
        skip = False
        if cand["kind"] in ("table_group", "summary"):
            subtotal = 0.0
            leaves = 0
            for nxt in candidates[idx + 1 :]:
                if nxt["block"] != cand["block"] or nxt["kind"] in ("table_group", "summary"):
                    break
                subtotal += nxt["amount"] or 0.0
                leaves += 1
            skip = bool(leaves) and abs(subtotal - (cand["amount"] or 0.0)) <= TOLERANCE
        elif cand["kind"].startswith("table") and re.match(
            r"^\d+(?:\.\d+)?\)\s*(?:โครงการ|ผลผลิต)", cand["name"]
        ):
            subtotal = 0.0
            leaves = 0
            for nxt in candidates[idx + 1 :]:
                if nxt["block"] != cand["block"] or not nxt["name"].startswith("- "):
                    break
                subtotal += nxt["amount"] or 0.0
                leaves += 1
            skip = bool(leaves) and abs(subtotal - (cand["amount"] or 0.0)) <= TOLERANCE
        if skip:
            continue
        keep.append(cand)
    return keep


def parse_detail_items(lines: list[str], year: int) -> tuple[list[dict[str, Any]], dict[str, Any]]:
    """Section 2 detail rows -> budget_line_items staging rows."""
    start = next(
        (i for i, l in enumerate(lines) if l.startswith("# ส่วนที่ 2")), None
    )
    if start is None:
        return [], {"rows": 0, "sum": 0.0}

    body = lines[start:]
    candidates = _parse_detail_candidates(body)

    # Rebuild the context per candidate by walking the section once. This is a
    # second pass because the candidate list drops subtotal lines.
    plan_name = project_name = activity_name = category = ""
    index_to_context: dict[int, dict[str, str]] = {}
    for i, line in enumerate(body):
        if line.startswith("## "):
            m = re.match(r"^##\s+\d+\.\s*(.+)", line)
            if m:
                plan_name = clean_name(m.group(1))
                project_name = activity_name = category = ""
                if "บุคลากรภาครัฐ" in plan_name:
                    activity_name = "รายการค่าใช้จ่ายบุคลากรภาครัฐ"
        elif line.startswith("### ") or line.startswith("#### "):
            text = clean_name(line.lstrip("#").strip())
            if "กิจกรรม" in text:
                activity_name = split_prefixed(
                    text, r"^(?:กิจกรรม(?:ที่\s*\d+)?)\s*:\s*(.+)$"
                )
            elif "โครงการ" in text:
                project_name = split_prefixed(
                    text, r"^(?:โครงการ(?:ที่\s*\d+)?)\s*:\s*(.+)$"
                )
                activity_name = ""
        elif line.startswith("**"):
            text = strip_md(line)
            if text.startswith("รายการค่าใช้จ่ายบุคลากรภาครัฐ"):
                activity_name = "รายการค่าใช้จ่ายบุคลากรภาครัฐ"
            elif text.startswith("ผลผลิต") or text.startswith("โครงการ"):
                project = re.search(r"(?:ผลผลิต|โครงการ)\s*:\s*(.+)$", text)
                if project:
                    project_name = clean_name(project.group(1))
                act = re.search(r"\((?:1\s*)?กิจกรรม\s*:\s*([^)]+)\)", text)
                if act:
                    activity_name = clean_name(act.group(1))
        elif line.startswith("* **") or line.startswith("* *"):
            text = strip_md(line)
            if text.startswith("กิจกรรม"):
                activity_name = split_prefixed(
                    text, r"^(?:กิจกรรม(?:ที่\s*\d+)?)\s*:\s*(.+)$"
                )
            elif text.startswith("โครงการ"):
                project_name = split_prefixed(
                    text, r"^(?:โครงการ(?:ที่\s*\d+)?)\s*:\s*(.+)$"
                )
            elif text.startswith("ผลผลิต"):
                project_name = split_prefixed(text, r"^ผลผลิต\s*:\s*(.+)$")
            else:
                category = clean_name(text.split("(")[0])
        elif line.startswith("|"):
            cells = _table_cells(line)
            if len(cells) >= 2 and not strip_md(cells[0]):
                header = clean_name(cells[1])
                if header:
                    category = re.sub(r"^\d+(?:\.\d+)?\s*", "", header)
        elif line.startswith("* ") and not line.startswith("* *"):
            # plain category summary line starts a category for following items
            if re.search(r"\([\d,]+(?:\.\d+)?\s*บาท\)\s*:", line):
                category = clean_name(re.sub(r"^\*\s*", "", line.split("(")[0]))
        index_to_context[i] = {
            "plan": plan_name,
            "project": project_name,
            "activity": activity_name,
            "category": category,
        }

    rows: list[dict[str, Any]] = []
    for cand in candidates:
        ctx = index_to_context.get(cand["line"], {})
        cat = ctx.get("category", "")
        plan = ctx.get("plan", "")
        project = ctx.get("project", "")
        activity = ctx.get("activity", "")
        nature = "capital" if re.search(r"ลงทุน|ครุภัณฑ์|ที่ดิน|สิ่งก่อสร้าง", f"{cat} {project}") else "recurring"
        rows.append(
            {
                "fiscal_year": year,
                "organization_code": ORG_CODE,
                "budget_source": "budgetary",
                "expenditure_nature": nature,
                "plan_name": plan,
                "project_name": project,
                "activity_name": activity,
                "expense_category": cat,
                "expense_code": cand["code"],
                "item_name": cand["name"],
                "allocated_pba": f"{cand['amount']:.2f}",
                "source_doc_ref": f"แผนปฏิบัติการ {year} §2",
            }
        )
    total = sum(cand["amount"] or 0.0 for cand in candidates)
    return rows, {"rows": len(rows), "sum": total}


def parse_kpis(lines: list[str], year: int) -> tuple[list[dict], list[dict], list[dict], dict[str, Any]]:
    """ตัวชี้วัดระดับผลผลิต/โครงการ/กิจกรรม -> definitions / targets / orgs."""
    start = next(
        (i for i, l in enumerate(lines) if l.startswith("## ตัวชี้วัดระดับผลผลิต")),
        None,
    )
    if start is None:
        return [], [], [], {"indicators": 0, "bad": []}
    end = next(
        (i for i, l in enumerate(lines) if i > start and l.startswith("## ")),
        len(lines),
    )

    definitions: list[dict] = []
    targets: list[dict] = []
    org_rows: list[dict] = []
    plan_name = project_name = activity_name = ""
    bad: list[str] = []
    seq = 0

    for line in lines[start:end]:
        if not line.startswith("|"):
            continue
        cells = _table_cells(line)
        if len(cells) < 7:
            continue
        first = cells[0]
        stripped = strip_md(first)
        if not first.startswith("- "):
            if stripped.startswith("ผลผลิต"):
                m = re.search(r"ผลผลิต\s*:\s*(.+)", stripped)
                project_name = clean_name(m.group(1)) if m else ""
                activity_name = ""
            elif stripped.startswith("โครงการ"):
                m = re.search(r"โครงการ\s*:\s*(.+)", stripped)
                project_name = clean_name(m.group(1)) if m else ""
                activity_name = ""
            elif stripped.startswith("กิจกรรม"):
                activity_name = split_prefixed(
                    stripped, r"^(?:กิจกรรม(?:ที่\s*:?\s*\d+)?)\s*:?\s*(.+)$"
                )
            elif "แผนงาน" in stripped:
                m = re.search(r"(แผนงาน.+)", stripped)
                plan_name = clean_name(m.group(1)) if m else ""
                project_name = activity_name = ""
            continue
        if "เชิงปริมาณ" not in stripped and "เชิงคุณภาพ" not in stripped:
            continue

        seq += 1
        category = "quantity" if "เชิงปริมาณ" in stripped else "quality"
        name = re.split(r"เชิง(?:ปริมาณ|คุณภาพ)\s*:\s*", stripped, maxsplit=1)[-1]
        name = name.lstrip("- ").strip()
        unit = strip_md(cells[1]) or None
        annual = parse_amount(cells[2])
        # '-' in a quarterly cell means "no target that quarter", not zero:
        # keep it out of kpi_targets but count it as 0 for the annual sum gate.
        quarters = [parse_amount(c) for c in cells[3:7]]
        responsible = strip_md(cells[7]) if len(cells) > 7 else ""

        level = "activity" if activity_name else ("output_project" if project_name else "agency_goal")
        code = f"AP{year}-{seq:03d}"
        definitions.append(
            {
                "kpi_source_code": KPI_SOURCE_CODE,
                "code": code,
                "name_th": name,
                "kpi_level": level,
                "indicator_category": category,
                "unit": unit,
                "fiscal_year": year,
                "plan_name": plan_name,
                "project_name": project_name,
                "activity_name": activity_name,
            }
        )
        for q, value in enumerate(quarters, start=1):
            if value is None:
                continue
            targets.append(
                {
                    "kpi_code": code,
                    "fiscal_year": year,
                    "period_type": "quarterly",
                    "period_value": q,
                    "target_value": f"{value:.2f}",
                    "plan_name": plan_name,
                    "project_name": project_name,
                    "activity_name": activity_name,
                }
            )
        if annual is not None:
            quarter_sum = sum(v for v in quarters if v is not None)
            if abs(quarter_sum - annual) > TOLERANCE:
                bad.append(f"{year} {code} {name[:50]}: {quarter_sum:,.2f} != {annual:,.2f}")
        if responsible:
            for token in re.split(r"/", responsible):
                token = token.strip()
                if not token or token in ("-", "–"):
                    continue
                sub = re.search(r"\(([\d,]+(?:\.\d+)?)\)", token)
                org_name = re.sub(r"\([^)]*\)", "", token).strip()
                if not org_name:
                    continue
                org_rows.append(
                    {
                        "kpi_code": code,
                        "fiscal_year": year,
                        "organization_code": None,
                        "organization_name": org_name,
                        "ownership_role": "co_owner",
                        "sub_target_value": (
                            f"{amt:.2f}" if (amt := parse_amount(sub.group(1))) is not None else None
                        ) if sub else None,
                        "sub_target_note": token if sub else None,
                    }
                )

    return definitions, targets, org_rows, {"indicators": seq, "bad": bad}


def parse_quarterly_plans(
    lines: list[str], year: int, plans: list[dict[str, Any]]
) -> tuple[list[dict], dict[str, Any]]:
    start = next(
        (i for i, l in enumerate(lines) if l.startswith("## 2. จำแนกตามผลผลิต")),
        None,
    )
    if start is None:
        return [], {"rows": 0, "sum": 0.0, "skipped": []}
    end = next(
        (i for i, l in enumerate(lines) if i > start and l.startswith("## ")),
        len(lines),
    )

    rows: list[dict[str, Any]] = []
    skipped: list[str] = []
    current_project = ""
    for line in lines[start:end]:
        if not line.startswith("|"):
            continue
        cells = _table_cells(line)
        if len(cells) < 6 or _is_table_sep(line):
            continue
        raw_name = cells[0]
        if "ผลผลิต/โครงการ" in raw_name or strip_md(raw_name) in ("", "รหัส"):
            continue
        name = clean_name(raw_name)
        annual = parse_amount(cells[1])
        quarters = [parse_amount(c, dash_zero=True) for c in cells[-4:]]
        if annual is None or any(q is None for q in quarters):
            skipped.append(f"missing amount: {name[:70]}")
            continue
        total = sum(quarters)
        is_activity = raw_name.strip().startswith("- ") and (
            "กิจกรรม" in raw_name or "(กิจกรรม" in raw_name
        )
        if "รายการค่าใช้จ่ายบุคลากรภาครัฐ" in raw_name:
            is_activity = True
        if not is_activity:
            if "โครงการ" in raw_name or "ผลผลิต" in raw_name:
                current_project = name
            continue
        if abs(total - annual) > QUARTERLY_TOLERANCE:
            skipped.append(
                f"quarter sum {total:,.2f} != annual {annual:,.2f}: {name[:60]}"
            )
            continue

        project = current_project
        activity = name
        m = re.search(r"\((?:1\s*)?กิจกรรม\s*:\s*([^)]+)\)", raw_name)
        if m:
            activity = clean_name(m.group(1))
        m = re.search(
            r"(?:โครงการ|ผลผลิต)\s*:\s*(.+?)\s*\((?:1\s*)?กิจกรรม", raw_name
        )
        if m:
            project = clean_name(m.group(1))
        if not m:
            am = re.match(r"^-\s*กิจกรรม(?:ที่\s*\d+)?\s*:\s*(.+)$", name)
            if am:
                activity = clean_name(am.group(1))

        rows.append(
            {
                "fiscal_year": year,
                "organization_code": ORG_CODE,
                "plan_name": "",
                "project_name": project,
                "activity_name": activity,
                "q1_amount": f"{quarters[0]:.2f}",
                "q2_amount": f"{quarters[1]:.2f}",
                "q3_amount": f"{quarters[2]:.2f}",
                "q4_amount": f"{quarters[3]:.2f}",
                "total_amount": f"{total:.2f}",
                "source_doc_ref": f"แผนปฏิบัติการ {year} §1.2",
                "_total": total,
            }
        )

    # Assign plans by the document order and the stated plan totals. The
    # per-plan coverage check below proves the assignment.
    plan_idx = 0
    running = 0.0
    for row in rows:
        if plan_idx < len(plans):
            row["plan_name"] = plans[plan_idx]["name"]
        running += row["_total"]
        if plan_idx < len(plans) and abs(running - plans[plan_idx]["amount"]) <= TOLERANCE:
            plan_idx += 1
            running = 0.0
    for row in rows:
        row.pop("_total", None)

    coverage: dict[str, float] = {}
    for row in rows:
        coverage[row["plan_name"]] = coverage.get(row["plan_name"], 0.0) + float(
            row["total_amount"]
        )
    summary = {
        "rows": len(rows),
        "sum": sum(float(r["total_amount"]) for r in rows),
        "skipped": skipped,
        "coverage": coverage,
    }
    return rows, summary


def build_output(docs: dict[int, str]) -> tuple[dict[str, list], dict[str, Any]]:
    out: dict[str, list] = {
        "budget_line_items": [],
        "kpi_definitions": [],
        "kpi_targets": [],
        "kpi_target_organizations": [],
        "budget_quarterly_plans": [],
    }
    info: dict[str, Any] = {}
    for year, path in docs.items():
        lines = read_lines(path)
        plans, stated = parse_plan_totals(lines, year)
        detail_rows, detail_info = parse_detail_items(lines, year)
        defs, targets, orgs, kpi_info = parse_kpis(lines, year)
        qrows, qinfo = parse_quarterly_plans(lines, year, plans)
        out["budget_line_items"].extend(detail_rows)
        out["kpi_definitions"].extend(defs)
        out["kpi_targets"].extend(targets)
        out["kpi_target_organizations"].extend(orgs)
        out["budget_quarterly_plans"].extend(qrows)
        info[year] = {
            "path": path,
            "plans": plans,
            "stated": stated,
            "detail": detail_info,
            "kpi": kpi_info,
            "quarterly": qinfo,
        }
    return out, info


def run_checks(info: dict[str, Any]) -> bool:
    ok = True
    for year in sorted(info):
        data = info[year]
        plans = data["plans"]
        stated = data["stated"]
        print(f"\nCHECK plan totals {year}")
        if len(plans) != 7:
            print(f"  FAIL: parsed {len(plans)} plans, expected 7")
            ok = False
            continue
        s = sum(p["amount"] or 0.0 for p in plans)
        raw = sum(p["intro_amount"] or 0.0 for p in plans)
        expected = stated
        passed = expected is not None and abs(s - expected) <= TOLERANCE
        ok = ok and passed
        print(
            f"  sum {fmt(s)} | stated {fmt(expected)} | "
            + ("PASS" if passed else "FAIL")
        )
        if abs(raw - s) > TOLERANCE:
            corrected = [p for p in plans if p["corrected"]]
            print(
                f"  NOTE: intro-only sum {fmt(raw)}; applied "
                + ", ".join(f"{p['name'][:40]}={fmt(p['amount'])}" for p in corrected)
            )
        print(f"CHECK detail rows {year}")
        print(
            f"  {data['detail']['rows']} staging rows; parsed amount "
            f"{fmt(data['detail']['sum'])} (not a gate: the source subtotals "
            "contain small internal typos)"
        )

        print(f"CHECK KPI quarterly sums {year}")
        bad = data["kpi"]["bad"]
        passed = not bad
        ok = ok and passed
        print(
            f"  {data['kpi']['indicators']} indicators | "
            + ("PASS" if passed else f"FAIL ({len(bad)})")
        )
        for line in bad[:10]:
            print(f"    {line}")

        print(f"CHECK quarterly plan coverage {year}")
        q = data["quarterly"]
        qsum = q["sum"]
        passed = abs(qsum - (stated or 0.0)) <= TOLERANCE
        ok = ok and passed
        print(
            f"  {q['rows']} rows | sum {fmt(qsum)} | stated {fmt(stated)} | "
            + ("PASS" if passed else "FAIL")
        )
        for plan in plans:
            got = q["coverage"].get(plan["name"], 0.0)
            plan_pass = abs(got - (plan["amount"] or 0.0)) <= TOLERANCE
            ok = ok and plan_pass
            if not plan_pass:
                print(
                    f"    FAIL {plan['name'][:50]}: {fmt(got)} != {fmt(plan['amount'])}"
                )
        for note in q["skipped"]:
            print(f"    SKIP {note}")

    print("\nCHECK " + ("PASS" if ok else "FAIL"))
    return ok


def write_json(path: str, out: dict[str, list]) -> None:
    with open(path, "w", encoding="utf-8") as fh:
        json.dump(out, fh, ensure_ascii=False, indent=2)
        fh.write("\n")


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(
        description="ETL แผนปฏิบัติการฯ → staging JSON (reconciliation gates)"
    )
    parser.add_argument("--check", action="store_true", help="run reconciliation gates")
    parser.add_argument("--output-json", metavar="PATH", help="write staging JSON")
    args = parser.parse_args(argv)

    docs = _find_documents(DOCS_DIR, YEARS, "*แผนปฏิบัติการ*{year}*.md")
    missing = [y for y in YEARS if y not in docs]
    if missing:
        print(
            "BLOCKED: missing action-plan markdown under secrets/docs for "
            + ", ".join(str(y) for y in missing),
            flush=True,
        )
        return 2

    out, info = build_output(docs)
    print(
        f"Documents: {len(docs)} | budget_line_items {len(out['budget_line_items'])} | "
        f"kpi_definitions {len(out['kpi_definitions'])} | "
        f"kpi_targets {len(out['kpi_targets'])} | "
        f"budget_quarterly_plans {len(out['budget_quarterly_plans'])}",
        flush=True,
    )
    print(BLOCKED_MULTIYEAR, flush=True)
    print(BLOCKED_QUARTERLY_NOTE, flush=True)

    if args.check:
        linkage = validate_detail_batch(out["budget_line_items"]) + validate_kpi_linkage(out) + validate_quarterly_batch(out["budget_quarterly_plans"])
        for line in linkage:
            print(f"LINKAGE FAIL {line}", flush=True)
        if linkage or not run_checks(info):
            print("Aborting: no output written (--check failed).", flush=True)
            return 1
        print("\nAll reconciliation checks passed.", flush=True)

    if args.output_json:
        write_json(args.output_json, out)
        print(f"JSON -> {args.output_json}", flush=True)

    return 0


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    sys.exit(main())
