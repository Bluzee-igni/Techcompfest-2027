"""Stage 8 synthetic profile validation of the Stage 7 experimental engine.

All scenarios are explicitly SYNTHETIC profiles over inline candidates; they validate
constraint/scoring behavior only and make no claim about real users. Invariants:
hard avoided exclusion, unknown never matches, incomplete composition falls back to
legacy boost, contextual inferred signals never override explicit preferences.
"""

from __future__ import annotations

from typing import Any

from skinfit_ai.ranking.preference_inference import InferredPreference
from skinfit_ai.ranking.rule_based import RuleBasedV2RankingService
from skinfit_ai.schemas.rank import RankRequest

ENGINE = RuleBasedV2RankingService()


def _request(
    candidates: list[dict[str, Any]],
    *,
    preferred: list[str] | None = None,
    avoided: list[str] | None = None,
) -> RankRequest:
    payload: dict[str, Any] = {
        "allowed_product_ids": [str(c["product_id"]) for c in candidates],
        "inline_candidates": candidates,
    }
    if preferred is not None or avoided is not None:
        payload["preferences"] = {
            "preferred_materials": preferred or [],
            "avoided_materials": avoided or [],
        }
    return RankRequest.model_validate(payload)


def _ranked(request: RankRequest, **kwargs: Any) -> dict[str, Any]:
    response = ENGINE.rank(
        request, request_id="synthetic-profile", taxonomy_version="1.0.0", **kwargs
    )
    return {item.product_id: item for item in response.ranked}


def _inferred(value: str, direction: str, weather: str = "any") -> InferredPreference:
    return InferredPreference(
        attribute_type="material",
        attribute_value=value,
        weather_bucket=weather,
        activity_bucket="any",
        direction=direction,  # type: ignore[arg-type]
        total_evidence=9,
        positive_ratio=0.9 if direction == "positive" else 0.1,
        negative_ratio=0.1 if direction == "positive" else 0.9,
        consecutive_negative=0 if direction == "positive" else 5,
    )


COTTON = {"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]}
WOOL = {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]}


def test_scenario_preferred_and_avoided() -> None:
    by_id = _ranked(_request([COTTON, WOOL], preferred=["cotton"], avoided=["wool"]))
    assert by_id["p-cotton"].score == 0.8
    assert "p-wool" not in by_id  # hard exclusion, no boost possible


def test_scenario_unknown_material_never_matches() -> None:
    by_id = _ranked(
        _request(
            [{"product_id": "p-x", "materials": [{"raw_label": "Unobtanium"}]}],
            preferred=["cotton", "unobtanium"],
        )
    )
    assert by_id["p-x"].score == 0.3
    assert "preferred_material_match" not in by_id["p-x"].reason_codes


def test_scenario_incomplete_composition_falls_back_to_legacy_boost() -> None:
    by_id = _ranked(
        _request(
            [
                {
                    "product_id": "p-mix",
                    "materials": [
                        {"raw_label": "Cotton", "percentage": 80.0},
                        {"raw_label": "Wool"},  # percentage missing -> composition incomplete
                    ],
                }
            ],
            preferred=["cotton"],
        )
    )
    assert by_id["p-mix"].score == 0.8
    assert "composition_weighted_match" not in by_id["p-mix"].reason_codes
    assert "composition_invalid_ignored" not in by_id["p-mix"].reason_codes


def test_scenario_contact_and_composition_scaling() -> None:
    contact = _ranked(
        _request(
            [
                {
                    "product_id": "p-c",
                    "materials": [{"raw_label": "Cotton", "contact_likelihood": "unlikely_direct"}],
                }
            ],
            preferred=["cotton"],
        )
    )
    assert contact["p-c"].score == 0.575
    composition = _ranked(
        _request(
            [
                {
                    "product_id": "p-m",
                    "materials": [
                        {"raw_label": "Cotton", "percentage": 80.0},
                        {"raw_label": "Wool", "percentage": 20.0},
                    ],
                }
            ],
            preferred=["cotton"],
        )
    )
    assert composition["p-m"].score == 0.74


def test_scenario_contextual_weather_bucket_matching() -> None:
    request = _request([COTTON])
    hot = [_inferred("cotton", "positive", weather="hot")]
    applied = _ranked(request, inferred=hot, context_weather="hot")
    assert applied["p-cotton"].score == 0.6
    ignored = _ranked(request, inferred=hot, context_weather="cold")
    assert ignored["p-cotton"].score == 0.5


def test_scenario_conflicting_preferences_explicit_wins() -> None:
    # Explicit preferred + avoided on same material -> candidate excluded (avoided is hard).
    by_id = _ranked(_request([COTTON, WOOL], preferred=["cotton"], avoided=["cotton"]))
    assert "p-cotton" not in by_id
    # Inferred negative must not cancel an explicit preferred boost.
    by_id2 = _ranked(
        _request([COTTON], preferred=["cotton"]),
        inferred=[_inferred("cotton", "negative")],
    )
    assert by_id2["p-cotton"].score == 0.8


