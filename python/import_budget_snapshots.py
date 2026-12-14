# -*- coding: utf-8 -*-
"""Phase 3 importer: extract per-organization cumulative (YTD) budget snapshots
from the budget-execution PDFs and emit them three ways:

  * SQL (default)            idempotent UPSERT into budget_monthly_snapshots,
                             satisfying migration 103 (snapshot_scope,
                             fiscal_month, grain_key, net_budget).
  * --output-json PATH       {"rows": [...]} for POST /api/v1/budget-snapshots/import,
                             with organization ids supplied by --org-ids.
  * --check                  assertion gate: OPS-HR at 2025-09-30 must match the
                             published งบตาม พ.ร.บ. / โอน / เบิกจ่ายสะสม figures.

Each PDF = one snapshot date; each page = one unit (กอง/ศูนย์/...). We read the
"รวมงบประมาณทั้งสิ้น" grand-total line per page and map the unit name to an
organization code.

The amount columns shift between fiscal years (2569 inserts a "พรบ. โอนกลับ"
column before โอนจัดสรร/โอนเปลี่ยนแปลง), so the row is parsed by its invariants:
net_budget = allocated_received + transfer, and
remaining = net_budget - disbursed - pending - po_commitment. Column positions
are never hardcoded.

Uses pypdf + multiprocessing (extraction is CPU-bound). Stdlib only otherwise.
No Python DB driver required (org id resolved by code in SQL; JSON mode takes an
explicit code -> id map and refuses to guess).
"""
import argparse
import datetime
import glob
import hashlib
import json
import os
import re
import sys
import unicodedata
from multiprocessing import Pool, cpu_count

from pypdf import PdfReader

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DOCS_DIR = os.path.join(ROOT, "secrets", "docs", "ผลเบิกจ่าย")
YEARS = ("2568", "2569")
OUT_SQL = os.path.join(ROOT, "python", "import_budget_snapshots.sql")

# PR-03 (R03): content hash binds a batch to file+parser+year+org. Bump on any
# parser change that can alter row values; same hash == same file re-import.
PARSER_VERSION = "1"
BATCH_META_SCHEMA = "pr03-batch-v2"
# 24 monthly close-of-period points: 2 fiscal years x 12 months.
EXPECTED_PERIOD_COUNT = 24

TITLE_RE = re.compile(r"รายละเอียดงบประมาณที่ได้รับจัดสรร")
TOTAL_RE = re.compile(r"^รวมงบประมาณทั้งสิ้น")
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
    "ค่าใช้จ่ายส่วนกลาง": "OPS-PROV-CENTRAL",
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
    "กลุ่มภารกิจพัฒนาพฤตินิสัย": "OPS-REHAB",
    "เนติบัณฑิตยสภา/สภาทนายความ": "MOJ-EXT-LAW",
}

AMOUNT_FIELDS = (
    "allocated_pba", "allocated_received", "transfer", "disbursed",
    "pending", "po_commitment", "remaining", "net_budget",
)

# --check gate (PRP-1 §6.3): the published 30 ก.ย. 68 figures for OPS-HR.
CHECK_CODE = "OPS-HR"
CHECK_DATE = "2025-09-30"
CHECK_EXPECTED = {
    "allocated_pba": 246684200.00,
    "transfer": -2905649.94,
    "disbursed": 247771011.08,
}
CHECK_TOLERANCE = 0.01

BLOCKED_ACTIVITY_ITEM = (
    "BLOCKED: activity_item snapshots cannot be derived reliably from these PDFs.\n"
    "  * the extracted page text interleaves header fragments with row values, and the\n"
    "    column order changes between fiscal years (2569 adds a พรบ. โอนกลับ column);\n"
    "  * activity/item rows carry free-text Thai names but no stable plan/project/\n"
    "    activity/expense-type/expense-item ids;\n"
    "  * inventing ids or name->id guesses would corrupt the per-activity breakdown\n"
    "    BudgetExecutionService reads.\n"
    "Provide a source that maps each row to catalog ids, or extend this extractor\n"
    "with a reviewed name->id map, before importing activity_item rows."
)


