"""Stage 4.2.1 D-1/D-2: inference contract + evidence threshold scenarios.

All data is synthetic evidence counts (no real users). Thresholds exercised
are the documented PROPOSED defaults; no effectiveness claim is made.
"""

from __future__ import annotations

from datetime import UTC, datetime, timedelta
from typing import Any

import pytest
from pydantic import ValidationError

from skinfit_ai.experiments.inference_contract import (
    CONTRACT_VERSION,
    InferenceRequest,
    infer_from_contract,
)

NOW = datetime(2026, 12, 12, 12, 0, tzinfo=UTC)


def _row(
    value: str = "cotton",
    *,
    pos: int = 0,
    neg: int = 0,
    streak: int = 0,
    days_ago: int = 1,
    weather: str = "hot",
    activity: str = "any",
    attr_type: str = "material",
) -> dict[str, Any]:
    return {
        "attribute_type": attr_type,
        "attribute_value": value,
        "weather_bucket": weather,
        "activity_bucket": activity,
        "positive_count": pos,
        "negative_count": neg,
        "consecutive_negative_count": streak,
        "last_evidence_at": (NOW - timedelta(days=days_ago)).isoformat(),
    }


def _infer(evidence: list[dict[str, Any]], **overrides: Any) -> Any:
    payload: dict[str, Any] = {
        "contract_version": "inference-1",
        "user_ref": "u_synthetic",
        "batch_id": "batch-test",
        "base_revision": 0,
        "evidence_cutoff": NOW.isoformat(),
        "evidence": evidence,
    }
    payload.update(overrides)
    request = InferenceRequest.model_validate(payload)
    return infer_from_contract(request, taxonomy_version="1.0.0")


def _dirs(response: Any) -> list[tuple[str, str, str]]:
    return [(i.attribute_value, i.weather_bucket, i.direction) for i in response.inferred]


# --- Scenarios A-L ---------------------------------------------------------


def test_a_insufficient_evidence_yields_nothing() -> None:
    assert _infer([_row(pos=2)]).inferred == []


def test_b_strong_positive() -> None:
    response = _infer([_row(pos=8, neg=1)])
    assert _dirs(response) == [("cotton", "hot", "positive")]
    assert response.inferred[0].confidence_tier == "strong"


def test_c_strong_negative() -> None:
    response = _infer([_row(pos=1, neg=8, streak=5)])
    assert _dirs(response) == [("cotton", "hot", "negative")]


def test_d_balanced_and_e_conflict_yield_nothing() -> None:
    assert _infer([_row(pos=4, neg=4, streak=2)]).inferred == []
    assert _infer([_row(pos=3, neg=3, streak=1)]).inferred == []


def test_f_stale_evidence_yields_nothing() -> None:
    assert _infer([_row(pos=6, days_ago=120)]).inferred == []


def test_g_reactivation_with_fresh_evidence() -> None:
    stale_only = _infer([_row(pos=6, days_ago=100)])
    assert stale_only.inferred == []
    reactivated = _infer([_row(pos=9, days_ago=2)])
    assert _dirs(reactivated) == [("cotton", "hot", "positive")]


def test_h_contexts_stay_separate() -> None:
    response = _infer(
        [
            _row(pos=8, neg=1, weather="hot"),
            _row(pos=2, weather="cold"),
        ]
    )
    assert _dirs(response) == [("cotton", "hot", "positive")]


def test_i_explicit_precedence_suppresses_both_directions() -> None:
    neg_cotton = _infer(
        [_row(pos=1, neg=8, streak=5)],
        explicit={"preferred_materials": ["cotton"], "avoided_materials": []},
    )
    assert neg_cotton.inferred == []
    pos_wool = _infer(
        [_row(value="wool", pos=8, neg=1)],
        explicit={"preferred_materials": [], "avoided_materials": ["wool"]},
    )
    assert pos_wool.inferred == []


def test_j_empty_evidence_is_valid_noop() -> None:
    response = _infer([])
    assert response.inferred == []
    assert response.contract_version == CONTRACT_VERSION


def test_l_multiple_materials_independent_verdicts() -> None:
    response = _infer(
        [
            _row(value="cotton", pos=8, neg=1),
            _row(value="wool", pos=1, neg=8, streak=4),
            _row(value="linen", pos=2, neg=0),
        ]
    )
    assert _dirs(response) == [
        ("cotton", "hot", "positive"),
        ("wool", "hot", "negative"),
    ]


