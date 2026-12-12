# -*- coding: utf-8 -*-
"""Synthetic-data checks for the PR-07 (R07) plan/actual linkage validators.

Run from the repo root:
    python -B -m unittest discover -s python -p test_etl_plan_linkage.py

No secrets/docs, no database. Every batch below is built inline.
"""
import os
import sys
import unittest

HERE = os.path.dirname(os.path.abspath(__file__))
if HERE not in sys.path:
    sys.path.insert(0, HERE)

import etl_action_plan as action  # noqa: E402
import etl_khaodaeng_moj as khao  # noqa: E402


def detail_row(**over):
    row = {
        "fiscal_year": 2570,
        "organization_code": "MOJ-OPS",
        "budget_source": "budgetary",
        "expenditure_nature": "recurring",
        "plan_name": "แผนงานทดสอบ",
        "project_name": "โครงการทดสอบ",
        "activity_name": "กิจกรรมทดสอบ",
        "expense_category": "ค่าใช้สอย",
        "expense_code": "สก F 10 0 10 01",
        "item_name": "ค่าใช้จ่ายทดสอบ 1",
        "allocated_pba": "1,000.00",
        "source_doc_ref": "synthetic",
    }
    row.update(over)
    return row


def kpi_target(**over):
    row = {
        "kpi_code": "AP2570-001",
        "fiscal_year": 2570,
        "period_type": "quarterly",
        "period_value": 2,
        "target_value": "10.00",
        "organization_code": "MOJ-OPS",
        "plan_name": "แผนงานทดสอบ",
        "project_name": "",
        "activity_name": "",
    }
    row.update(over)
    return row


def quarterly_row(**over):
    row = {
        "fiscal_year": 2570,
        "organization_code": "MOJ-OPS",
        "plan_name": "แผนงานทดสอบ",
        "project_name": "โครงการทดสอบ",
        "activity_name": "กิจกรรมทดสอบ",
        "q1_amount": "250.00",
        "q2_amount": "250.00",
        "q3_amount": "250.00",
        "q4_amount": "250.00",
        "total_amount": "1,000.00",
        "source_doc_ref": "synthetic",
    }
    row.update(over)
    return row


class GrainSeparationTests(unittest.TestCase):
    def test_detail_only_batch_passes(self):
        rows = [detail_row(), detail_row(item_name="ค่าใช้จ่ายทดสอบ 2", allocated_pba="500.00")]
        self.assertEqual(action.validate_detail_batch(rows), [])

    def test_summary_row_flagged_and_never_summed(self):
        rows = [detail_row(), detail_row(item_name="รวมค่าใช้สอย", expense_code="", allocated_pba="1,000.00")]
        errors = action.validate_detail_batch(rows)
        self.assertTrue(errors)
        self.assertIn("mixed grain", " ".join(errors))
        self.assertIn("summary", " ".join(errors))

    def test_summary_only_batch_flagged(self):
        rows = [detail_row(expense_code=""), detail_row(expense_code="", item_name="รวมทั้งสิ้น")]
        errors = action.validate_detail_batch(rows)
        self.assertTrue(any("summary" in e for e in errors))

    def test_missing_code_on_detail_shape_flagged(self):
        rows = [detail_row(), detail_row(expense_code="")]
        self.assertTrue(action.validate_detail_batch(rows))

    def test_khaodaeng_summary_rows_never_emitted_as_detail(self):
        self.assertEqual(khao.validate_mtef_batch([]), [])
        batch = [{
            "base_fiscal_year": 2570, "target_fiscal_year": 2570,
            "organization_code": "MOJ-OPS", "plan_id": None, "project_id": None,
            "expense_type_id": None, "budget_source": "budgetary",
            "projection_type": "approved_act", "amount": "1,017,271,100.00",
        }]
        self.assertEqual(khao.validate_mtef_batch(batch), [])
        mixed = batch + [{
            "organization_code": "MOJ-OPS", "allocated_pba": "100.00",
        }]
        self.assertTrue(khao.validate_mtef_batch(mixed))


