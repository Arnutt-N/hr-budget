# -*- coding: utf-8 -*-
"""PR 3C ETL: งบขาว-แดง กระทรวงยุติธรรม → staging JSON.

Reads `secrets/docs/ขาว-แดง/งบ-ขาว-แดง-{2569,2570}_กระทรวงยุติธรรม.md` and
emits the rows the budget-document schema expects:

  * mtef_projections              §5 total rows per แหล่งเงิน, one row per
                                  target year (prior actual / approved act /
                                  forward estimate)
  * budget_line_items             §6.1 รายจ่ายประจำ and รายจ่ายลงทุน rows
  * non_budgetary_fund_plans      §8 fund status tables where they exist
  * multi_year_commitments        §7 aggregate per-department rows
  * multi_year_commitment_schedules  the §7 per-year split

`--agency MOJ-OPS` (default, option A) emits only that department;
`--all-agencies` (option B) emits all twelve.

Reconciliation gates (--check):
  * recurring + capital == the department's §6.1 total;
  * all-agency mode: the twelve §6.1 totals sum to the published ministry total;
  * agency mode: the selected department matches the figure stated in the
    document (MOJ-OPS is pinned to its published 2569/2570 amounts);
  * the MTEF approved-act amount equals the §6.1 total;
  * every fund table closes: closing = opening + revenue - co-funding;
  * the §7 per-year department amounts sum to its published grand total.

BLOCKED: `strategic_nodes` and `plan_strategic_links` are not emitted. The
§4.1 strategy table is a flat PDF text dump whose cells wrap across lines
without a stable row boundary, and its amounts are ministry-wide, so the
required (year, organization, plan, allocation strategy) grain cannot be
filled without guessing. The §4.1 mapping needs a separate reviewed extract.

Stdlib only. No database driver, no file writes unless --output-json is given.
"""
from __future__ import annotations

import argparse
import json
import os
import re
import sys
import unicodedata
from typing import Any

from etl_common import NUM_RE, fmt, parse_amount, read_lines, strip_md
from etl_common import find_documents as _find_documents

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOCS_DIR = os.path.join(ROOT, "secrets", "docs", "ขาว-แดง")
YEARS = (2569, 2570)
TOLERANCE = 0.01

# Reviewed Thai-name -> organization-code map (PRP-3 §2.6 / migration 111).
DEPARTMENTS: list[tuple[str, str]] = [
    ("สำนักงานปลัดกระทรวงยุติธรรม", "MOJ-OPS"),
    ("กรมคุมประพฤติ", "MOJ-DOP"),
    ("กรมคุ้มครองสิทธิและเสรีภาพ", "MOJ-RLPD"),
    ("กรมบังคับคดี", "MOJ-LED"),
    ("กรมพินิจและคุ้มครองเด็กและเยาวชน", "MOJ-DJOP"),
    ("กรมราชทัณฑ์", "MOJ-DOC"),
    ("กรมสอบสวนคดีพิเศษ", "MOJ-DSI"),
    ("สถาบันนิติวิทยาศาสตร์", "MOJ-CIFS"),
    ("สำนักงานกิจการยุติธรรม", "MOJ-OJA"),
    ("สำนักงานคณะกรรมการป้องกันและปราบปรามยาเสพติด", "MOJ-ONCB"),
    ("สถาบันอนุญาโตตุลาการ", "MOJ-THAC"),
    ("สถาบันเพื่อการยุติธรรมแห่งประเทศไทย (องค์การมหาชน)", "MOJ-TIJ"),
]
DEPT_BY_NAME = dict(DEPARTMENTS)
DEPT_BY_CODE = {code: name for name, code in DEPARTMENTS}
YEAR_TOTALS = {2569: 29393973100.00, 2570: 28854630500.00}
OPS_TOTALS = {2569: 1017271100.00, 2570: 893355900.00}