def test_scenario_cold_start_no_preferences_tie_break() -> None:
    by_id = _ranked(_request([WOOL, COTTON]))
    assert by_id["p-cotton"].score == 0.5
    assert by_id["p-wool"].score == 0.5
    response = ENGINE.rank(_request([WOOL, COTTON]), request_id="t", taxonomy_version="1.0.0")
    assert [item.product_id for item in response.ranked] == ["p-cotton", "p-wool"]


def test_scenario_multiple_avoided_materials_all_excluded() -> None:
    by_id = _ranked(
        _request(
            [COTTON, WOOL, {"product_id": "p-linen", "materials": [{"raw_label": "Linen"}]}],
            avoided=["wool", "linen"],
        )
    )
    assert set(by_id) == {"p-cotton"}


def test_scenario_unresolved_and_missing_metadata_neutral() -> None:
    by_id = _ranked(
        _request(
            [
                {"product_id": "p-unresolved", "materials": [{"raw_label": "Zorblax"}]},
                {"product_id": "p-nodata"},
            ],
            preferred=["cotton"],
        )
    )
    assert by_id["p-unresolved"].score == 0.3  # penalized, never a match
    assert "material_unknown" in by_id["p-unresolved"].reason_codes
    assert by_id["p-nodata"].score == 0.5  # missing stays neutral
    assert "missing_material_data" in by_id["p-nodata"].reason_codes


def test_scenario_invalid_composition_over_100_ignored() -> None:
    by_id = _ranked(
        _request(
            [
                {
                    "product_id": "p-bad",
                    "materials": [
                        {"raw_label": "Cotton", "percentage": 90.0},
                        {"raw_label": "Wool", "percentage": 50.0},
                    ],
                }
            ],
            preferred=["cotton"],
        )
    )
    assert by_id["p-bad"].score == 0.8  # legacy full boost; invalid composition ignored
    assert "composition_invalid_ignored" in by_id["p-bad"].reason_codes


def test_scenario_multiple_components_partial_unknown_flagged() -> None:
    by_id = _ranked(
        _request(
            [
                {
                    "product_id": "p-multi",
                    "materials": [
                        {"raw_label": "Cotton"},
                        {"raw_label": "Zorblax"},
                        {"raw_label": "Linen"},
                    ],
                }
            ],
            preferred=["cotton"],
        )
    )
    assert by_id["p-multi"].score == 0.8
    assert "partial_material_unknown" in by_id["p-multi"].reason_codes
    assert "preferred_material_match" in by_id["p-multi"].reason_codes


def test_scenario_determinism_repeated_ranking_identical() -> None:
    request = _request([WOOL, COTTON], preferred=["cotton"])
    first = ENGINE.rank(request, request_id="t", taxonomy_version="1.0.0")
    second = ENGINE.rank(request, request_id="t", taxonomy_version="1.0.0")
    assert first.model_dump() == second.model_dump()


def test_scenario_weather_null_only_any_bucket_applies() -> None:
    request = _request([COTTON])
    hot_only = _ranked(request, inferred=[_inferred("cotton", "positive", weather="hot")])
    assert hot_only["p-cotton"].score == 0.5  # context_weather=None: hot bucket inapplicable
    any_bucket = _ranked(request, inferred=[_inferred("cotton", "positive")])
    assert any_bucket["p-cotton"].score == 0.6


def test_scenario_non_any_activity_bucket_skipped() -> None:
    bucket = _inferred("cotton", "positive")
    object.__setattr__(bucket, "activity_bucket", "exercise")
    by_id = _ranked(_request([COTTON]), inferred=[bucket], context_weather=None)
    assert by_id["p-cotton"].score == 0.5
    assert "inferred_preference_match" not in by_id["p-cotton"].reason_codes


def test_scenario_duplicate_components_scored_as_supplied() -> None:
    by_id = _ranked(
        _request(
            [
                {
                    "product_id": "p-dup",
                    "materials": [
                        {"raw_label": "Cotton", "percentage": 40.0},
                        {"raw_label": "Cotton", "percentage": 40.0},
                        {"raw_label": "Wool", "percentage": 20.0},
                    ],
                }
            ],
            preferred=["cotton"],
        )
    )
    # Duplicate rows are taken as supplied (source semantics): cotton share = 80/100.
    assert by_id["p-dup"].score == 0.74


def test_scenario_empty_candidate_list_rejected_by_schema() -> None:
    import pytest
    from pydantic import ValidationError

    with pytest.raises(ValidationError):
        RankRequest.model_validate({"allowed_product_ids": ["p-a"], "inline_candidates": []})
