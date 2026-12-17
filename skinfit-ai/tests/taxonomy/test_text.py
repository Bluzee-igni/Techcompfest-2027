"""Text primitives. Expectations come from PHP-generated golden, not hand-written guesses."""

from __future__ import annotations

import pytest

from skinfit_ai.taxonomy.text import ascii_lower, clean_material_text, php_empty
from tests.taxonomy.helpers import load_golden


def test_clean_text_matches_php_normalized_input_for_every_golden_case() -> None:
    fixture = load_golden("material_normalize_golden.json")
    mismatches = [
        (c["input"], c["expected"]["normalized_input"], clean_material_text(c["input"]))
        for c in fixture["cases"]
        if clean_material_text(c["input"]) != c["expected"]["normalized_input"]
    ]
    assert mismatches == []


def test_clean_text_matches_php_on_fuzz_corpus() -> None:
    fixture = load_golden("differential_fuzz_corpus.json")
    bad = [c["input"] for c in fixture["cases"] if clean_material_text(c["input"]) != c["expected"]["normalized_input"]]
    assert bad == []


def test_ascii_lower_only_touches_ascii_letters() -> None:
    assert ascii_lower("COTTON \u00c9\u0130") == "cotton \u00c9\u0130"
    assert ascii_lower("Organic Cotton") == "organic cotton"


@pytest.mark.parametrize("value", [None, "", "0", 0, 0.0, False, [], {}])
def test_php_empty_true(value: object) -> None:
    assert php_empty(value) is True


@pytest.mark.parametrize("value", ["00", "0.0", " ", "a", 1, -1, 0.5, True, [0], {"a": 0}])
def test_php_empty_false(value: object) -> None:
    assert php_empty(value) is False