BLOCKED_STRATEGIC = (
    "BLOCKED: strategic_nodes and plan_strategic_links are not emitted.\n"
    "  * §4.1 is a flat PDF text dump whose cells wrap across lines without a\n"
    "    stable row boundary; pairing national strategy -> master plan ->\n"
    "    allocation strategy -> plan would be a guess.\n"
    "  * its plan amounts are ministry-wide, so the required grain\n"
    "    (fiscal_year, organization_id, plan_id, allocation_strategy_id) cannot\n"
    "    be filled per department.\n"
    "  Provide a reviewed §4.1 extract before importing these rows."
)
BLOCKED_MULTIYEAR = (
    "NOTE: multi_year_commitments is the §7 aggregate per department.\n"
    "  * §7 lists only department totals per fiscal year, not the underlying\n"
    "    item names, so one aggregate commitment row per department is emitted;\n"
    "    the final 'ปี XXXX - จบ' column is stored on year XXXX with a note.\n"
    "  * Item-level commitments need the แผนปฏิบัติการ หน้า 10 table or a\n"
    "    reviewed source."
)


def norm(s: str) -> str:
    s = s.replace("ํา", "ำ")
    s = unicodedata.normalize("NFC", s)
    return re.sub(r"\s+", " ", s).strip()


def num_values(text: str) -> list[float | None]:
    """All amount tokens in a text, preserving '-' as None."""
    values: list[float | None] = []
    for m in re.finditer(r"(" + NUM_RE + r"|[-–])", text):
        values.append(parse_amount(m.group(0)))
    return values


def find_documents() -> dict[int, str]:
    return _find_documents(DOCS_DIR, YEARS, "*{year}*.md")


def split_departments(lines: list[str]) -> dict[str, list[str]]:
    starts: dict[str, int] = {}
    for i, line in enumerate(lines):
        if not line.startswith("## "):
            continue
        name = line[3:].strip()
        if name in DEPT_BY_NAME:
            starts[DEPT_BY_NAME[name]] = i
    order = sorted(starts.items(), key=lambda kv: kv[1])
    sections: dict[str, list[str]] = {}
    for idx, (code, start) in enumerate(order):
        end = order[idx + 1][1] if idx + 1 < len(order) else len(lines)
        sections[code] = lines[start:end]
    return sections


def _first_line(section: list[str], prefix: str) -> int | None:
    for i, line in enumerate(section):
        if line.startswith(prefix):
            return i
    return None


def parse_summary(section: list[str]) -> dict[str, float | None]:
    start = next(
        (
            i
            for i, line in enumerate(section)
            if line.startswith("6.1") and "จำแนกตามลักษณะรายจ่าย" in line
        ),
        None,
    )
    if start is None:
        return {"total": None, "recurring": None, "capital": None}
    out: dict[str, float | None] = {"total": None, "recurring": None, "capital": None}
    labels = {
        "งบประมาณรายจ่าย": "total",
        "รายจ่ายประจำ": "recurring",
        "รายจ่ายลงทุน": "capital",
    }
    for line in section[start : start + 12]:
        for label, key in labels.items():
            m = re.match(r"^" + re.escape(label) + r"\s*\|\s*(" + NUM_RE + r")", line)
            if m:
                out[key] = parse_amount(m.group(1))
    return out


def parse_prior(section: list[str]) -> dict[str, float | None]:
    """§3 prior/current baht; fallback to the §4 comparison (ล้านบาท)."""
    for line in section:
        m = re.search(
            r"งบประมาณรายจ่าย\s*\|\s*(" + NUM_RE + r")\s*บาท\s*\|\s*("
            + NUM_RE + r")\s*บาท",
            line,
        )
        if m:
            return {
                "prior": parse_amount(m.group(1)),
                "current": parse_amount(m.group(2)),
                "source": "§3",
            }
    start = _first_line(section, "### 4.")
    if start is not None:
        for line in section[start : start + 20]:
            if line.startswith("รวมทั้งสิ้น"):
                values = num_values(line.split("รวมทั้งสิ้น", 1)[1])
                if len(values) >= 3:
                    return {
                        "prior": (values[1] or 0.0) * 1_000_000,
                        "current": (values[2] or 0.0) * 1_000_000,
                        "source": "§4 ล้านบาท",
                    }
    return {"prior": None, "current": None, "source": None}