class KpiPeriodTests(unittest.TestCase):
    def test_org_and_period_present_passes(self):
        batch = {
            "kpi_definitions": [{"code": "AP2570-001", "fiscal_year": 2570}],
            "kpi_targets": [kpi_target()],
            "kpi_target_organizations": [{
                "kpi_code": "AP2570-001", "fiscal_year": 2570,
                "organization_code": "MOJ-OPS", "organization_name": "สำนักงานปลัดกระทรวงยุติธรรม",
                "ownership_role": "lead", "sub_target_value": None,
            }],
        }
        self.assertEqual(action.validate_kpi_linkage(batch), [])

    def test_missing_period_value_blocks_publish(self):
        batch = {
            "kpi_definitions": [{"code": "AP2570-001", "fiscal_year": 2570}],
            "kpi_targets": [kpi_target(period_value=None)],
            "kpi_target_organizations": [{
                "kpi_code": "AP2570-001", "fiscal_year": 2570,
                "organization_code": "MOJ-OPS", "organization_name": "สำนักงานปลัดกระทรวงยุติธรรม",
                "ownership_role": "lead", "sub_target_value": None,
            }],
        }
        errors = action.validate_kpi_linkage(batch)
        self.assertTrue(any("period" in e for e in errors))

    def test_missing_org_bridge_blocks_publish(self):
        batch = {
            "kpi_definitions": [{"code": "AP2570-001", "fiscal_year": 2570}],
            "kpi_targets": [kpi_target()],
            "kpi_target_organizations": [],
        }
        errors = action.validate_kpi_linkage(batch)
        self.assertTrue(any("organization" in e for e in errors))

    def test_ownerless_target_without_bridge_row_flagged(self):
        batch = {
            "kpi_definitions": [{"code": "AP2570-001", "fiscal_year": 2570}],
            "kpi_targets": [kpi_target()],
            "kpi_target_organizations": [{
                "kpi_code": "AP2570-001", "fiscal_year": 2570,
                "organization_code": None, "organization_name": "หน่วยงานทดสอบ",
                "ownership_role": "co_owner", "sub_target_value": None,
            }],
        }
        self.assertTrue(action.validate_kpi_linkage(batch))

    def test_quarter_out_of_range_flagged(self):
        batch = {
            "kpi_definitions": [{"code": "AP2570-001", "fiscal_year": 2570}],
            "kpi_targets": [kpi_target(period_value=5)],
            "kpi_target_organizations": [{
                "kpi_code": "AP2570-001", "fiscal_year": 2570,
                "organization_code": "MOJ-OPS", "organization_name": "x",
                "ownership_role": "lead", "sub_target_value": None,
            }],
        }
        self.assertTrue(any("period" in e for e in action.validate_kpi_linkage(batch)))

    def test_yearly_without_period_value_passes(self):
        batch = {
            "kpi_definitions": [{"code": "AP2570-001", "fiscal_year": 2570}],
            "kpi_targets": [kpi_target(period_type="yearly", period_value=None)],
            "kpi_target_organizations": [{
                "kpi_code": "AP2570-001", "fiscal_year": 2570,
                "organization_code": "MOJ-OPS", "organization_name": "x",
                "ownership_role": "lead", "sub_target_value": None,
            }],
        }
        self.assertEqual(action.validate_kpi_linkage(batch), [])


class QuarterlyToleranceTests(unittest.TestCase):
    def test_exact_sum_passes(self):
        self.assertEqual(action.validate_quarterly_batch([quarterly_row()]), [])

    def test_within_0_05_passes(self):
        row = quarterly_row(total_amount="1,000.05")
        self.assertEqual(action.validate_quarterly_batch([row]), [])

    def test_beyond_0_05_flagged(self):
        row = quarterly_row(total_amount="1,000.06")
        errors = action.validate_quarterly_batch([row])
        self.assertTrue(any("quarter" in e.lower() or "0.05" in e for e in errors))

    def test_parser_emits_only_rows_within_tolerance(self):
        lines = [
            "## 2. จำแนกตามผลผลิต",
            "| ผลผลิต/โครงการ | จำนวนเงินรวมทั้งปี (บาท) | ไตรมาส 1 | ไตรมาส 2 | ไตรมาส 3 | ไตรมาส 4 |",
            "|---|---|---|---|---|---|",
            "| - 1) โครงการ ก (กิจกรรม : กิจกรรม ก) | 100.00 | 25.00 | 25.00 | 25.00 | 25.00 |",
            "| - 1) โครงการ ก (กิจกรรม : กิจกรรม ข) | 100.00 | 25.00 | 25.00 | 25.06 | 25.00 |",
        ]
        rows, info = action.parse_quarterly_plans(lines, 2570, [{"name": "แผน1", "amount": 200.0}])
        self.assertEqual(len(rows), 1)
        self.assertTrue(info["skipped"])


class MtefBaseYearTests(unittest.TestCase):
    def test_projection_type_matches_base_year(self):
        self.assertEqual(khao.projection_type(2570, 2569), "actual_prior")
        self.assertEqual(khao.projection_type(2570, 2570), "approved_act")
        self.assertEqual(khao.projection_type(2570, 2571), "forward_estimate")

    def test_batch_with_consistent_rows_passes(self):
        batch = [{
            "base_fiscal_year": 2570, "target_fiscal_year": 2571,
            "organization_code": "MOJ-OPS", "plan_id": None, "project_id": None,
            "expense_type_id": None, "budget_source": "budgetary",
            "projection_type": "forward_estimate", "amount": "100.00",
        }]
        self.assertEqual(khao.validate_mtef_batch(batch), [])

    def test_wrong_projection_type_flagged(self):
        batch = [{
            "base_fiscal_year": 2570, "target_fiscal_year": 2570,
            "organization_code": "MOJ-OPS", "plan_id": None, "project_id": None,
            "expense_type_id": None, "budget_source": "budgetary",
            "projection_type": "forward_estimate", "amount": "100.00",
        }]
        errors = khao.validate_mtef_batch(batch)
        self.assertTrue(any("projection" in e or "base" in e for e in errors))

    def test_missing_base_year_flagged(self):
        batch = [{
            "target_fiscal_year": 2570, "organization_code": "MOJ-OPS",
            "budget_source": "budgetary", "projection_type": "approved_act", "amount": "100.00",
        }]
        self.assertTrue(khao.validate_mtef_batch(batch))


if __name__ == "__main__":
    unittest.main()
