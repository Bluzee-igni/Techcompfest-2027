"""Dataset parity (G6 / AC-22, AC-30): frozen unified-V2 tuples reproduce in Python.

Counts are locked from the real dataset. The live re-extraction test only runs when the
Laravel checkout is available (``SKINFIT_LARAVEL_REPO``); it never writes the dataset.
"""

from __future__ import annotations

import json
from pathlib import Path
from typing import Any

import pytest

from skinfit_ai.taxonomy.decomposer import decompose_canonical_fiber
from skinfit_ai.taxonomy.matching import component_match_keys
from skinfit_ai.taxonomy.registry import default_registry
from tests.taxonomy.helpers import (
    LARAVEL_REPO,
    assert_header_matches_baseline,
    load_golden,
    load_tool,
)

FIXTURE = "dataset_component_tuples.json"
DATASET_REL = "storage/app/datasets/unified/processed/result_unified_data_v2.json"

RECORDS = 29097
SECTIONS = 35102
COMPONENTS = 52772
UNIQUE_TUPLES = 87
DATASET_SHA256 = "a806a9a161a3e395848c67e720bec4c8f9dbfaadbf9c4e8252a6e223bbec396c"
# All 13 downgrade components collapse into one Polyurethane tuple row, so the
# exception is represented as an aggregate count rather than individual rows.
DOWNGRADE_COMPONENTS = 13

DATASET = Path(LARAVEL_REPO) / DATASET_REL if LARAVEL_REPO else None
needs_dataset = pytest.mark.skipif(
    not (DATASET and DATASET.is_file()), reason="needs dataset and SKINFIT_LARAVEL_REPO"
)


def _fixture() -> dict[str, Any]:
    return load_golden(FIXTURE)


def test_frozen_counts_match_real_dataset() -> None:
    header = _fixture()["header"]
    assert_header_matches_baseline(_fixture())
    assert header["generator"] == "extract_dataset_tuples.py"
    assert header["dataset_sha256"] == DATASET_SHA256
    assert header["records"] == RECORDS
    assert header["sections"] == SECTIONS
    assert header["components"] == COMPONENTS
    assert header["unique_tuples"] == UNIQUE_TUPLES
    assert header["by_source"] == {"asos": 27148, "wfc": 1949}
    assert header["taxonomy_status"] == {
        "canonical": 51610,
        "mapped_alias": 1116,
        "uncertain_review": 46,
    }
    assert header["decomposition_status"] == {
        "decomposed": 124,
        "exact_base": 51627,
        "non_fiber": 952,
        "uncertain": 69,
    }
    assert header["class_resolution"] == {
        "global_taxonomy": 52198,
        "product_context_confirmed": 561,
        "product_context_downgrade": DOWNGRADE_COMPONENTS,
    }
    assert header["unmapped_fragments_total"] == 143
    assert header["unmapped_fragments_unique"] == 60
    assert len(header["canonical_material_counts"]) == 50


def test_tuple_counts_sum_to_components() -> None:
    tuples = _fixture()["tuples"]
    assert len(tuples) == UNIQUE_TUPLES
    assert sum(row["count"] for row in tuples) == COMPONENTS
    assert (
        sum(
            row["count"] for row in tuples if row["class_resolution"] == "product_context_downgrade"
        )
        == DOWNGRADE_COMPONENTS
    )


def test_dataset_materials_stay_inside_registry() -> None:
    reg = default_registry()
    allowed = set(reg.canonical) | set(reg.uncertain_terms)
    used = {row["canonical_material"] for row in _fixture()["tuples"]}
    assert used <= allowed
    assert used - set(reg.canonical) == set(reg.uncertain_terms)


def test_every_dataset_tuple_match_keys_reproduced() -> None:
    bad = []
    for row in _fixture()["tuples"]:
        got = list(
            component_match_keys(
                row["base_fiber"], row["canonical_material"], row["material_class"]
            )
        )
        if got != row["php_match_keys"]:
            bad.append((row["canonical_material"], got, row["php_match_keys"]))
    assert bad == []


