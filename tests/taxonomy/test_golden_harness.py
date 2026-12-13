"""Task 0: golden harness must reproduce Laravel's own test oracles through the real PHP code."""

from __future__ import annotations

from tests.taxonomy.helpers import needs_php, run_php


@needs_php
def test_runner_reproduces_laravel_test_oracles() -> None:
    # Expected values are asserted by Laravel tests/Feature/MaterialTextNormalizerTest.php.
    out = run_php(
        "normalize",
        ["spandex", "PU", "Katun", "  ReCyClEd   NyLoN\u2122  \t", "Tencel", "lycra", "coton"],
    )
    spandex, pu, katun, recycled, tencel, lycra, coton = out
    assert (spandex["canonical_material"], spandex["taxonomy_status"]) == ("elastane", "mapped_alias")
    assert (pu["canonical_material"], pu["base_fiber"]) == ("polyurethane", None)
    assert (katun["canonical_material"], katun["base_fiber"]) == ("cotton", "cotton")
    assert recycled["normalized_input"] == "recycled nylon"
    assert recycled["base_fiber"] == "nylon"
    assert recycled["modifiers"]["sourcing_modifier"] == "recycled"
    assert tencel["canonical_material"] is None
    assert (tencel["taxonomy_status"], tencel["normalization_status"]) == ("uncertain_review", "ambiguous")
    assert (lycra["taxonomy_status"], lycra["normalization_status"]) == ("unrecognized", "unknown")
    assert coton["canonical_material"] is None


@needs_php
def test_runner_list_matches_laravel_safety_oracle() -> None:
    # MaterialTextNormalizerTest::test_comfort_profile...: ['Spandex','Lycra'] -> ['elastane','lycra'].
    [res] = run_php("normalize_list", [["Spandex", "Lycra"]])
    assert res["effective_terms"] == ["elastane", "lycra"]
    assert [t["normalized_input"] for t in res["unresolved_terms"]] == ["lycra"]