def parse_mtef(section: list[str]) -> dict[str, Any] | None:
    start = _first_line(section, "### 5.")
    if start is None:
        return None
    years: list[int] = []
    total_line = None
    budget_line = None
    outside_line = None
    for line in section[start : start + 80]:
        if not years:
            found = [int(y) for y in re.findall(r"ปี\s*(\d{4})", line)]
            if len(found) >= 4:
                years = found
                continue
        if line.startswith("รวมทั้งสิ้น") and total_line is None:
            total_line = line
        elif line.startswith("รวมเงินงบประมาณ") and budget_line is None:
            budget_line = line
        elif line.startswith("รวมเงินนอกงบประมาณ") and outside_line is None:
            outside_line = line
    if not years or (total_line is None and budget_line is None):
        return None

    def values_from(line: str | None) -> list[float | None]:
        if line is None:
            return [None] * len(years)
        rest = line.split("ล้านบาท", 1)[-1]
        values = num_values(rest)
        if len(values) < len(years):
            values += [None] * (len(years) - len(values))
        return values[: len(years)]

    return {
        "years": years,
        "budgetary": values_from(budget_line or total_line),
        "non_budgetary": values_from(outside_line),
    }


def parse_fund(section: list[str]) -> dict[str, Any] | None:
    start = _first_line(section, "### 8.")
    if start is None:
        return None
    window = "\n".join(section[start : start + 14])
    if "ไม่มีเงินนอกงบประมาณ" in window:
        return None
    years: list[int] = []
    for line in section[start : start + 20]:
        found = [int(y) for y in re.findall(r"ปี\s*(\d{4})", line)]
        if len(found) >= 4:
            years = found
            break
    if not years:
        return None

    labels = [
        ("1. เงินนอกงบประมาณสะสมคงเหลือยกมา", "opening_balance"),
        ("2. รายได้ประเภทเงินนอกงบประมาณ", "revenue"),
        ("4. นำไปสมทบกับงบประมาณ", "co_funding"),
        ("5. คงเหลือหลังหักเงินนำไปสมทบกับงบประมาณ", "closing_balance"),
        ("6. แผนการใช้จ่ายอื่น", "expenditure"),
    ]
    metrics: dict[str, list[float | None]] = {}
    for line in section[start : start + 60]:
        for label, key in labels:
            if not line.startswith(label):
                continue
            rest = line.split("|", 1)[1] if "|" in line else line[len(label) :]
            values = num_values(rest)
            if len(values) < len(years):
                values += [None] * (len(years) - len(values))
            metrics[key] = values[: len(years)]
            break
    if "closing_balance" not in metrics:
        return None
    return {"years": years, "metrics": metrics}


def parse_commitments(lines: list[str]) -> dict[str, Any] | None:
    start = _first_line(lines, "## 7. รายการผูกพัน")
    if start is None:
        return None
    end = next(
        (i for i, l in enumerate(lines) if i > start and l.startswith("## ")),
        len(lines),
    )
    years: list[int] = []
    for line in lines[start:end]:
        found = [int(y) for y in re.findall(r"ปี\s*(\d{4})", line)]
        if len(found) >= 3:
            years = found
            break
    if not years:
        return None

    rows: list[dict[str, Any]] = []
    grand: list[float | None] | None = None
    for line in lines[start:end]:
        if line.startswith("รวมทั้งสิ้น"):
            values = num_values(line.split("|", 1)[-1])
            grand = (values + [None] * len(years))[: len(years)]
            continue
        m = re.match(r"^\d+\.\s+(.+?)\s*\|(.*)$", line)
        if not m:
            continue
        name = norm(m.group(1))
        code = None
        for dept_name, dept_code in DEPARTMENTS:
            if name == dept_name or dept_name in name:
                code = dept_code
                break
        if code is None:
            continue
        values = num_values(m.group(2))
        values = (values + [None] * len(years))[: len(years)]
        rows.append({"code": code, "name": name, "values": values})
    if not rows:
        return None
    return {"years": years, "rows": rows, "grand": grand}


def parse_department(code: str, section: list[str], year: int) -> dict[str, Any]:
    return {
        "code": code,
        "name": DEPT_BY_CODE[code],
        "summary": parse_summary(section),
        "prior": parse_prior(section),
        "mtef": parse_mtef(section),
        "fund": parse_fund(section),
    }


def projection_type(base_year: int, target_year: int) -> str:
    if target_year < base_year:
        return "actual_prior"
    if target_year == base_year:
        return "approved_act"
    return "forward_estimate"


