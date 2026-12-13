"""Stage 4 rule-based recommendation engine tests (real engine, no stub).

Engine contract under test:
- Preferred-material matches boost score; avoided matches are excluded (hard).
- Unknown/missing material data never counts as a match (neutral or penalized).
- Deterministic ordering: score desc, then product_id asc; scores in [0, 1].
- Output ids are always a subset of submitted inline candidate ids.
No effectiveness metric is claimed: weights are the documented v1 heuristic.
"""

from __future__ import annotations

from typing import Any

from fastapi.testclient import TestClient

from skinfit_ai.api.app import create_app
from skinfit_ai.config import Settings
from skinfit_ai.ranking.rule_based import RuleBasedV2RankingService
from skinfit_ai.ranking.service import UnavailableRankingService
from skinfit_ai.schemas.rank import RankRequest

ENGINE = RuleBasedV2RankingService()
TOKEN_SETTINGS = Settings(app_env="testing", service_token=None)


def _request(
    candidates: list[dict[str, Any]],
    *,
    preferred: list[str] | None = None,
    avoided: list[str] | None = None,
    allowed: list[str] | None = None,
) -> RankRequest:
    payload: dict[str, Any] = {
        "allowed_product_ids": allowed
        if allowed is not None
        else [str(c["product_id"]) for c in candidates],
        "inline_candidates": candidates,
    }
    if preferred is not None or avoided is not None:
        payload["preferences"] = {
            "preferred_materials": preferred or [],
            "avoided_materials": avoided or [],
        }
    return RankRequest.model_validate(payload)


def _rank(request: RankRequest) -> list[Any]:
    return ENGINE.rank(request, request_id="test-1", taxonomy_version="1.0.0").ranked


def _by_id(ranked: list[Any]) -> dict[str, Any]:
    return {item.product_id: item for item in ranked}


def test_preferred_material_match_boosts_and_orders_first() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]},
                {"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]},
            ],
            preferred=["cotton"],
        )
    )
    assert [item.product_id for item in ranked] == ["p-cotton", "p-wool"]
    by_id = _by_id(ranked)
    assert by_id["p-cotton"].score > by_id["p-wool"].score
    assert "preferred_material_match" in by_id["p-cotton"].reason_codes
    assert "preferred_material_match" not in by_id["p-wool"].reason_codes


def test_indonesian_alias_preference_matches_canonical_candidate() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]},
                {"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]},
            ],
            preferred=["Katun"],
        )
    )
    assert ranked[0].product_id == "p-cotton"


def test_raw_only_candidate_material_is_normalized() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]},
                {"product_id": "p-katun", "materials": [{"raw_label": "Katun"}]},
            ],
            preferred=["cotton"],
        )
    )
    assert ranked[0].product_id == "p-katun"
    assert "preferred_material_match" in ranked[0].reason_codes


def test_avoided_material_candidate_is_excluded() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]},
                {"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]},
            ],
            preferred=["cotton"],
            avoided=["wool"],
        )
    )
    assert [item.product_id for item in ranked] == ["p-cotton"]


def test_avoided_base_fiber_excludes_derived_candidate() -> None:
    ranked = _rank(
        _request(
            [
                {
                    "product_id": "p-organic",
                    "materials": [
                        {"raw_label": "Organic Cotton", "canonical_material": "organic cotton"}
                    ],
                },
                {"product_id": "p-linen", "materials": [{"raw_label": "Linen"}]},
            ],
            avoided=["cotton"],
        )
    )
    assert [item.product_id for item in ranked] == ["p-linen"]


def test_no_preferences_ties_break_by_product_id() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-b", "materials": [{"raw_label": "Cotton"}]},
                {"product_id": "p-a", "materials": [{"raw_label": "Cotton"}]},
            ]
        )
    )
    assert [item.product_id for item in ranked] == ["p-a", "p-b"]
    assert ranked[0].score == ranked[1].score


def test_unknown_material_is_neutral_not_a_match_and_penalized() -> None:
    ranked = _rank(
        _request(
            [{"product_id": "p-unknown", "materials": [{"raw_label": "Unobtanium"}]}],
            preferred=["cotton"],
        )
    )
    assert ranked[0].score == 0.3
    assert "material_unknown" in ranked[0].reason_codes
    assert "preferred_material_match" not in ranked[0].reason_codes


def test_unknown_preferred_term_does_not_match_unknown_candidate() -> None:
    ranked = _rank(
        _request(
            [{"product_id": "p-x", "materials": [{"raw_label": "Unobtanium"}]}],
            preferred=["unobtanium"],
        )
    )
    assert ranked[0].score == 0.3
    assert "preferred_material_match" not in ranked[0].reason_codes