def norm(s):
    s = s.replace("ํา", "ำ")
    s = unicodedata.normalize("NFC", s)
    return re.sub(r"\s+", " ", s).strip()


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


def _num(tok):
    """Numeric token -> float; dash/empty -> None (absent, not zero)."""
    tok = tok.strip()
    if tok in ("-", "", "–"):
        return None
    try:
        return float(tok.replace(",", ""))
    except ValueError:
        return None


def parse_total_line(line):
    """Grand-total row -> amounts, tolerant of shifted columns and stray dashes.

    Absolute column positions differ between the 2568 and 2569 layouts, so the
    transfer and net-budget columns are located via the net_budget invariant,
    and pending/PO are read from the two slots before รวมทั้งสิ้น. remaining is
    recomputed (the PDF drops the sign on an overspent คงเหลือ).
    """
    rest = TOTAL_RE.sub("", line).strip()
    toks = rest.split()
    if len(toks) < 8:
        return None

    pba = _num(toks[0])
    received = _num(toks[1])
    if pba is None or received is None:
        return None

    transfer = None
    net_index = None
    for i in (2, 3):
        if i >= len(toks):
            break
        candidate = _num(toks[i])
        if candidate is None:
            # A dash in the transfer slot means a zero transfer (the first
            # month of 2568: received == net_budget, so no movement yet).
            if toks[i].strip() not in ("-", "–"):
                continue
            candidate = 0.0
        expected = round(received + candidate, 2)
        for j in range(i + 1, min(i + 4, len(toks))):
            value = _num(toks[j])
            if value is not None and abs(value - expected) <= CHECK_TOLERANCE:
                transfer = candidate
                net_index = j
                break
        if net_index is not None:
            break

    if transfer is None or net_index is None:
        return None

    # Positional from net_index: disbursed, pending, po, then total_used.
    # "-" / en-dash means 0.0 here; hunting for the first numeric token would
    # skip a zero-disbursement row straight to `remaining` (H7).
    if net_index + 4 >= len(toks):
        return None

    def _pos(idx):
        tok = toks[idx].strip()
        if tok in ("-", "–"):
            return 0.0
        return _num(tok)

    disbursed = _pos(net_index + 1)
    pending = _pos(net_index + 2)
    po = _pos(net_index + 3)
    total_used_tok = _pos(net_index + 4)
    if disbursed is None or pending is None or po is None or total_used_tok is None:
        return None
    if abs((disbursed + pending + po) - total_used_tok) > CHECK_TOLERANCE:
        raise ValueError(
            "total_used mismatch: "
            f"disbursed+pending+po={disbursed + pending + po:.2f} "
            f"!= toks[net_index+4]={total_used_tok:.2f} in: {line[:120]}"
        )

    net_budget = round(received + transfer, 2)
    total_used = round(disbursed + pending + po, 2)

    return {
        "allocated_pba": pba,
        "allocated_received": received,
        "transfer": transfer,
        "disbursed": disbursed,
        "pending": pending,
        "po_commitment": po,
        "net_budget": net_budget,
        "remaining": round(net_budget - total_used, 2),
    }