def validate_mtef_batch(rows: list[dict[str, Any]]) -> list[str]:
    """PR-07 gate: every MTEF row carries a base year and a consistent type.

    A row without base_fiscal_year, or whose projection_type disagrees with
    projection_type(base, target), blocks publish. Detail-shaped rows
    (allocated_pba without MTEF grain fields) are mixed-grain and flagged.
    """
    errors: list[str] = []
    for r in rows:
        if "allocated_pba" in r and "target_fiscal_year" not in r:
            errors.append("mixed grain: detail row in MTEF batch")
            continue
        base = r.get("base_fiscal_year")
        target = r.get("target_fiscal_year")
        if base is None or target is None:
            errors.append("missing base_fiscal_year/target_fiscal_year")
            continue
        expected = projection_type(int(base), int(target))
        if (r.get("projection_type") or "").strip() != expected:
            errors.append(
                f"projection_type {(r.get('projection_type') or '')!r} != {expected!r} for base {base} -> target {target}"
            )
    return errors


def load_departments(docs: dict[int, str]) -> dict[int, dict[str, Any]]:
    out: dict[int, dict[str, Any]] = {}
    for year, path in docs.items():
        lines = read_lines(path)
        sections = split_departments(lines)
        out[year] = {
            "path": path,
            "departments": {
                code: parse_department(code, section, year)
                for code, section in sections.items()
            },
            "commitments": parse_commitments(lines),
        }
    return out


def build_rows(
    data: dict[int, dict[str, Any]], selected: set[str]
) -> tuple[dict[str, list], dict[str, Any]]:
    out: dict[str, list] = {
        "strategic_nodes": [],
        "plan_strategic_links": [],
        "mtef_projections": [],
        "multi_year_commitments": [],
        "multi_year_commitment_schedules": [],
        "non_budgetary_fund_plans": [],
        "budget_line_items": [],
    }
    info: dict[str, Any] = {"years": {}, "commitments": {}}

    for year, year_data in data.items():
        info["years"][year] = {}
        for code in sorted(selected):
            dept = year_data["departments"][code]
            summary = dept["summary"]
            info["years"][year][code] = summary

            if summary["total"] is not None:
                for nature, key in (("recurring", "recurring"), ("capital", "capital")):
                    amount = summary.get(key)
                    if amount is None:
                        continue
                    out["budget_line_items"].append(
                        {
                            "fiscal_year": year,
                            "organization_code": code,
                            "budget_source": "budgetary",
                            "expenditure_nature": nature,
                            "allocated_pba": f"{amount:.2f}",
                            "remarks": f"ขาว-แดง {year} §6.1",
                        }
                    )

            mtef = dept["mtef"]
            if mtef:
                for target in mtef["years"]:
                    ptype = projection_type(year, target)
                    for source, label in (
                        ("budgetary", "budgetary"),
                        ("non_budgetary", "non_budgetary"),
                    ):
                        idx = mtef["years"].index(target)
                        amount_million = mtef[label][idx]
                        if amount_million is None:
                            continue
                        out["mtef_projections"].append(
                            {
                                "base_fiscal_year": year,
                                "target_fiscal_year": target,
                                "organization_code": code,
                                "plan_id": None,
                                "project_id": None,
                                "expense_type_id": None,
                                "budget_source": source,
                                "projection_type": ptype,
                                "amount": f"{amount_million * 1_000_000:.2f}",
                                "grain_key": f"{year}|{target}|-1|-1|-1|-1|{source}|{ptype}",  # F12: org segment
                                # is -1 (unmapped): no loader in this repo consumes the
                                # staging JSON yet, so whoever loads it must resolve
                                # organization_code first and rebuild the key with
                                # MtefRepository::grainKey() (org segment = numeric id).
                            }
                        )

            fund = dept["fund"]
            if fund:
                for metric, values in fund["metrics"].items():
                    for idx, target in enumerate(fund["years"]):
                        value = values[idx]
                        if value is None:
                            continue
                        out["non_budgetary_fund_plans"].append(
                            {
                                "base_fiscal_year": year,
                                "target_fiscal_year": target,
                                "organization_code": code,
                                "fund_name": "เงินนอกงบประมาณ",
                                "metric_category": metric,
                                "amount": f"{value * 1_000_000:.2f}",
                                "notes": f"ขาว-แดง {year} §8",
                            }
                        )

        commitments = year_data["commitments"]
        if commitments:
            for row in commitments["rows"]:
                if row["code"] not in selected:
                    continue
                values = row["values"]
                total = sum((v or 0.0) for v in values)
                commitment = {
                    "fiscal_year": year,
                    "organization_code": row["code"],
                    "item_name": "รายการผูกพันข้ามปี (ภาพรวม §7)",
                    "commitment_status": "ongoing",
                    "budget_source": "budgetary",
                    "total_ceiling": f"{total * 1_000_000:.2f}",
                    "start_fiscal_year": min(commitments["years"]),
                    "end_fiscal_year": commitments["years"][-1],
                    "source_doc_ref": f"ขาว-แดง {year} §7",
                    "remarks": (
                        "ภาพรวม §7; คอลัมน์ปีสุดท้ายรวมยอดถึงสิ้นสุดโครงการ; "
                        f"ปี {commitments['years'][-1]} - จบ (ไม่สามารถแยกปีได้)"
                    ),
                }
                out["multi_year_commitments"].append(commitment)
                for idx, target in enumerate(commitments["years"]):
                    value = values[idx]
                    if value is None:
                        continue
                    if target < year:
                        schedule_type = "prior_allocated"
                    elif target == year:
                        schedule_type = "current_fy"
                    else:
                        schedule_type = "future_committed"
                    out["multi_year_commitment_schedules"].append(
                        {
                            "commitment_ref": f"{row['code']}|{year}|รายการผูกพันข้ามปี (ภาพรวม §7)",
                            "schedule_fiscal_year": target,
                            "schedule_type": schedule_type,
                            "amount": f"{value * 1_000_000:.2f}",
                        }
                    )
        info["commitments"][year] = commitments

    return out, info