def test_missing_material_data_is_neutral_with_reason() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]},
                {"product_id": "p-nodata"},
            ],
            preferred=["cotton"],
        )
    )
    by_id = _by_id(ranked)
    assert by_id["p-nodata"].score == 0.5
    assert "missing_material_data" in by_id["p-nodata"].reason_codes


def test_partial_unknown_material_keeps_match_without_penalty() -> None:
    ranked = _rank(
        _request(
            [
                {
                    "product_id": "p-mix",
                    "materials": [{"raw_label": "Cotton"}, {"raw_label": "Unobtanium"}],
                }
            ],
            preferred=["cotton"],
        )
    )
    assert ranked[0].score == 0.8
    assert "partial_material_unknown" in ranked[0].reason_codes
    assert "material_unknown" not in ranked[0].reason_codes


def test_scores_valid_ranks_sequential_and_subset() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-b", "materials": [{"raw_label": "Wool"}]},
                {"product_id": "p-a", "materials": [{"raw_label": "Cotton"}]},
                {"product_id": "p-c"},
            ],
            preferred=["cotton"],
            avoided=["polyester"],
            allowed=["p-a", "p-b", "p-c", "p-not-inline"],
        )
    )
    assert {item.product_id for item in ranked} <= {"p-a", "p-b", "p-c"}
    assert [item.rank for item in ranked] == list(range(1, len(ranked) + 1))
    assert all(0.0 <= item.score <= 1.0 for item in ranked)
    scores = [item.score for item in ranked]
    assert scores == sorted(scores, reverse=True)


def test_ranking_is_deterministic() -> None:
    request = _request(
        [
            {"product_id": "p-b", "materials": [{"raw_label": "Wool"}]},
            {"product_id": "p-a", "materials": [{"raw_label": "Cotton"}]},
        ],
        preferred=["cotton"],
    )
    first = ENGINE.rank(request, request_id="t", taxonomy_version="1.0.0")
    second = ENGINE.rank(request, request_id="t", taxonomy_version="1.0.0")
    assert first.model_dump() == second.model_dump()


def test_all_candidates_avoided_returns_empty_ranking() -> None:
    ranked = _rank(
        _request(
            [{"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]}],
            avoided=["wool"],
        )
    )
    assert ranked == []


def test_default_factory_serves_real_ranking_over_http() -> None:
    client = TestClient(create_app(Settings(app_env="testing")))
    response = client.post(
        "/api/v1/rank",
        json={
            "request_id": "api-1",
            "allowed_product_ids": ["p-a", "p-b"],
            "inline_candidates": [
                {"product_id": "p-b", "materials": [{"raw_label": "Wool"}]},
                {"product_id": "p-a", "materials": [{"raw_label": "Cotton"}]},
            ],
            "preferences": {"preferred_materials": ["cotton"], "avoided_materials": []},
        },
    )
    assert response.status_code == 200
    body = response.json()
    assert body["algorithm"] == "rule-based-v2"
    assert [item["product_id"] for item in body["ranked"]] == ["p-a", "p-b"]


def test_explicit_unavailable_service_still_returns_503() -> None:
    client = TestClient(create_app(TOKEN_SETTINGS, ranking_service=UnavailableRankingService()))
    response = client.post(
        "/api/v1/rank",
        json={
            "allowed_product_ids": ["p-a"],
            "inline_candidates": [{"product_id": "p-a"}],
        },
    )
    assert response.status_code == 503
    assert response.json()["code"] == "ranking_unavailable"


def test_preferred_and_avoided_same_material_avoided_wins() -> None:
    ranked = _rank(
        _request(
            [
                {"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]},
                {"product_id": "p-linen", "materials": [{"raw_label": "Linen"}]},
            ],
            preferred=["cotton"],
            avoided=["cotton"],
        )
    )
    assert [item.product_id for item in ranked] == ["p-linen"]


def test_percentage_does_not_change_v1_ranking() -> None:
    without_pct = _rank(
        _request(
            [
                {"product_id": "p-a", "materials": [{"raw_label": "Cotton"}]},
                {"product_id": "p-b", "materials": [{"raw_label": "Wool"}]},
            ],
            preferred=["cotton"],
        )
    )
    with_pct = _rank(
        _request(
            [
                {"product_id": "p-a", "materials": [{"raw_label": "Cotton", "percentage": 10.0}]},
                {"product_id": "p-b", "materials": [{"raw_label": "Wool", "percentage": 90.0}]},
            ],
            preferred=["cotton"],
        )
    )
    assert [(i.product_id, i.score) for i in without_pct] == [
        (i.product_id, i.score) for i in with_pct
    ]


def _rank_with_inferred(
    request: Any, inferred: list[Any], context_weather: str | None = None
) -> Any:
    return ENGINE.rank(
        request,
        request_id="test-1",
        taxonomy_version="1.0.0",
        inferred=inferred,
        context_weather=context_weather,
    ).ranked


def _inferred(value: str, direction: str, weather: str = "any") -> Any:
    from skinfit_ai.ranking.preference_inference import InferredPreference

    return InferredPreference(
        attribute_type="material",
        attribute_value=value,
        weather_bucket=weather,
        activity_bucket="any",
        direction=direction,
        total_evidence=9,
        positive_ratio=0.9 if direction == "positive" else 0.1,
        negative_ratio=0.1 if direction == "positive" else 0.9,
        consecutive_negative=0 if direction == "positive" else 5,
    )


def test_contact_likely_direct_keeps_full_preferred_boost() -> None:
    ranked = _rank(
        _request(
            [
                {
                    "product_id": "p-cotton",
                    "materials": [{"raw_label": "Cotton", "contact_likelihood": "likely_direct"}],
                },
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]},
            ],
            preferred=["cotton"],
        )
    )
    by_id = _by_id(ranked)
    assert by_id["p-cotton"].score == 0.8
    assert "contact_weighted_match" in by_id["p-cotton"].reason_codes


def test_contact_unlikely_direct_scales_preferred_boost() -> None:
    ranked = _rank(
        _request(
            [
                {
                    "product_id": "p-cotton",
                    "materials": [{"raw_label": "Cotton", "contact_likelihood": "unlikely_direct"}],
                },
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]},
            ],
            preferred=["cotton"],
        )
    )
    by_id = _by_id(ranked)
    assert by_id["p-cotton"].score == 0.575  # 0.5 + 0.30 * 0.25
    assert "contact_weighted_match" in by_id["p-cotton"].reason_codes