def process_file(path):
    """Worker: -> (rows, unmatched_names, basename, error).

    ``error`` is None on success; a corrupt PDF or a total_used mismatch
    returns the exception text so main() can exit non-zero (M10) instead of
    silently dropping the file and exiting 0.
    """
    base = os.path.basename(path)
    dt = parse_date(base)
    if not dt:
        return [], [], base, f"unparsable snapshot date in filename: {base}"
    snap_date, fy = dt
    rows, unmatched = [], []
    try:
        reader = PdfReader(path)
        for page in reader.pages:
            txt = page.extract_text() or ""
            lines = [l.strip() for l in txt.split("\n") if l.strip()]
            unit = None
            for i, l in enumerate(lines):
                if TITLE_RE.search(l) and i + 1 < len(lines):
                    unit = norm(lines[i + 1])
                    break
            if not unit:
                continue
            for l in lines:
                if TOTAL_RE.match(l):
                    total = parse_total_line(l)
                    if total is None:
                        raise ValueError(f"unparsable total line: {l[:120]}")
                    break
            else:
                continue
            code = UNIT_CODE.get(unit)
            if not code:
                unmatched.append(unit)
                continue
            rows.append((code, fy, snap_date, total))
    except Exception as e:  # noqa: BLE001
        print(f"ERROR {base}: {e}", flush=True)
        return [], [], base, f"{base}: {e}"
    print(f"  done {base}: {len(rows)} rows", flush=True)
    return rows, unmatched, base, None


def pdf_files():
    files = []
    for year in YEARS:
        files.extend(glob.glob(os.path.join(DOCS_DIR, year, "*.pdf")))
    return sorted(files)


def aggregate(results):
    """Sum page rows per (code, fiscal_year, date) -> {key: {field: float}}."""
    agg = {}
    unmatched = {}
    for rows, um, _base, _err in results:
        for u in um:
            unmatched[u] = unmatched.get(u, 0) + 1
        for code, fy, snap_date, total in rows:
            key = (code, fy, snap_date)
            if key not in agg:
                agg[key] = {f: 0.0 for f in AMOUNT_FIELDS}
            for f in AMOUNT_FIELDS:
                agg[key][f] += total[f]
    return agg, unmatched


def write_sql(agg):
    """Migration-103-compliant UPSERT; grain_key has no default, so it is built
    here from the SELECTed organization id. ON DUPLICATE KEY UPDATE only touches
    amounts + source, never the grain.

    net_budget is a parse-time invariant, not a column: the shipped schema
    (database/hr_budget_only.sql, migration 019's table) has no net_budget
    column, so writing it would fail on every dump-based database."""
    tmp_path = OUT_SQL + ".tmp"
    with open(tmp_path, "w", encoding="utf-8") as fh:
        fh.write("SET NAMES utf8mb4;\nSTART TRANSACTION;\n")
        for (code, fy, snap_date), t in sorted(agg.items()):
            month = int(snap_date[5:7])
            grain = (
                f"CONCAT_WS('|', {fy}, 'org_total', "
                f"id, '{snap_date}', "
                "-1, -1, -1, -1, -1, -1)"
            )
            fh.write(
                "INSERT INTO budget_monthly_snapshots\n"
                "  (organization_id, fiscal_year, snapshot_scope, snapshot_date, fiscal_month,\n"
                "   allocated_pba, allocated_received, transfer, disbursed, pending, po_commitment,\n"
                "   remaining, source, grain_key)\n"
                f"SELECT id, {fy}, 'org_total', '{snap_date}', {month},\n"
                f"       {t['allocated_pba']:.2f}, {t['allocated_received']:.2f}, {t['transfer']:.2f},\n"
                f"       {t['disbursed']:.2f}, {t['pending']:.2f}, {t['po_commitment']:.2f},\n"
                f"       {t['remaining']:.2f}, 'pdf_import',\n"
                f"       {grain}\n"
                f"FROM organizations WHERE code='{code}'\n"
                "ON DUPLICATE KEY UPDATE allocated_pba=VALUES(allocated_pba), "
                "allocated_received=VALUES(allocated_received), transfer=VALUES(transfer), "
                "disbursed=VALUES(disbursed), pending=VALUES(pending), "
                "po_commitment=VALUES(po_commitment), remaining=VALUES(remaining), "
                "source='pdf_import';\n"
            )
        fh.write("COMMIT;\n")
    os.replace(tmp_path, OUT_SQL)


