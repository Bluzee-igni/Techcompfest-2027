"""decompose_canonical_fiber parity with Laravel data-pipeline/mappings.py (offline contract)."""

from __future__ import annotations

from skinfit_ai.taxonomy.decomposer import decompose_canonical_fiber
from skinfit_ai.taxonomy.registry import default_registry
from tests.taxonomy.helpers import as_json, assert_header_matches_baseline, load_golden


def test_decompose_parity_with_mappings_py_golden() -> None:
    fixture = load_golden("decompose_golden.json")
    assert_header_matches_baseline(fixture)
    assert len(fixture["cases"]) >= 94
    bad = [
        (c["input"], c["expected"], got)
        for c in fixture["cases"]
        if (got := as_json(decompose_canonical_fiber(c["input"]))) != c["expected"]
    ]
    assert bad == []


def test_decompose_invariants_over_all_79_terms() -> None:
    reg = default_registry()
    terms = [*reg.material_class_map, *reg.aliases_en]
    assert len(terms) == 79
    for term in terms:
        d = decompose_canonical_fiber(term)
        if d.base_fiber is not None:
            assert d.material_class == "fiber"
            assert d.decomposition_status in ("exact_base", "decomposed")
            assert d.taxonomy_status in ("canonical", "mapped_alias")
    for term in reg.non_fiber_materials:
        assert decompose_canonical_fiber(term).base_fiber is None


def test_indonesian_aliases_are_not_resolved_on_the_offline_path() -> None:
    d = decompose_canonical_fiber("katun")
    assert d.taxonomy_status == "unrecognized"
    assert d.decomposition_status == "unsupported"
    assert d.base_fiber is None


def test_decompose_lookup_key_differs_from_runtime_cleaning_for_nbsp() -> None:
    # mappings.py uses str.split() (Unicode whitespace); MaterialTextNormalizer does not strip NBSP.
    assert decompose_canonical_fiber("\u00a0cotton").canonical_fiber == "cotton"
