"""normalize_material / normalize_material_list parity with Laravel MaterialTextNormalizer."""

from __future__ import annotations

from typing import Any

from skinfit_ai.taxonomy.normalizer import normalize_material, normalize_material_list
from skinfit_ai.taxonomy.registry import default_registry
from tests.taxonomy.helpers import as_json, assert_header_matches_baseline, load_golden


def _mismatches(fixture_name: str) -> list[tuple[Any, Any, Any]]:
    fixture = load_golden(fixture_name)
    assert_header_matches_baseline(fixture)
    return [
        (c["input"][:40] if isinstance(c["input"], str) else c["input"], c["expected"], got)
        for c in fixture["cases"]
        if (got := as_json(normalize_material(c["input"]))) != c["expected"]
    ]


def test_normalize_parity_with_php_golden() -> None:
    fixture = load_golden("material_normalize_golden.json")
    assert len(fixture["cases"]) >= 150
    assert _mismatches("material_normalize_golden.json") == []


def test_golden_covers_every_registry_term() -> None:
    reg = default_registry()
    inputs = {c["input"] for c in load_golden("material_normalize_golden.json")["cases"]}
    terms = set(reg.canonical) | set(reg.aliases_en) | set(reg.aliases_id) | set(reg.uncertain_terms)
    assert len(terms) == 87
    assert terms <= inputs


def test_normalize_list_parity_with_php_golden() -> None:
    fixture = load_golden("material_normalize_list_golden.json")
    assert_header_matches_baseline(fixture)
    assert len(fixture["cases"]) >= 40
    bad = [
        (c["input"], c["expected"], got)
        for c in fixture["cases"]
        if (got := as_json(normalize_material_list(c["input"]))) != c["expected"]
    ]
    assert bad == []


def test_differential_fuzz_has_no_mismatch_or_exception() -> None:
    fixture = load_golden("differential_fuzz_corpus.json")
    assert_header_matches_baseline(fixture)
    assert len(fixture["cases"]) == 500
    bad = [
        (c["input"][:30], c["expected"], got)
        for c in fixture["cases"]
        if (got := as_json(normalize_material(c["input"]))) != c["expected"]
    ]
    assert bad == []
