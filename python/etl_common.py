# -*- coding: utf-8 -*-
"""Shared helpers for the budget-document ETLs (HIGH-3).

Both ``etl_action_plan.py`` and ``etl_khaodaeng_moj.py`` peeled the same
markdown documents with copy-pasted helpers that had started to diverge
(``parse_amount`` gained ``dash_zero`` on one side only). The helpers live
here once; each ETL keeps its own document glob pattern and domain parsing.
"""
from __future__ import annotations

import glob
import os
import re

NUM_RE = r"-?\d[\d,]*(?:\.\d+)?"


def strip_md(s: str) -> str:
    return s.replace("**", "").replace("*", "").strip()


def parse_amount(tok: str, dash_zero: bool = False) -> float | None:
    """Thai-formatted amount -> float; '-' is None unless dash_zero=True."""
    tok = strip_md(tok)
    if tok in ("-", "–", ""):
        return 0.0 if dash_zero else None
    m = re.search(NUM_RE, tok)
    if not m:
        return None
    try:
        return float(m.group(0).replace(",", ""))
    except ValueError:
        return None


def fmt(value: float | None) -> str:
    return "-" if value is None else f"{value:,.2f}"


def read_lines(path: str) -> list[str]:
    with open(path, encoding="utf-8") as fh:
        return fh.read().splitlines()


def find_documents(docs_dir: str, years: tuple[int, ...], pattern: str) -> dict[int, str]:
    """First sorted glob match per year; ``pattern`` carries a ``{year}`` slot."""
    docs: dict[int, str] = {}
    for year in years:
        matches = sorted(glob.glob(os.path.join(docs_dir, pattern.format(year=year))))
        if matches:
            docs[year] = matches[0]
    return docs
