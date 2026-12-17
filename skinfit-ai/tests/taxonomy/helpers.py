"""Shared helpers for taxonomy tests (golden loading, PHP runner access)."""

from __future__ import annotations

import importlib.util
import json
import os
import shutil
import subprocess
from pathlib import Path
from types import ModuleType
from typing import Any

import pytest

REPO_ROOT = Path(__file__).resolve().parents[2]
GOLDEN_DIR = REPO_ROOT / "tests" / "fixtures" / "golden"
DATA_DIR = REPO_ROOT / "src" / "skinfit_ai" / "taxonomy" / "data"
LARAVEL_REPO = os.environ.get("SKINFIT_LARAVEL_REPO")
HAVE_PHP = bool(LARAVEL_REPO and shutil.which("php"))
needs_php = pytest.mark.skipif(not HAVE_PHP, reason="needs php and SKINFIT_LARAVEL_REPO")

EXPECTED_COMMIT = "3ef5047e39e21ffe109ae8fcff92845dd6cc5858"
EXPECTED_BLOBS = {
    "config/material_aliases.php": "89e694c202f61e643c0916ea14a2c45a15e480e6",
    "data-pipeline/mappings.py": "fcc5476229e73db9a1a60dcad3b66aefb84c0f15",
    "app/Services/Normalization/MaterialTextNormalizer.php": "c771734c94147bb2ba5be6e04502bc2527ae5a49",
    "app/Services/Recommendation/V2/V2MaterialMatcher.php": "9ff31b504304dc3e13a86afd92651f4e99637088",
}


def load_golden(name: str) -> dict[str, Any]:
    data: dict[str, Any] = json.loads((GOLDEN_DIR / name).read_text(encoding="utf-8"))
    return data


def assert_header_matches_baseline(fixture: dict[str, Any]) -> None:
    head = fixture["header"]
    assert head["laravel_commit"] == EXPECTED_COMMIT
    assert head["source_blobs"] == EXPECTED_BLOBS


def as_json(model: Any) -> Any:
    """Round-trip a pydantic model to plain JSON types (tuples -> lists)."""
    return json.loads(model.model_dump_json())


def run_php(op: str, payload: Any) -> Any:
    runner = REPO_ROOT / "tools" / "golden" / "php_runner.php"
    proc = subprocess.run(
        ["php", str(runner), f"--repo={LARAVEL_REPO}", f"--op={op}"],
        input=json.dumps(payload),
        capture_output=True,
        text=True,
        check=True,
    )
    return json.loads(proc.stdout)


def load_tool(name: str) -> ModuleType:
    path = REPO_ROOT / "tools" / "golden" / f"{name}.py"
    spec = importlib.util.spec_from_file_location(f"golden_tool_{name}", path)
    assert spec is not None and spec.loader is not None
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module
