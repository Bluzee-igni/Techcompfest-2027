"""Tests for classify_products.py coverage of light_exercise-relevant items.

Verifies that items unsuitable for light_exercise (lingerie, swimwear, etc.)
are excluded from the ASOS accepted catalog at ETL time, and that sportswear
items (sports tops, athletic joggers, etc.) are correctly classified so their
subcategory carries the metadata Laravel's LightExerciseEligibility uses.

This does NOT test ETL exclusion of every product: it focuses on the
classification boundary relevant to light_exercise recommendations.
"""

from __future__ import annotations

import sys
from pathlib import Path

SRC_DIR = Path(__file__).resolve().parents[2] / "src"
if str(SRC_DIR) not in sys.path:
    sys.path.insert(0, str(SRC_DIR))

from skinfit_ai.etl.sources.asos.classify_products import (
    classify,
    normalize,
    matches,
    contains_any,
    EXCLUDED_RULES,
    EXCLUDED_DETAILS,
)


# ---------------------------------------------------------------------------
# Helper: build a minimal ASOS record for classification
# ---------------------------------------------------------------------------


def _record(*, name: str, details_type: str = "", brand: str = "") -> dict:
    """Build a minimal ASOS-like extracted record for the classify() function."""
    details_text = f"{details_type} by {brand}" if brand else details_type
    return {
        "data": {"name": name},
        "extracted": {
            "Product Details": details_text,
            "Brand": brand,
        },
    }


# ---------------------------------------------------------------------------
# A. Items that MUST be excluded from the catalog (should never reach V2 DB)
# ---------------------------------------------------------------------------


class TestExcludedAtETL:
    """Items that classify_products.py must exclude before they reach the DB."""

    def test_sports_bra_excluded(self) -> None:
        status, _ = classify(_record(name="Nike Sports Bra", details_type="sports bra", brand="Nike"))
        assert status == "excluded", "Sports bra must be excluded"

    def test_bralette_excluded(self) -> None:
        status, _ = classify(_record(name="Lace Bralette", details_type="bralette"))
        assert status == "excluded", "Bralette must be excluded"

    def test_bralet_excluded(self) -> None:
        status, _ = classify(_record(name="Black Bralet Top", details_type="bralet"))
        assert status == "excluded", "Bralet must be excluded"

    def test_bikini_excluded(self) -> None:
        status, _ = classify(_record(name="Triangle Bikini Top", details_type="bikini top"))
        assert status == "excluded", "Bikini must be excluded"

    def test_swimwear_excluded(self) -> None:
        status, _ = classify(_record(name="One Piece Swimsuit", details_type="swimwear"))
        assert status == "excluded", "Swimwear must be excluded"

    def test_swimsuit_excluded(self) -> None:
        status, _ = classify(_record(name="Swimsuit Black", details_type="swimsuit"))
        assert status == "excluded"

    def test_lingerie_excluded(self) -> None:
        status, _ = classify(_record(name="Lace Lingerie Set", details_type="lingerie"))
        assert status == "excluded"

    def test_bodysuit_excluded_via_rules(self) -> None:
        # Bodysuit is in EXCLUDED_RULES
        status, _ = classify(_record(name="Stretch Bodysuit", details_type="bodysuit"))
        assert status == "excluded"

    def test_shapewear_excluded(self) -> None:
        status, _ = classify(_record(name="Firm Control Shapewear", details_type="shapewear"))
        assert status == "excluded"

    def test_excluded_rules_contain_core_intimate_terms(self) -> None:
        """Spot-check the EXCLUDED_RULES set has the key exclusion terms."""
        mandatory_excluded = {"bra", "bras", "sports bra", "bralette", "bikini", "swimwear", "swimsuit", "lingerie"}
        for term in mandatory_excluded:
            assert term in EXCLUDED_RULES, f"'{term}' must be in EXCLUDED_RULES"

    def test_excluded_details_contain_core_intimate_terms(self) -> None:
        mandatory_excluded = {"lingerie", "bra", "bras", "swimwear", "beachwear"}
        for term in mandatory_excluded:
            assert term in EXCLUDED_DETAILS, f"'{term}' must be in EXCLUDED_DETAILS"


# ---------------------------------------------------------------------------
# B. Items that MUST be accepted and correctly classified
# ---------------------------------------------------------------------------


