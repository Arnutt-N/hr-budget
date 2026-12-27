# -*- coding: utf-8 -*-
"""R03 (PR-03) tests for import_budget_snapshots batch integrity.

Run from the repo root:
    python -B -m unittest discover -s python -p "test_import_budget_snapshots.py"

Behavior under test (principle-test-behavior-not-implementation): the batch
hash and the org+period dedupe are observable through write_json's output
file and the public helpers — no internal call order is asserted.
"""
import contextlib
import io
import json
import os
import sys
import tempfile
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
if HERE not in sys.path:
    sys.path.insert(0, HERE)

import import_budget_snapshots as ibs  # noqa: E402


def _row(org: int, fy: int, date: str, disbursed: str = "10.00") -> dict:
    return {
        "organization_id": org,
        "fiscal_year": fy,
        "snapshot_scope": "org_total",
        "snapshot_date": date,
        "allocated_pba": "100.00",
        "allocated_received": "100.00",
        "transfer": "0.00",
        "disbursed": disbursed,
        "pending": "0.00",
        "po_commitment": "0.00",
        "remaining": "90.00",
        "net_budget": "100.00",
    }


def _amounts(pba=0.0, received=0.0, returned=0.0, transfer=0.0, disbursed=0.0, po=0.0) -> dict:
    net = received + returned + transfer
    return {
        "allocated_pba": pba, "allocated_received": received, "act_returned": returned,
        "transfer": transfer, "disbursed": disbursed, "pending": 0.0, "po_commitment": po,
        "remaining": net - disbursed - po, "net_budget": net,
    }


def _agg() -> dict:
    """24 points for one org: 2568 (Oct-Sep) + 2569 (Oct-Sep)."""
    agg = {}
    for fy, dates in (
        (2568, [f"2024-{m:02d}-28" for m in range(10, 13)]
         + [f"2025-{m:02d}-28" for m in range(1, 10)]),
        (2569, [f"2025-{m:02d}-28" for m in range(10, 13)]
         + [f"2026-{m:02d}-28" for m in range(1, 10)]),
    ):
        for d in dates:
            key = ibs.Key("OPS-HR", fy, d)
            agg[key] = ibs.Entry(key, _amounts(pba=100.0, received=100.0, disbursed=10.0))
    return agg


class ContentHashTests(unittest.TestCase):
    def test_same_rows_same_hash_regardless_of_order(self):
        rows = [_row(7, 2568, "2025-09-30"), _row(7, 2568, "2024-10-31")]
        a = ibs.canonical_batch_hash(rows, [], "1")
        b = ibs.canonical_batch_hash(list(reversed(rows)), [], "1")
        self.assertEqual(a, b)

    def test_changed_amount_changes_hash(self):
        rows = [_row(7, 2568, "2025-09-30")]
        changed = [_row(7, 2568, "2025-09-30", disbursed="11.00")]
        self.assertNotEqual(
            ibs.canonical_batch_hash(rows, [], "1"),
            ibs.canonical_batch_hash(changed, [], "1"),
        )

    def test_parser_version_changes_hash(self):
        rows = [_row(7, 2568, "2025-09-30")]
        self.assertNotEqual(
            ibs.canonical_batch_hash(rows, [], "1"),
            ibs.canonical_batch_hash(rows, [], "2"),
        )

    def test_changed_file_changes_hash(self):
        rows = [_row(7, 2568, "2025-09-30")]
        with tempfile.TemporaryDirectory() as td:
            p = os.path.join(td, "snap.pdf")
            with open(p, "wb") as fh:
                fh.write(b"v1")
            h1 = ibs.canonical_batch_hash(rows, [p], "1")
            with open(p, "wb") as fh:
                fh.write(b"v2")
            h2 = ibs.canonical_batch_hash(rows, [p], "1")
        self.assertNotEqual(h1, h2)


class DedupeTests(unittest.TestCase):
    def test_pdf_plus_markdown_twin_is_24_points_not_48(self):
        rows = [_row(7, 2568, "2025-09-30")] * 2  # PDF + markdown twin
        kept, conflicts = ibs.dedupe_by_org_period(rows)
        self.assertEqual(len(kept), 1)
        self.assertEqual(conflicts, [])

    def test_conflicting_twin_is_reported_not_guessed(self):
        rows = [
            _row(7, 2568, "2025-09-30", disbursed="10.00"),
            _row(7, 2568, "2025-09-30", disbursed="99.00"),
        ]
        kept, conflicts = ibs.dedupe_by_org_period(rows)
        self.assertEqual(len(kept), 1)
        self.assertEqual(conflicts, [(7, 2568, "2025-09-30")])

    def test_distinct_periods_all_survive(self):
        rows = [_row(7, 2568, f"2025-{m:02d}-28") for m in range(1, 13)]
        kept, conflicts = ibs.dedupe_by_org_period(rows)
        self.assertEqual(len(kept), 12)
        self.assertEqual(conflicts, [])


class CheckGateTests(unittest.TestCase):
    def check(self, code: str) -> bool:
        key = ibs.Key(code, 2568, ibs.CHECK_DATE)
        entry = ibs.Entry(key, {**_amounts(), **ibs.CHECK_EXPECTED})
        with contextlib.redirect_stdout(io.StringIO()):
            return ibs.run_check({key: entry})

    def test_published_figures_are_those_of_the_personnel_budget(self):
        self.assertTrue(self.check("OPS-HR-PERSONNEL"))
        self.assertFalse(self.check("OPS-HR"))


class WriteJsonBatchTests(unittest.TestCase):
    def test_output_carries_batch_hash_and_24_rows(self):
        with tempfile.TemporaryDirectory() as td:
            out = os.path.join(td, "out.json")
            count = ibs.write_json(_agg(), out, {"OPS-HR": 7}, [])
            with open(out, encoding="utf-8") as fh:
                payload = json.load(fh)
        self.assertEqual(count, 24)
        self.assertEqual(len(payload["rows"]), 24)
        self.assertEqual(payload["schema"], ibs.BATCH_META_SCHEMA)
        self.assertEqual(payload["batch"]["parser_version"], ibs.PARSER_VERSION)
        self.assertEqual(payload["batch"]["row_count"], 24)
        self.assertEqual(len(payload["batch"]["content_hash"]), 64)

    def test_reimport_of_same_file_is_noop_hash(self):
        with tempfile.TemporaryDirectory() as td:
            out1, out2 = os.path.join(td, "a.json"), os.path.join(td, "b.json")
            ibs.write_json(_agg(), out1, {"OPS-HR": 7}, [])
            ibs.write_json(_agg(), out2, {"OPS-HR": 7}, [])
            with open(out1, encoding="utf-8") as fh:
                h1 = json.load(fh)["batch"]["content_hash"]
            with open(out2, encoding="utf-8") as fh:
                h2 = json.load(fh)["batch"]["content_hash"]
        self.assertEqual(h1, h2)


if __name__ == "__main__":
    unittest.main()
