"""Fail-closed invariants I1-I5 for the normalizer, checked as properties."""

from __future__ import annotations

import random
from typing import Any

import pytest

from skinfit_ai.taxonomy.normalizer import normalize_material, normalize_material_list
from skinfit_ai.taxonomy.registry import default_registry
from tests.taxonomy.helpers import load_golden


def _all_inputs() -> list[str]:
    reg = default_registry()
    terms = [*reg.canonical, *reg.aliases_en, *reg.aliases_id, *reg.uncertain_terms]
    fuzz = [c["input"] for c in load_golden("differential_fuzz_corpus.json")["cases"]]
    return [*terms, *fuzz]


def test_i1_only_resolved_has_resolved_status_and_unknown_never_resolves() -> None:
    reg = default_registry()
    for raw in _all_inputs():
        r = normalize_material(raw)
        if r.normalization_status == "resolved":
            assert r.canonical_material is not None
            assert r.taxonomy_status in ("canonical", "mapped_alias")
        else:
            if r.canonical_material is not None:
                # the only sanctioned case: Laravel's ambiguous canonical decompositions
                assert r.normalization_status == "ambiguous"
                assert r.canonical_material in reg.uncertain_canonical_decompositions
                assert r.base_fiber is None
        if r.taxonomy_status in ("unrecognized", "uncertain_review", "invalid"):
            assert r.normalization_status != "resolved"


def test_i1_typos_and_collision_terms_are_never_guessed() -> None:
    for raw in ["polyestr", "coton", "spandx", "lycra", "lycra elastane", "elastic", "tencel", "fleece"]:
        r = normalize_material(raw)
        assert r.normalization_status != "resolved"
        assert r.base_fiber is None
        assert r.canonical_material is None


def test_i2_no_nonempty_unresolved_string_is_dropped() -> None:
    rnd = random.Random(7)
    pool = _all_inputs()
    for _ in range(200):
        items = [rnd.choice(pool) for _ in range(rnd.randint(1, 6))]
        res = normalize_material_list(items)
        unresolved = {t.normalized_input for t in res.unresolved_terms}
        for raw in items:
            single = normalize_material(raw)
            if single.normalization_status != "resolved" and single.normalized_input != "":
                assert single.normalized_input in res.effective_terms
                assert single.normalized_input in unresolved


@pytest.mark.parametrize("junk", [None, True, False, 0, 7, 1.5, [], {}, [1], {"a": 1}])
def test_i4_total_function_non_string_items_are_unresolved_never_effective(junk: Any) -> None:
    res = normalize_material_list([junk, "cotton"])
    assert res.effective_terms == ("cotton",)
    assert len(res.unresolved_terms) == 1
    assert res.unresolved_terms[0].normalization_status == "invalid"


def test_i4_empty_and_whitespace_strings_are_skipped_like_laravel() -> None:
    res = normalize_material_list(["", "   ", "\t"])
    assert res.effective_terms == () and res.unresolved_terms == ()
    assert len(res.items) == 3


def test_i5_pure_and_deterministic() -> None:
    sample = _all_inputs()[:200]
    assert [normalize_material(s) for s in sample] == [normalize_material(s) for s in sample]