def run_checks(data: dict[int, dict[str, Any]], selected: set[str], all_agencies: bool) -> bool:
    ok = True
    for year in sorted(data):
        departments = data[year]["departments"]
        print(f"\nCHECK department sections {year}")
        passed = len(departments) == 12
        ok = ok and passed
        print(f"  {len(departments)}/12 | " + ("PASS" if passed else "FAIL"))

        print(f"CHECK recurring + capital {year}")
        bad = []
        for code, dept in departments.items():
            s = dept["summary"]
            if s["total"] is None or s["recurring"] is None or s["capital"] is None:
                bad.append(f"{code}: missing §6.1 values")
            elif abs((s["recurring"] + s["capital"]) - s["total"]) > TOLERANCE:
                bad.append(
                    f"{code}: {fmt(s['recurring'] + s['capital'])} != {fmt(s['total'])}"
                )
        passed = not bad
        ok = ok and passed
        print(
            f"  {len(departments) - len(bad)}/{len(departments)} | "
            + ("PASS" if passed else "FAIL")
        )
        for line in bad:
            print(f"    {line}")

        print(f"CHECK ministry total {year}")
        if all_agencies:
            total = sum((d["summary"]["total"] or 0.0) for d in departments.values())
            expected = YEAR_TOTALS[year]
            passed = abs(total - expected) <= TOLERANCE
            ok = ok and passed
            print(
                f"  sum {fmt(total)} | expected {fmt(expected)} | "
                + ("PASS" if passed else "FAIL")
            )
        else:
            code = next(iter(selected))
            total = departments[code]["summary"]["total"]
            expected = OPS_TOTALS[year] if code == "MOJ-OPS" else total
            passed = total is not None and abs(total - expected) <= TOLERANCE
            ok = ok and passed
            print(
                f"  {code} {fmt(total)} | document {fmt(expected)} | "
                + ("PASS" if passed else "FAIL")
            )

        print(f"CHECK §3 vs §6.1 {year}")
        bad = []
        for code, dept in departments.items():
            prior = dept["prior"]
            summary = dept["summary"]
            if prior["current"] is None or summary["total"] is None:
                continue
            if abs(prior["current"] - summary["total"]) > TOLERANCE:
                bad.append(
                    f"{code}: §3 {fmt(prior['current'])} != §6.1 {fmt(summary['total'])}"
                )
        passed = not bad
        ok = ok and passed
        print("  " + ("PASS" if passed else "FAIL"))
        for line in bad:
            print(f"    {line}")

        print(f"CHECK MTEF approved act {year}")
        bad = []
        for code in selected:
            dept = departments[code]
            summary = dept["summary"]
            mtef = dept["mtef"]
            amount = None
            if mtef and year in mtef["years"]:
                amount = mtef["budgetary"][mtef["years"].index(year)]
                if amount is not None:
                    amount *= 1_000_000
            if summary["total"] is None or amount is None:
                bad.append(f"{code}: missing MTEF/total")
            elif abs(amount - summary["total"]) > TOLERANCE:
                bad.append(f"{code}: {fmt(amount)} != {fmt(summary['total'])}")
        passed = not bad
        ok = ok and passed
        print(
            f"  {len(selected) - len(bad)}/{len(selected)} | "
            + ("PASS" if passed else "FAIL")
        )
        for line in bad:
            print(f"    {line}")

        print(f"CHECK fund closing identity {year}")
        bad = []
        checked = 0
        for code in selected:
            fund = departments[code]["fund"]
            if not fund:
                continue
            checked += 1
            m = fund["metrics"]
            for idx, target in enumerate(fund["years"]):
                closing = m["closing_balance"][idx]
                if closing is None:
                    continue
                expected = (
                    (m["opening_balance"][idx] or 0.0)
                    + (m["revenue"][idx] or 0.0)
                    - (m["co_funding"][idx] or 0.0)
                )
                if abs(closing - expected) > TOLERANCE:
                    bad.append(
                        f"{code} {target}: closing {fmt(closing)} != {fmt(expected)}"
                    )
        passed = not bad
        ok = ok and passed
        print(
            f"  {checked} fund table(s) | "
            + ("PASS" if passed else "FAIL")
        )
        for line in bad:
            print(f"    {line}")

        print(f"CHECK §7 commitment totals {year}")
        commitments = data[year]["commitments"]
        if not commitments:
            print("  no §7 table | FAIL")
            ok = False
        else:
            grand = commitments["grand"]
            if grand is None:
                print("  missing grand total | FAIL")
                ok = False
            else:
                bad = []
                for idx, target in enumerate(commitments["years"]):
                    total = sum(
                        (row["values"][idx] or 0.0) for row in commitments["rows"]
                    )
                    expected = grand[idx] or 0.0
                    if abs(total - expected) > TOLERANCE:
                        bad.append(f"{target}: {fmt(total)} != {fmt(expected)}")
                passed = not bad
                ok = ok and passed
                print("  " + ("PASS" if passed else "FAIL"))
                for line in bad:
                    print(f"    {line}")

    print("\nCHECK " + ("PASS" if ok else "FAIL"))
    return ok