def test_every_dataset_tuple_decomposition_reproduced_from_raw_label() -> None:
    bad = []
    skipped = 0
    for row in _fixture()["tuples"]:
        if row["class_resolution"] == "product_context_downgrade":
            skipped += row["count"]
            continue
        dec = decompose_canonical_fiber(row["raw_label"])
        got = (
            dec.canonical_fiber,
            dec.material_class,
            dec.base_fiber,
            dec.sourcing_modifier,
            dec.treatment_modifier,
            dec.fiber_variant_modifier,
            dec.taxonomy_status,
            dec.decomposition_status,
        )
        expected = (
            row["canonical_material"],
            row["material_class"],
            row["base_fiber"],
            row["sourcing_modifier"],
            row["treatment_modifier"],
            row["fiber_variant_modifier"],
            row["taxonomy_status"],
            row["decomposition_status"],
        )
        if got != expected:
            bad.append((row["raw_label"], row["class_resolution"], got, expected))
    assert skipped == DOWNGRADE_COMPONENTS
    assert bad == []


@needs_dataset
def test_live_recount_matches_frozen_fixture() -> None:
    assert DATASET is not None
    tool = load_tool("extract_dataset_tuples")
    live = tool.summarize(DATASET)
    fixture = _fixture()

    for key in (
        "dataset_sha256",
        "records",
        "sections",
        "components",
        "by_source",
        "taxonomy_status",
        "decomposition_status",
        "class_resolution",
        "canonical_material_counts",
        "eligibility",
        "unmapped_fragments_total",
        "unmapped_fragments_unique",
        "unique_tuples",
    ):
        assert live["header"][key] == fixture["header"][key], key

    stripped = [
        {k: v for k, v in row.items() if k != "php_match_keys"} for row in fixture["tuples"]
    ]
    assert live["tuples"] == stripped


@needs_dataset
def test_live_downgrade_product_ids_are_traceable() -> None:
    assert DATASET is not None
    tool = load_tool("extract_dataset_tuples")
    ids: list[str] = []
    for record in tool.iter_array(DATASET):
        for section in record.get("material_sections", []):
            for material in section.get("materials", []):
                provenance = material.get("provenance") or {}
                if provenance.get("class_resolution") == "product_context_downgrade":
                    assert provenance.get("raw_label") == "Polyurethane"
                    assert material.get("material_class") == "uncertain"
                    assert material.get("decomposition_status") == "uncertain"
                    assert material.get("base_fiber") is None
                    assert material.get("canonical_material") == "polyurethane"
                    assert record.get("source_dataset") == "asos"
                    eligibility = record.get("eligibility") or {}
                    assert eligibility.get("material_eligibility") == "quarantined_unresolved"
                    ids.append(str(record.get("product_id")))
    assert ids == [
        "asos_115963533",
        "asos_116769311",
        "asos_117769912",
        "asos_119704591",
        "asos_119894105",
        "asos_120646833",
        "asos_121661837",
        "asos_122695233",
        "asos_123111141",
        "asos_123373898",
        "asos_124343370",
        "asos_125825152",
        "asos_125825153",
    ]


@needs_dataset
def test_live_counts_match_integration_summary() -> None:
    assert LARAVEL_REPO is not None
    summary_path = (
        Path(LARAVEL_REPO) / "storage/app/datasets/unified/processed/integration_summary.json"
    )
    data = json.loads(summary_path.read_text(encoding="utf-8"))
    assert data["input_counts"]["total"] == RECORDS
    assert data["input_counts"]["asos"] == 27148
    assert data["input_counts"]["wfc"] == 1949
    assert data["output_counts"]["total_integrated"] == RECORDS
    assert data["output_counts"]["accounting_balanced"] is True