def test_k_replaced_evidence_contributes_nothing() -> None:
    # Replaced interactions are unknown-label: a caller must never turn them
    # into evidence counts. With only replaced-derived rows absent, the
    # contract input is simply empty for that material.
    response = _infer([_row(value="cotton", pos=0, neg=0, streak=0)])
    assert response.inferred == []


# --- Boundaries & validation ----------------------------------------------


def test_boundary_dominance_inclusive_at_80_percent() -> None:
    assert _dirs(_infer([_row(pos=4, neg=1)])) == [("cotton", "hot", "positive")]
    assert _infer([_row(pos=4, neg=2, streak=1)]).inferred == []


def test_streak_cannot_exceed_negative_count() -> None:
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {
                "user_ref": "u",
                "contract_version": "inference-1",
                "batch_id": "b",
                "base_revision": 0,
                "evidence_cutoff": "2026-12-12T12:00:00+00:00",
                "evidence": [_row(pos=0, neg=2, streak=3)],
            }
        )


def test_counts_reject_bool_and_float() -> None:
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {
                "user_ref": "u",
                "contract_version": "inference-1",
                "batch_id": "b",
                "base_revision": 0,
                "evidence_cutoff": "2026-12-12T12:00:00+00:00",
                "evidence": [_row(pos=True)],
            }
        )
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {
                "user_ref": "u",
                "contract_version": "inference-1",
                "batch_id": "b",
                "base_revision": 0,
                "evidence_cutoff": "2026-12-12T12:00:00+00:00",
                "evidence": [_row(pos=1.5)],  # type: ignore[arg-type]
            }
        )


def test_naive_last_evidence_rejected_and_unknown_weather_rejected() -> None:
    row = _row(pos=6)
    row["last_evidence_at"] = "2026-12-11T12:00:00"  # naive
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {
                "user_ref": "u",
                "contract_version": "inference-1",
                "batch_id": "b",
                "base_revision": 0,
                "evidence_cutoff": "2026-12-12T12:00:00+00:00",
                "evidence": [row],
            }
        )
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {
                "user_ref": "u",
                "contract_version": "inference-1",
                "batch_id": "b",
                "base_revision": 0,
                "evidence_cutoff": "2026-12-12T12:00:00+00:00",
                "evidence": [_row(pos=6, weather="scorching")],
            }
        )


def test_contract_version_and_user_ref_required() -> None:
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {
                "contract_version": "inference-1",
                "batch_id": "b",
                "base_revision": 0,
                "evidence_cutoff": "2026-12-12T12:00:00+00:00",
                "evidence": [],
            }
        )
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {"user_ref": "u", "contract_version": "inference-99", "evidence": []}
        )


def test_sensitivity_monotonicity() -> None:
    evidence = [
        _row(value="cotton", pos=9, neg=1),
        _row(value="wool", pos=1, neg=9, streak=6),
        _row(value="linen", pos=4, neg=1),
        _row(value="polyester", pos=7, neg=2, streak=1),
    ]

    def count_strong(**kw: Any) -> int:
        from skinfit_ai.features.contextual_aggregation import EvidenceCounts
        from skinfit_ai.ranking.preference_inference import infer_preferences

        aggregated = {
            ("material", value, "hot", "any"): EvidenceCounts(
                positive=p, negative=n, consecutive_negative=s, last_interacted_at=NOW
            )
            for value, p, n, s in [
                ("cotton", 9, 1, 0),
                ("wool", 1, 9, 6),
                ("linen", 4, 1, 0),
                ("polyester", 7, 2, 1),
            ]
        }
        return len(infer_preferences(aggregated, now=NOW, **kw))

    by_minimum = [count_strong(min_evidence=m) for m in (3, 5, 8, 10)]
    assert by_minimum == sorted(by_minimum, reverse=True)
    by_dominance = [count_strong(dominance_ratio=d) for d in (0.7, 0.8, 0.9)]
    assert by_dominance == sorted(by_dominance, reverse=True)
    # Evidence rows are unused by count_strong; keep the fixture referenced.
    assert evidence