def test_invalid_contact_likelihood_rejected_by_schema() -> None:
    import pytest
    from pydantic import ValidationError

    with pytest.raises(ValidationError):
        _request(
            [
                {
                    "product_id": "p-a",
                    "materials": [{"raw_label": "Cotton", "contact_likelihood": "direct-ish"}],
                }
            ]
        )


def test_composition_share_scales_preferred_boost() -> None:
    ranked = _rank(
        _request(
            [
                {
                    "product_id": "p-mix",
                    "materials": [
                        {"raw_label": "Cotton", "percentage": 80.0},
                        {"raw_label": "Wool", "percentage": 20.0},
                    ],
                },
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool", "percentage": 100.0}]},
            ],
            preferred=["cotton"],
        )
    )
    by_id = _by_id(ranked)
    assert by_id["p-mix"].score == 0.74  # 0.5 + 0.30 * 0.8
    assert "composition_weighted_match" in by_id["p-mix"].reason_codes


def test_invalid_composition_over_100_ignored_with_reason() -> None:
    ranked = _rank(
        _request(
            [
                {
                    "product_id": "p-mix",
                    "materials": [
                        {"raw_label": "Cotton", "percentage": 80.0},
                        {"raw_label": "Wool", "percentage": 40.0},
                    ],
                }
            ],
            preferred=["cotton"],
        )
    )
    assert ranked[0].score == 0.8  # legacy full boost, percentages ignored
    assert "composition_invalid_ignored" in ranked[0].reason_codes


def test_contextual_inferred_boost_applies_soft_only() -> None:
    ranked = _rank_with_inferred(
        _request(
            [
                {"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]},
                {"product_id": "p-wool", "materials": [{"raw_label": "Wool"}]},
            ]
        ),
        [_inferred("cotton", "positive"), _inferred("wool", "negative")],
    )
    by_id = _by_id(ranked)
    assert by_id["p-cotton"].score == 0.6
    assert by_id["p-wool"].score == 0.4
    assert "inferred_preference_match" in by_id["p-cotton"].reason_codes


def test_contextual_weather_mismatch_not_applied() -> None:
    ranked = _rank_with_inferred(
        _request([{"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]}]),
        [_inferred("cotton", "positive", weather="hot")],
        context_weather="cold",
    )
    assert ranked[0].score == 0.5
    assert "inferred_preference_match" not in ranked[0].reason_codes


def test_inferred_never_overrides_explicit_preferences() -> None:
    ranked = _rank_with_inferred(
        _request(
            [{"product_id": "p-cotton", "materials": [{"raw_label": "Cotton"}]}],
            preferred=["cotton"],
            avoided=["wool"],
        ),
        [_inferred("cotton", "negative"), _inferred("wool", "positive")],
    )
    # Explicit preferred boost stands; inferred negative on it is ignored.
    assert ranked[0].score == 0.8
    assert "inferred_preference_match" not in ranked[0].reason_codes
