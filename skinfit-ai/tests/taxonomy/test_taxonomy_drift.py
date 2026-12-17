"""Reproducible taxonomy drift check (AC-04, AC-05).

Compares the shipped taxonomy JSON against the frozen Laravel inventory (G1), which
itself is a read-only dump of BOTH Laravel sources: config/material_aliases.php and
data-pipeline/mappings.py. Any divergence is reported per collection.
"""

from __future__ import annotations

import json
import subprocess
import sys
from pathlib import Path
from typing import Any

import pytest

from tests.taxonomy.helpers import (
    DATA_DIR,
    EXPECTED_BLOBS,
    EXPECTED_COMMIT,
    LARAVEL_REPO,
    load_golden,
    needs_php,
    run_php,
)

MAPPINGS_ETL = (
    Path(__file__).resolve().parents[2] / "src" / "skinfit_ai" / "etl" / "mappings.py"
)
MAPPINGS_LIVE = Path(LARAVEL_REPO) / "data-pipeline/mappings.py" if LARAVEL_REPO else None
needs_mappings = pytest.mark.skipif(
    not (MAPPINGS_LIVE and MAPPINGS_LIVE.is_file()),
    reason="needs data-pipeline/mappings.py under SKINFIT_LARAVEL_REPO",
)

_DUMP_SCRIPT = """
import importlib.util, json, sys
sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location("m", sys.argv[1])
mod = importlib.util.module_from_spec(spec)
spec.loader.exec_module(mod)
def norm(v):
    if isinstance(v, (set, frozenset)):
        return sorted(v)
    if isinstance(v, tuple):
        return [norm(x) for x in v]
    if isinstance(v, dict):
        return {k: norm(x) for k, x in v.items()}
    if isinstance(v, list):
        return [norm(x) for x in v]
    return v
keys = [
    "CANONICAL_FIBER_TAXONOMY", "FIBER_ALIAS_MAP", "FIBER_DECOMPOSITION_MAP",
    "MATERIAL_CLASS_MAP", "MATERIAL_CLASS_VALUES", "NON_FIBER_CANONICAL_MATERIALS",
    "UNCERTAIN_CANONICAL_DECOMPOSITIONS", "UNCERTAIN_FIBER_TERMS",
]
print(json.dumps({k: norm(getattr(mod, k)) for k in keys}))
"""


def _taxonomy() -> dict[str, Any]:
    return json.loads((DATA_DIR / "material_taxonomy.json").read_bytes())  # type: ignore[no-any-return]


def _manifest() -> dict[str, Any]:
    path = DATA_DIR / "material_taxonomy.manifest.json"
    return json.loads(path.read_bytes())  # type: ignore[no-any-return]


def _inventory() -> dict[str, Any]:
    return load_golden("laravel_source_inventory.json")


def _expected_collections(inv: dict[str, Any]) -> dict[str, Any]:
    cfg, maps = inv["config"], inv["mappings"]
    return {
        "canonical_taxonomy": sorted(cfg["canonical_taxonomy"]),
        "aliases_en": cfg["aliases"],
        "aliases_id": cfg["indonesian_aliases"],
        "uncertain_terms": cfg["uncertain_terms"],
        "uncertain_canonical_decompositions": sorted(cfg["uncertain_canonical_decompositions"]),
        "non_fiber_materials": sorted(cfg["non_fiber_materials"]),
        "decompositions": cfg["decompositions"],
        "material_class_map": maps["MATERIAL_CLASS_MAP"],
        "material_classes": sorted(maps["MATERIAL_CLASS_VALUES"]),
    }


def _actual_collections(data: dict[str, Any]) -> dict[str, Any]:
    keys = (
        "canonical_taxonomy",
        "aliases_en",
        "aliases_id",
        "uncertain_terms",
        "uncertain_canonical_decompositions",
        "non_fiber_materials",
        "decompositions",
        "material_class_map",
        "material_classes",
    )
    return {key: data[key] for key in keys}


def taxonomy_drift() -> dict[str, tuple[Any, Any]]:
    """Return {collection: (actual, expected)} for every diverging collection."""
    expected = _expected_collections(_inventory())
    actual = _actual_collections(_taxonomy())
    return {
        name: (actual[name], expected[name]) for name in expected if actual[name] != expected[name]
    }


def test_taxonomy_json_has_zero_drift_against_frozen_inventory() -> None:
    drift = taxonomy_drift()
    assert drift == {}, f"taxonomy drift: {sorted(drift)}"


def test_inventory_sources_agree_with_each_other() -> None:
    inv = _inventory()
    cfg, maps = inv["config"], inv["mappings"]
    assert set(cfg["canonical_taxonomy"]) == set(maps["CANONICAL_FIBER_TAXONOMY"])
    assert cfg["aliases"] == maps["FIBER_ALIAS_MAP"]
    assert set(cfg["uncertain_terms"]) == set(maps["UNCERTAIN_FIBER_TERMS"])
    assert cfg["decompositions"] == maps["FIBER_DECOMPOSITION_MAP"]
    assert set(cfg["non_fiber_materials"]) == set(maps["NON_FIBER_CANONICAL_MATERIALS"])
    assert set(cfg["uncertain_canonical_decompositions"]) == set(
        maps["UNCERTAIN_CANONICAL_DECOMPOSITIONS"]
    )


def test_manifest_baseline_matches_inventory_header() -> None:
    inv = _inventory()
    manifest = _manifest()
    baseline = manifest["baseline"]
    assert baseline["laravel_commit"] == EXPECTED_COMMIT == inv["header"]["laravel_commit"]
    assert baseline["source_blobs"] == EXPECTED_BLOBS
    assert baseline["source_blobs"] == inv["header"]["source_blobs"]
    assert baseline["laravel_branch"] == inv["header"]["laravel_branch"]


@needs_php
def test_live_php_config_has_no_drift_from_frozen_inventory() -> None:
    assert run_php("dump_config", None) == _inventory()["config"]


def _live_mappings(path: Path) -> dict[str, Any]:
    proc = subprocess.run(
        [sys.executable, "-B", "-c", _DUMP_SCRIPT, str(path)],
        capture_output=True,
        text=True,
        timeout=60,
        check=False,
    )
    if proc.returncode != 0:
        raise AssertionError(f"live mappings dump failed:\n{proc.stderr}")
    return json.loads(proc.stdout)  # type: ignore[no-any-return]


@needs_mappings
def test_live_mappings_has_no_drift_from_frozen_inventory() -> None:
    assert MAPPINGS_LIVE is not None
    assert _live_mappings(MAPPINGS_LIVE) == _inventory()["mappings"]


def test_etl_mappings_has_no_drift_from_frozen_inventory() -> None:
    assert MAPPINGS_ETL.is_file()
    assert _live_mappings(MAPPINGS_ETL) == _inventory()["mappings"]