def test_evaluations_report_outcome_per_evidence_key() -> None:
    response = _infer(
        [
            _row(value="cotton", pos=8, neg=1),
            _row(value="wool", pos=3, neg=3, streak=1),
            _row(value="linen", pos=2),
            _row(value="silk", pos=6, days_ago=120),
        ]
    )
    outcomes = {e.attribute_value: e.outcome for e in response.evaluations}
    assert outcomes == {
        "cotton": "emitted",
        "wool": "conflicting",
        "linen": "insufficient",
        "silk": "stale",
    }
    assert response.batch_id == "batch-test"
    assert response.base_revision == 0
    assert response.evaluation_scope == "full_profile"


def test_suppressed_outcome_reported_not_emitted() -> None:
    response = _infer(
        [_row(value="wool", pos=8, neg=1)],
        explicit={"preferred_materials": [], "avoided_materials": ["wool"]},
    )
    assert response.inferred == []
    assert response.evaluations[0].outcome == "suppressed_by_explicit"


def test_duplicate_evidence_key_rejected() -> None:
    with pytest.raises(ValidationError):
        _infer([_row(pos=6), _row(pos=7)])


def test_evidence_after_cutoff_rejected() -> None:
    with pytest.raises(ValidationError):
        _infer([_row(pos=6, days_ago=-1)])


def test_partial_scope_echo_and_outside_evidence_rejected() -> None:
    scoped = {
        "attribute_type": "material",
        "attribute_value": "cotton",
        "weather_bucket": "hot",
        "activity_bucket": "any",
    }
    response = _infer(
        [_row(pos=8, neg=1)],
        evaluation_scope="partial",
        scoped_keys=[scoped],
    )
    assert response.evaluation_scope == "partial"
    assert all(e.outcome == "emitted" for e in response.evaluations)
    with pytest.raises(ValidationError):
        _infer(
            [_row(value="wool", pos=8, neg=1)],
            evaluation_scope="partial",
            scoped_keys=[scoped],
        )


def test_contract_version_must_be_explicit() -> None:
    with pytest.raises(ValidationError):
        InferenceRequest.model_validate(
            {
                "user_ref": "u",
                "batch_id": "b",
                "base_revision": 0,
                "evidence_cutoff": "2026-12-12T12:00:00+00:00",
                "evidence": [],
            }
        )


def test_evaluations_outcomes_cover_all_verdicts() -> None:
    response = _infer(
        [
            _row(value="cotton", pos=8, neg=1),
            _row(value="wool", pos=3, neg=3, streak=1),
            _row(value="linen", pos=2),
            _row(value="silk", pos=6, days_ago=120),
            _row(value="denim", pos=4, neg=2, streak=1),
            _row(value="rayon", pos=8, neg=1),
        ],
        explicit={"preferred_materials": [], "avoided_materials": ["rayon"]},
    )
    outcomes = {e.attribute_value: e.outcome for e in response.evaluations}
    assert outcomes == {
        "cotton": "emitted",
        "wool": "conflicting",
        "linen": "insufficient",
        "silk": "stale",
        "denim": "weak",
        "rayon": "suppressed_by_explicit",
    }
    assert {i.attribute_value for i in response.inferred} == {"cotton"}


def test_full_profile_evaluations_cover_only_evidence_keys() -> None:
    response = _infer([_row(pos=8, neg=1)])
    assert [e.attribute_value for e in response.evaluations] == ["cotton"]


def test_explicit_alias_suppresses_via_taxonomy_resolution() -> None:
    # "Katun" is an Indonesian alias of canonical cotton: precedence must
    # resolve through taxonomy, not raw string equality.
    response = _infer(
        [_row(value="cotton", pos=8, neg=1)],
        explicit={"preferred_materials": [], "avoided_materials": ["Katun"]},
    )
    assert response.inferred == []
    assert response.evaluations[0].outcome == "suppressed_by_explicit"


def test_taxonomy_version_mismatch_rejected() -> None:
    with pytest.raises(ValueError, match="taxonomy_version_mismatch"):
        _infer([_row(pos=8, neg=1)], expected_taxonomy_version="0.0.0")


def test_taxonomy_version_match_accepted() -> None:
    response = _infer([_row(pos=8, neg=1)], expected_taxonomy_version="1.0.0")
    assert response.taxonomy_version == "1.0.0"
    assert len(response.inferred) == 1


def test_evaluations_exactly_one_per_evidence_key() -> None:
    response = _infer(
        [_row(pos=8, neg=1), _row(value="wool", pos=1, neg=8, streak=5), _row(value="linen", pos=1)]
    )
    assert len(response.evaluations) == 3
    assert {e.attribute_value for e in response.evaluations} == {"cotton", "wool", "linen"}