def dedupe_by_org_period(
    rows: list[dict],
) -> tuple[list[dict], list[tuple[int | str, int, str]]]:
    """Collapse rows on (org, period): PDF 24 point + markdown twin = one point.

    Key is (organization_id, fiscal_year, snapshot_date). Identical twins
    collapse silently; conflicting twins keep the first and are reported so
    the caller can refuse rather than guess. Returns (kept, conflicts).
    """
    kept: list[dict] = {}
    conflicts: list[tuple[int | str, int, str]] = []
    for row in rows:
        key = (row["organization_id"], row["fiscal_year"], row["snapshot_date"])
        if key in kept:
            if kept[key] != row:
                conflicts.append(key)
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
        "orgs": sorted({int(r["organization_id"]) for r in rows}),
        "rows": sorted(
            rows,
            key=lambda r: (
                int(r["organization_id"]),
                int(r["fiscal_year"]),
                str(r["snapshot_date"]),
                str(r["snapshot_scope"]),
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


def write_json(agg, path, org_ids, pdf_paths=None):
    missing = sorted({code for code, _, _ in agg if code not in org_ids})
    if missing:
        raise ValueError(
            "ไม่พบ organization id ใน --org-ids สำหรับรหัส: " + ", ".join(missing)
            + "\nเพิ่มรหัสเหล่านี้ลงในไฟล์ map ก่อน (ห้ามเดา id)"
        )

    rows = []
    for (code, fy, snap_date), t in sorted(agg.items()):
        rows.append({
            "organization_id": org_ids[code],
            "fiscal_year": fy,
            "snapshot_scope": "org_total",
            "snapshot_date": snap_date,
            "allocated_pba": f"{t['allocated_pba']:.2f}",
            "allocated_received": f"{t['allocated_received']:.2f}",
            "transfer": f"{t['transfer']:.2f}",
            "disbursed": f"{t['disbursed']:.2f}",
            "pending": f"{t['pending']:.2f}",
            "po_commitment": f"{t['po_commitment']:.2f}",
            "remaining": f"{t['remaining']:.2f}",
            "net_budget": f"{t['net_budget']:.2f}",
        })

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
    key = (CHECK_CODE, 2568, CHECK_DATE)
    if key not in agg:
        print("  FAIL: no OPS-HR snapshot at 2025-09-30 was extracted")
        return False

    values = agg[key]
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
    parser.add_argument("--check", action="store_true", help="verify the 30 ก.ย. 68 OPS-HR figures")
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

    pdfs = pdf_files()
    if not pdfs:
        print(f"No PDFs found under {DOCS_DIR}/{{{'|'.join(YEARS)}}}/*.pdf", flush=True)
        return 2

    org_ids = {}
    if args.org_ids:
        try:
            org_ids = load_org_ids(args.org_ids)
        except (OSError, ValueError) as e:
            print(f"--org-ids error: {e}", flush=True)
            return 2

    print(f"Extracting {len(pdfs)} PDFs on {min(8, cpu_count())} workers...", flush=True)
    with Pool(processes=min(8, cpu_count())) as pool:
        results = pool.map(process_file, pdfs)

    errors = [err for *_r, err in results if err]
    if errors:
        for err in errors:
            print(f"ERROR {err}", flush=True)
        print("Aborting: no output written (PDF parse errors above).", flush=True)
        return 2

    agg, unmatched = aggregate(results)

    if unmatched and not args.allow_unmatched:
        print("UNMATCHED units:")
        for u, c in sorted(unmatched.items(), key=lambda x: -x[1]):
            print(f"  [{c}] {u}")
        print("Aborting: no output written (pass --allow-unmatched to override).", flush=True)
        return 2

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

    write_sql(agg)
    print(
        f"\nPDFs: {len(pdfs)} | org-date snapshots: {len(agg)} | SQL -> {OUT_SQL}",
        flush=True,
    )

    if unmatched:
        print("UNMATCHED units:")
        for u, c in sorted(unmatched.items(), key=lambda x: -x[1]):
            print(f"  [{c}] {u}")
    else:
        print("All units matched.")

    return 0


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    sys.exit(main())
