"""Taxonomy data artifacts: counts (AC-01), checksum (AC-03), baseline (AC-05), drift (AC-04)."""

from __future__ import annotations

import hashlib
import json
from typing import Any

from tests.taxonomy.helpers import (
    DATA_DIR,
    EXPECTED_BLOBS,
    EXPECTED_COMMIT,
    load_golden,
    load_tool,
    needs_php,
    run_php,
)


def _data() -> dict[str, Any]:
    return json.loads((DATA_DIR / "material_taxonomy.json").read_bytes())  # type: ignore[no-any-return]


def _manifest() -> dict[str, Any]:
    return json.loads((DATA_DIR / "material_taxonomy.manifest.json").read_bytes())  # type: ignore[no-any-return]


def test_entry_counts_match_ac01() -> None:
    d = _data()
    counts = {
        "canonical_taxonomy": 50,
        "material_class_map": 55,
        "aliases_en": 24,
        "aliases_id": 8,
        "uncertain_terms": 5,
        "uncertain_canonical_decompositions": 2,
        "non_fiber_materials": 12,
        "decompositions": 8,
        "material_classes": 9,
    }
    assert {k: len(d[k]) for k in counts} == counts
    assert _manifest()["entry_counts"] == counts


def test_manifest_checksum_version_and_baseline() -> None:
    raw = (DATA_DIR / "material_taxonomy.json").read_bytes()
    m = _manifest()
    assert m["sha256"] == hashlib.sha256(raw).hexdigest()
    assert m["taxonomy_version"] == _data()["taxonomy_version"] == "1.0.0"
    assert m["ownership"] == "laravel"
    assert m["baseline"]["laravel_commit"] == EXPECTED_COMMIT
    assert m["baseline"]["source_blobs"] == EXPECTED_BLOBS
    assert "ownership" not in _data() and "baseline" not in _data()


def test_regeneration_from_inventory_is_byte_identical() -> None:
    tool = load_tool("common")
    inv = load_golden("laravel_source_inventory.json")
    first = tool.taxonomy_bytes(inv)
    assert first == tool.taxonomy_bytes(inv)
    assert first == (DATA_DIR / "material_taxonomy.json").read_bytes()


def test_taxonomy_equals_frozen_inventory_both_sources() -> None:
    inv = load_golden("laravel_source_inventory.json")
    cfg, maps, d = inv["config"], inv["mappings"], _data()
    assert d["canonical_taxonomy"] == sorted(cfg["canonical_taxonomy"]) == sorted(maps["CANONICAL_FIBER_TAXONOMY"])
    assert d["aliases_en"] == cfg["aliases"] == maps["FIBER_ALIAS_MAP"]
    assert d["aliases_id"] == cfg["indonesian_aliases"]
    assert d["uncertain_terms"] == cfg["uncertain_terms"]
    assert set(d["uncertain_terms"]) == set(maps["UNCERTAIN_FIBER_TERMS"])
    assert d["uncertain_canonical_decompositions"] == sorted(cfg["uncertain_canonical_decompositions"])
    assert set(d["uncertain_canonical_decompositions"]) == set(maps["UNCERTAIN_CANONICAL_DECOMPOSITIONS"])
    assert d["non_fiber_materials"] == sorted(cfg["non_fiber_materials"])
    assert set(d["non_fiber_materials"]) == set(maps["NON_FIBER_CANONICAL_MATERIALS"])
    assert d["decompositions"] == cfg["decompositions"] == maps["FIBER_DECOMPOSITION_MAP"]
    assert d["material_class_map"] == maps["MATERIAL_CLASS_MAP"]
    assert d["material_classes"] == sorted(maps["MATERIAL_CLASS_VALUES"])


@needs_php
def test_frozen_inventory_equals_live_php_config() -> None:
    inv = load_golden("laravel_source_inventory.json")
    assert run_php("dump_config", None) == inv["config"]