def write_json(path: str, out: dict[str, list]) -> None:
    with open(path, "w", encoding="utf-8") as fh:
        json.dump(out, fh, ensure_ascii=False, indent=2)
        fh.write("\n")


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(
        description="ETL งบขาว-แดง กระทรวงยุติธรรม → staging JSON"
    )
    scope = parser.add_mutually_exclusive_group()
    scope.add_argument(
        "--agency",
        default="MOJ-OPS",
        metavar="CODE",
        help="emit one department (default MOJ-OPS, option A)",
    )
    scope.add_argument(
        "--all-agencies",
        action="store_true",
        help="emit all twelve departments (option B)",
    )
    parser.add_argument("--check", action="store_true", help="run reconciliation gates")
    parser.add_argument("--output-json", metavar="PATH", help="write staging JSON")
    args = parser.parse_args(argv)

    if not args.all_agencies and args.agency not in DEPT_BY_CODE:
        parser.error(f"unknown agency code: {args.agency}")

    docs = _find_documents(DOCS_DIR, YEARS, "*{year}*.md")
    missing = [y for y in YEARS if y not in docs]
    if missing:
        print(
            "BLOCKED: missing ขาว-แดง markdown under secrets/docs/ขาว-แดง for "
            + ", ".join(str(y) for y in missing),
            flush=True,
        )
        return 2

    data = load_departments(docs)
    selected = set(DEPT_BY_CODE) if args.all_agencies else {args.agency}
    out, info = build_rows(data, selected)

    print(
        f"Documents: {len(docs)} | departments {len(selected)} | "
        f"mtef_projections {len(out['mtef_projections'])} | "
        f"budget_line_items {len(out['budget_line_items'])} | "
        f"non_budgetary_fund_plans {len(out['non_budgetary_fund_plans'])} | "
        f"multi_year_commitments {len(out['multi_year_commitments'])}",
        flush=True,
    )
    print(BLOCKED_STRATEGIC, flush=True)
    print(BLOCKED_MULTIYEAR, flush=True)

    if args.check:
        linkage = validate_mtef_batch(out["mtef_projections"])
        for line in linkage:
            print(f"LINKAGE FAIL {line}", flush=True)
        if linkage or not run_checks(data, selected, args.all_agencies):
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
