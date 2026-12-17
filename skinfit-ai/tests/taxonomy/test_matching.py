"""component_match_keys / terms_match_keys parity and the base_fiber > canonical > class hierarchy."""

from __future__ import annotations

from typing import Any

from skinfit_ai.taxonomy.matching import component_match_keys, terms_match_keys
from tests.taxonomy.helpers import assert_header_matches_baseline, load_golden


def test_component_match_keys_parity_with_php() -> None:
    fixture = load_golden("match_keys_golden.json")
    assert_header_matches_baseline(fixture)
    assert len(fixture["cases"]) >= 40
    bad = [
        (c["input"], c["expected"], got)
        for c in fixture["cases"]
        if (got := list(component_match_keys(**c["input"]))) != c["expected"]
    ]
    assert bad == []


def test_terms_match_keys_matrix_parity_with_php() -> None:
    fixture = load_golden("match_keys_golden.json")
    assert len(fixture["match_matrix"]) > 100
    bad = [
        (c["input"], c["expected"])
        for c in fixture["match_matrix"]
        if terms_match_keys(c["input"]["terms"], c["input"]["keys"]) is not c["expected"]
    ]
    assert bad == []


def _keys(base: Any, canonical: Any, cls: Any) -> list[str]:
    return list(component_match_keys(base, canonical, cls))


def _php_expected(terms: list[str], keys: list[str]) -> bool:
    fixture = load_golden("match_keys_golden.json")
    for c in fixture["match_matrix"]:
        if c["input"]["terms"] == terms and c["input"]["keys"] == keys:
            return bool(c["expected"])
    raise AssertionError(f"scenario not in PHP golden: {terms} vs {keys}")


def test_order_dedupe_and_empty_handling() -> None:
    assert _keys("cotton", "organic cotton", "fiber") == ["cotton", "organic cotton", "fiber"]
    assert _keys("cotton", "cotton", "cotton") == ["cotton"]
    assert _keys(None, "leather", "hide") == ["leather", "hide"]
    assert _keys("0", "cotton", "fiber") == ["cotton", "fiber"]
    assert _keys("", None, "") == []


def test_hierarchy_scenarios_equal_php_results() -> None:
    cases = [
        (["cotton"], _keys("cotton", "organic cotton", "fiber"), True),
        (["cotton"], _keys("cotton", "recycled cotton", "fiber"), True),
        (["cotton"], _keys("cotton", "waxed cotton", "fiber"), True),
        (["organic cotton"], _keys("cotton", "cotton", "fiber"), False),
        (["wool"], _keys("wool", "merino wool", "fiber"), True),
        (["polyamide"], _keys("nylon", "nylon", "fiber"), False),
        (["viscose"], _keys("rayon", "rayon", "fiber"), False),
        (["fiber"], _keys("cotton", "cotton", "fiber"), True),  # Q7 class-level match
    ]
    for terms, keys, expected in cases:
        assert _php_expected(terms, keys) is expected
        assert terms_match_keys(terms, keys) is expected


def test_ascii_only_lowercasing_for_matching() -> None:
    assert terms_match_keys(["COTTON"], ["cotton"]) is True
    assert terms_match_keys(["\u00c9cotton"], ["\u00e9cotton"]) is False
