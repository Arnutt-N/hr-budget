# -*- coding: utf-8 -*-
"""Stdlib unittest coverage for the two PR 3C budget-document ETLs.

Run from the repo root:
    python -m unittest discover -s python -p "test_etl_*.py"

The real source documents live under git-ignored secrets/docs; the suite skips
when they are absent rather than failing on a machine that never had them.
"""
import io
import os
import sys
import unittest
from contextlib import redirect_stdout

HERE = os.path.dirname(os.path.abspath(__file__))
REPO_ROOT = os.path.dirname(HERE)
if HERE not in sys.path:
    sys.path.insert(0, HERE)

import etl_action_plan  # noqa: E402
import etl_khaodaeng_moj  # noqa: E402
import import_budget_snapshots  # noqa: E402

ACTION_DOCS = etl_action_plan.find_documents()
KD_DOCS = etl_khaodaeng_moj.find_documents()
HAVE_DOCS = (
    os.path.isdir(os.path.join(REPO_ROOT, "secrets", "docs"))
    and len(ACTION_DOCS) == 2
    and len(KD_DOCS) == 2
)
skip_without_docs = unittest.skipUnless(
    HAVE_DOCS, "secrets/docs (git-ignored) is not present"
)


@skip_without_docs
class MainEntryPointTests(unittest.TestCase):
    """Regression (interrogate F1): main() must not crash on the wrapper name."""

    def test_action_plan_main_runs(self):
        # Docs present on this machine: main() must complete, not TypeError.
        # UTF-8 reconfigure mirrors the CLI entry block (sys.stdout encoding
        # differs under the test runner's cp874 console).
        sys.stdout.reconfigure(encoding="utf-8")
        self.assertEqual(etl_action_plan.main([]), 0)

    def test_khaodaeng_main_runs(self):
        sys.stdout.reconfigure(encoding="utf-8")
        self.assertEqual(etl_khaodaeng_moj.main([]), 0)


class NumberParsingTests(unittest.TestCase):
    def test_thai_commas(self):
        self.assertEqual(etl_action_plan.parse_amount("1,017,271,100.00"), 1017271100.0)
        self.assertEqual(etl_khaodaeng_moj.parse_amount("29,393,973,100.00"), 29393973100.0)

    def test_dash_is_absent(self):
        self.assertIsNone(etl_action_plan.parse_amount("-"))
        self.assertIsNone(etl_khaodaeng_moj.parse_amount("–"))

    def test_negative_amount(self):
        self.assertEqual(etl_khaodaeng_moj.parse_amount("-1.4273"), -1.4273)

    def test_percentage_cell_keeps_amount(self):
        self.assertEqual(etl_action_plan.parse_amount("444,208,770.00 (43.67%)"), 444208770.0)

    def test_bare_comma_is_not_a_number(self):
        # M9: NUM_RE must not match "," / "-," (no digit); otherwise a comma
        # token shifts every later year column in num_values().
        self.assertIsNone(etl_action_plan.parse_amount(","))
        self.assertEqual(
            etl_khaodaeng_moj.num_values("10.00, 20.00"), [10.0, 20.0]
        )


class SnapshotRowParsingTests(unittest.TestCase):
    def test_zero_disbursement_dash_row(self):
        # H7: "-" in disbursed/pending/po means 0.0, not "skip to remaining".
        row = import_budget_snapshots.parse_total_line(
            "รวมงบประมาณทั้งสิ้น 100,000.00 100,000.00 - 100,000.00 - - - 0.00 100,000.00"
        )
        self.assertIsNotNone(row)
        self.assertEqual(row["disbursed"], 0.0)
        self.assertEqual(row["pending"], 0.0)
        self.assertEqual(row["po_commitment"], 0.0)
        self.assertEqual(row["remaining"], 100000.0)


@skip_without_docs
class ActionPlanEtlTests(unittest.TestCase):
    def test_documented_keys(self):
        out, _ = etl_action_plan.build_output(ACTION_DOCS)
        self.assertEqual(
            set(out),
            {
                "budget_line_items",
                "kpi_definitions",
                "kpi_targets",
                "kpi_target_organizations",
                "budget_quarterly_plans",
            },
        )

    def test_plan_totals_reconcile(self):
        lines = etl_action_plan.read_lines(ACTION_DOCS[2569])
        plans, stated = etl_action_plan.parse_plan_totals(lines, 2569)
        self.assertEqual(len(plans), 7)
        self.assertEqual(stated, 1017271100.0)
        self.assertAlmostEqual(sum(p["amount"] for p in plans), stated, places=2)

        lines = etl_action_plan.read_lines(ACTION_DOCS[2570])
        plans, stated = etl_action_plan.parse_plan_totals(lines, 2570)
        self.assertEqual(len(plans), 7)
        self.assertEqual(stated, 888233800.0)
        self.assertAlmostEqual(sum(p["amount"] for p in plans), stated, places=2)

    def test_kpi_levels_are_output_or_activity(self):
        out, _ = etl_action_plan.build_output(ACTION_DOCS)
        self.assertTrue(out["kpi_definitions"])
        for definition in out["kpi_definitions"]:
            self.assertIn(definition["kpi_level"], ("output_project", "activity"))
            self.assertIn(definition["indicator_category"], ("quantity", "quality"))

    def test_reconciliation_gate_passes(self):
        _, info = etl_action_plan.build_output(ACTION_DOCS)
        with redirect_stdout(io.StringIO()):
            self.assertTrue(etl_action_plan.run_checks(info))


@skip_without_docs
class KhaodaengEtlTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.data = etl_khaodaeng_moj.load_departments(KD_DOCS)

    def test_documented_keys(self):
        out, _ = etl_khaodaeng_moj.build_rows(self.data, {"MOJ-OPS"})
        self.assertEqual(
            set(out),
            {
                "strategic_nodes",
                "plan_strategic_links",
                "mtef_projections",
                "multi_year_commitments",
                "multi_year_commitment_schedules",
                "non_budgetary_fund_plans",
                "budget_line_items",
            },
        )

    def test_all_twelve_departments_found(self):
        self.assertEqual(len(self.data[2569]["departments"]), 12)
        self.assertEqual(len(self.data[2570]["departments"]), 12)

    def test_option_a_gate_passes(self):
        with redirect_stdout(io.StringIO()):
            self.assertTrue(
                etl_khaodaeng_moj.run_checks(self.data, {"MOJ-OPS"}, False)
            )

    def test_option_b_gate_passes(self):
        codes = set(etl_khaodaeng_moj.DEPT_BY_CODE)
        with redirect_stdout(io.StringIO()):
            self.assertTrue(etl_khaodaeng_moj.run_checks(self.data, codes, True))


if __name__ == "__main__":
    unittest.main()