class TestSportswearClassified:
    """Sportswear items must be accepted with a category that Laravel can rank."""

    def test_sports_top_classified_as_top(self) -> None:
        status, cat = classify(_record(name="Nike Sports Top", details_type="sports top", brand="Nike"))
        assert status == "accepted", "Sports top must be accepted"
        assert cat == "top", f"Sports top must classify as 'top', got '{cat}'"

    def test_sports_tshirt_classified_as_top(self) -> None:
        status, cat = classify(_record(name="Adidas Sport T-Shirt", details_type="sports top", brand="Adidas"))
        assert status == "accepted"
        assert cat == "top"

    def test_running_top_via_product_name(self) -> None:
        # A running top product with generic details type "tops" should still classify
        status, cat = classify(_record(name="Running Performance Top", details_type="tops"))
        assert status == "accepted"
        assert cat == "top"

    def test_athletic_jacket_classified_as_outer(self) -> None:
        status, cat = classify(_record(name="Athletic Track Jacket", details_type="track jacket", brand="Gymshark"))
        assert status == "accepted"
        assert cat == "outer"

    def test_joggers_classified_as_bottom(self) -> None:
        status, cat = classify(_record(name="Slim Fit Joggers", details_type="joggers"))
        assert status == "accepted"
        assert cat == "bottom"

    def test_sweatshirt_classified_as_outer(self) -> None:
        status, cat = classify(_record(name="Classic Sweatshirt", details_type="hoodies and sweatshirts"))
        assert status == "accepted"
        assert cat == "outer"

    def test_sports_leggings_classified_as_bottom(self) -> None:
        status, cat = classify(_record(name="High Waist Sports Leggings", details_type="leggings"))
        assert status == "accepted"
        assert cat == "bottom"


class TestCasualEligibleItems:
    """Regular clothing that is eligible (casual tier) for light_exercise."""

    def test_regular_tshirt_classified_as_top(self) -> None:
        status, cat = classify(_record(name="Basic Cotton T-Shirt", details_type="t shirt"))
        assert status == "accepted"
        assert cat == "top"

    def test_long_sleeve_shirt(self) -> None:
        status, cat = classify(_record(name="Long Sleeve Shirt", details_type="shirts"))
        assert status == "accepted"
        assert cat == "top"

    def test_relaxed_top(self) -> None:
        status, cat = classify(_record(name="Relaxed Fit Top", details_type="tops"))
        assert status == "accepted"
        assert cat == "top"

    def test_casual_joggers(self) -> None:
        status, cat = classify(_record(name="Casual Joggers", details_type="joggers"))
        assert status == "accepted"
        assert cat == "bottom"

    def test_comfortable_trousers(self) -> None:
        status, cat = classify(_record(name="Comfortable Wide Leg Trousers", details_type="trousers"))
        assert status == "accepted"
        assert cat == "bottom"

    def test_tank_top_accepted(self) -> None:
        """Tank tops are NOT automatically excluded from light_exercise."""
        status, cat = classify(_record(name="Basic Tank Top", details_type="tank tops"))
        assert status == "accepted"
        assert cat == "top"

    def test_sleeveless_shirt_accepted(self) -> None:
        """Sleeveless shirts are NOT automatically excluded from light_exercise."""
        status, cat = classify(_record(name="Sleeveless Vest Top", details_type="vests"))
        assert status == "accepted"
        assert cat == "top"

    def test_shorts_accepted(self) -> None:
        """Shorts are NOT automatically excluded from light_exercise."""
        status, cat = classify(_record(name="Casual Cotton Shorts", details_type="shorts"))
        assert status == "accepted"
        assert cat == "bottom"


# ---------------------------------------------------------------------------
# C. Tokenization safety: 'bra' must not block unrelated words
# ---------------------------------------------------------------------------


class TestTokenizationSafety:
    """Verify that partial matches on 'bra' don't block legitimate products."""

    def test_braid_not_excluded(self) -> None:
        """'braid' contains 'bra' as substring but is not a bra."""
        # The EXCLUDED_RULES check in classify_products uses contains_any which calls matches()
        # which uses whole-word-boundary regex — 'braid' should NOT match 'bra'.
        assert not matches("braid trim top", "bra"), "word 'braid' must not match token 'bra'"
        assert not matches("macrame braid", "bra"), "'braid' must not match 'bra'"

    def test_library_not_excluded(self) -> None:
        """'library' contains 'bra' but should not be excluded."""
        assert not matches("library edition shorts", "bra")

    def test_zebra_not_excluded_as_bra(self) -> None:
        """'zebra' print should not trigger bra exclusion."""
        assert not matches("zebra print leggings", "bra")
        # Verify the actual classify result too
        status, cat = classify(_record(name="Zebra Print Leggings", details_type="leggings"))
        assert status == "accepted"
        assert cat == "bottom"

    def test_swimwear_not_matched_on_swim_alone(self) -> None:
        """'swim' in a product name without 'swimwear'/'swimsuit' should not exclude."""
        # "swim shorts" is a borderline case — the ETL currently doesn't exclude it
        # explicitly as a standalone compound, so it stays in the catalog; Laravel
        # eligibility handles activity-suitability at recommendation time.
        result = matches("swim shorts top", "swimwear")
        assert not result, "'swim shorts' must not match 'swimwear' via word-boundary"


# ---------------------------------------------------------------------------
# D. normalize() helper correctness
# ---------------------------------------------------------------------------


class TestNormalizeHelper:
    def test_normalize_lowercases(self) -> None:
        assert normalize("Sports BRA") == "sports bra"

    def test_normalize_strips_punctuation(self) -> None:
        assert normalize("t-shirt") == "t shirt"

    def test_normalize_collapses_spaces(self) -> None:
        assert normalize("  sports   top  ") == "sports top"

    def test_normalize_handles_none_equivalent(self) -> None:
        assert normalize("") == ""
        assert normalize("  ") == ""
