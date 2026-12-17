"""Stage 5.7 offline evaluation tests (synthetic only, no quality claims)."""

from __future__ import annotations

from datetime import UTC, datetime, timedelta
from typing import Any

from skinfit_ai.experiments.inference_contract import InferenceRequest, infer_from_contract
from skinfit_ai.experiments.offline_evaluation import (
    compare_rankings,
    shadow_compare,
    summarize_response,
)
from skinfit_ai.ranking.preference_inference import InferredPreference
from skinfit_ai.ranking.rule_based import RuleBasedV2RankingService
from skinfit_ai.schemas.rank import RankRequest

NOW = datetime(2026, 12, 12, 12, 0, tzinfo=UTC)


def _row(
    value: str,
    pos: int,
    neg: int,
    *,
    streak: int = 0,
    days: int = 5,
    weather: str = "hot",
) -> dict[str, Any]:
    return {
        "attribute_type": "material",
        "attribute_value": value,
        "weather_bucket": weather,
        "activity_bucket": "any",
        "positive_count": pos,
        "negative_count": neg,
        "consecutive_negative_count": streak,
        "last_evidence_at": (NOW - timedelta(days=days)).isoformat(),
    }


def _infer(evidence: list[dict[str, Any]], **overrides: Any) -> Any:
    payload: dict[str, Any] = {
        "contract_version": "inference-1",
        "batch_id": "eval-batch",
        "base_revision": 0,
        "evidence_cutoff": NOW.isoformat(),
        "user_ref": "u_synthetic",
        "evidence": evidence,
    }
    payload.update(overrides)
    request = InferenceRequest.model_validate(payload)
    return infer_from_contract(request, taxonomy_version="1.0.0")


def _synthetic_evidence() -> list[dict[str, Any]]:
    return [
        _row("cotton", 9, 1),
        _row("cotton", 1, 0, weather="cold", days=10),
        _row("wool", 8, 1, weather="cold"),
        _row("wool", 1, 9, streak=6),
        _row("linen", 4, 1, weather="mild", days=20),
        _row("polyester", 7, 2, streak=1, days=40),
        _row("nylon", 3, 3, streak=1, weather="cold", days=15),
        _row("fleece", 6, 0, weather="unknown", days=100),
        _row("silk", 2, 2),
        _row("cashmere", 12, 1, days=120),
        _row("denim", 5, 4, streak=2, weather="mild", days=10),
        _row("rayon", 0, 6, streak=6, weather="cold", days=2),
    ]


def test_distribution_counts_on_synthetic_evidence() -> None:
    response = _infer(
        _synthetic_evidence(), explicit={"preferred_materials": [], "avoided_materials": ["rayon"]}
    )
    summary = summarize_response(response)
    assert summary.total_evidence == 12
    assert summary.emitted == 5
    assert summary.positive_strong == 3
    assert summary.negative_strong == 2
    assert summary.conflicting == 2
    assert summary.insufficient == 2
    assert summary.stale == 2
    assert summary.weak == 1
    assert summary.suppressed_by_explicit == 0
    assert {i.attribute_value for i in response.inferred} == {"cotton", "linen", "rayon", "wool"}


def test_inference_is_deterministic() -> None:
    first = _infer(_synthetic_evidence())
    second = _infer(_synthetic_evidence())
    assert first.model_dump() == second.model_dump()


def test_adding_positive_evidence_never_flips_direction_spuriously() -> None:
    strong = _infer([_row("cotton", 8, 1)])
    assert strong.inferred[0].direction == "positive"
    more_positive = _infer([_row("cotton", 12, 1)])
    assert more_positive.inferred[0].direction == "positive"
    # Crossing dominance downward removes the bucket (weak), never flips sign.
    diluted = _infer([_row("cotton", 8, 3, streak=1)])
    assert diluted.inferred == []


def test_context_specific_bucket_does_not_generalize() -> None:
    response = _infer(
        [_row("cotton", 9, 1, weather="hot"), _row("cotton", 1, 0, weather="cold", days=10)]
    )
    assert [(i.attribute_value, i.weather_bucket) for i in response.inferred] == [("cotton", "hot")]


def test_ranking_comparison_soft_signal_only() -> None:
    candidates = [
        {"product_id": "prod-a", "materials": [{"raw_label": "Cotton"}]},
        {"product_id": "prod-b", "materials": [{"raw_label": "Wool"}]},
        {"product_id": "prod-c", "materials": [{"raw_label": "Linen"}]},
        {"product_id": "prod-d", "materials": [{"raw_label": "Polyester"}]},
        {"product_id": "prod-e", "materials": [{"raw_label": "Cotton"}, {"raw_label": "Wool"}]},
    ]
    request = RankRequest.model_validate(
        {
            "allowed_product_ids": [c["product_id"] for c in candidates],
            "inline_candidates": candidates,
            "preferences": {"preferred_materials": [], "avoided_materials": []},
        }
    )
    baseline = RuleBasedV2RankingService().rank(
        request, request_id="eval", taxonomy_version="1.0.0"
    )
    inferred = [
        InferredPreference(
            attribute_type="material",
            attribute_value="cotton",
            weather_bucket="hot",
            activity_bucket="any",
            direction="positive",
            total_evidence=10,
            positive_ratio=0.9,
            negative_ratio=0.1,
            consecutive_negative=0,
        ),
        InferredPreference(
            attribute_type="material",
            attribute_value="wool",
            weather_bucket="cold",
            activity_bucket="any",
            direction="negative",
            total_evidence=9,
            positive_ratio=0.11,
            negative_ratio=0.89,
            consecutive_negative=6,
        ),
    ]
    terms = {
        "prod-a": frozenset({"cotton"}),
        "prod-b": frozenset({"wool"}),
        "prod-c": frozenset({"linen"}),
        "prod-d": frozenset({"polyester"}),
        "prod-e": frozenset({"cotton", "wool"}),
    }
    comparison = compare_rankings(baseline, inferred, candidate_terms=terms)
    assert comparison.baseline_order == ("prod-a", "prod-b", "prod-c", "prod-d", "prod-e")
    assert comparison.experimental_order == ("prod-a", "prod-c", "prod-d", "prod-e", "prod-b")
    assert comparison.top_changed is False
    assert comparison.positions_changed == 4
    assert comparison.discordant_pairs == 3
    assert comparison.avoided_present_experimental == ()


def test_shadow_disabled_returns_baseline_untouched() -> None:
    candidates = [{"product_id": "prod-a", "materials": [{"raw_label": "Cotton"}]}]
    request = RankRequest.model_validate(
        {"allowed_product_ids": ["prod-a"], "inline_candidates": candidates}
    )
    baseline = RuleBasedV2RankingService().rank(
        request, request_id="eval", taxonomy_version="1.0.0"
    )
    shadow = shadow_compare(baseline, [], enabled=False, candidate_terms={})
    assert shadow.enabled is False
    assert shadow.experimental is None
    assert shadow.baseline is baseline
