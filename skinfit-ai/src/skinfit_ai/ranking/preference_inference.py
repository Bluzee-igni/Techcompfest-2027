"""Preference inference over contextual evidence (Stage 4 library).

Applies the Stage 4.4 tier order — conflicting, then recency, then minimum
evidence, then dominance — over aggregated counts. All thresholds are
PROPOSED calibration starting points passed as parameters; nothing here is
wired into the HTTP contract yet (bucket transport is a pending decision).
Explicit preferences always take precedence over inferred buckets.
"""

from __future__ import annotations

from dataclasses import dataclass
from datetime import datetime, timedelta
from typing import Literal

from skinfit_ai.features.contextual_aggregation import ContextKey, EvidenceCounts

PROPOSED_MIN_EVIDENCE = 5
PROPOSED_CONFLICT_MIN = 3
PROPOSED_DOMINANCE_RATIO = 0.8
PROPOSED_RECENCY_DAYS = 90


@dataclass(frozen=True, slots=True)
class InferredPreference:
    """One strong-evidence inferred bucket (positive or negative)."""

    attribute_type: str
    attribute_value: str
    weather_bucket: str
    activity_bucket: str
    direction: Literal["positive", "negative"]
    total_evidence: int
    positive_ratio: float
    negative_ratio: float
    consecutive_negative: int


EvidenceVerdict = Literal[
    "strong_positive", "strong_negative", "conflicting", "stale", "insufficient", "weak"
]


def classify_evidence(
    counts: EvidenceCounts,
    *,
    now: datetime,
    min_evidence: int = PROPOSED_MIN_EVIDENCE,
    conflict_min: int = PROPOSED_CONFLICT_MIN,
    dominance_ratio: float = PROPOSED_DOMINANCE_RATIO,
    recency_days: int = PROPOSED_RECENCY_DAYS,
) -> EvidenceVerdict:
    """Classify one evidence cell by the frozen tier order.

    Order: conflicting, then stale/future, then minimum evidence, then
    dominance. Single source of truth shared by inference and contract
    evaluation reporting — changing the order here changes both.
    """
    if counts.positive >= conflict_min and counts.negative >= conflict_min:
        return "conflicting"
    cutoff = now - timedelta(days=recency_days)
    if counts.last_interacted_at is None or counts.last_interacted_at < cutoff:
        return "stale"
    if counts.last_interacted_at > now:
        return "stale"
    total = counts.total
    if total < min_evidence:
        return "insufficient"
    if counts.positive / total >= dominance_ratio:
        return "strong_positive"
    if counts.negative / total >= dominance_ratio:
        return "strong_negative"
    return "weak"


def infer_preferences(
    aggregated: dict[ContextKey, EvidenceCounts],
    *,
    now: datetime,
    min_evidence: int = PROPOSED_MIN_EVIDENCE,
    conflict_min: int = PROPOSED_CONFLICT_MIN,
    dominance_ratio: float = PROPOSED_DOMINANCE_RATIO,
    recency_days: int = PROPOSED_RECENCY_DAYS,
) -> list[InferredPreference]:
    """Infer strong buckets; weak/insufficient/conflicting/stale yield nothing."""
    inferred: list[InferredPreference] = []
    for (attr_type, attr_value, weather, activity), counts in aggregated.items():
        verdict = classify_evidence(
            counts,
            now=now,
            min_evidence=min_evidence,
            conflict_min=conflict_min,
            dominance_ratio=dominance_ratio,
            recency_days=recency_days,
        )
        if verdict not in ("strong_positive", "strong_negative"):
            continue
        total = counts.total
        positive_ratio = counts.positive / total
        negative_ratio = counts.negative / total
        direction: Literal["positive", "negative"] = (
            "positive" if verdict == "strong_positive" else "negative"
        )
        inferred.append(
            InferredPreference(
                attribute_type=attr_type,
                attribute_value=attr_value,
                weather_bucket=weather,
                activity_bucket=activity,
                direction=direction,
                total_evidence=total,
                positive_ratio=positive_ratio,
                negative_ratio=negative_ratio,
                consecutive_negative=counts.consecutive_negative,
            )
        )
    inferred.sort(
        key=lambda i: (i.attribute_type, i.attribute_value, i.weather_bucket, i.activity_bucket)
    )
    return inferred


def apply_explicit_precedence(
    inferred: list[InferredPreference],
    *,
    preferred_terms: frozenset[str],
    avoided_terms: frozenset[str],
) -> list[InferredPreference]:
    """Drop material buckets that conflict with explicit profile terms.

    Negative buckets never override an explicit preference; positive buckets
    never resurrect an explicitly avoided material. Non-material buckets pass
    through unchanged (explicit material terms cannot adjudicate them here).
    """
    kept: list[InferredPreference] = []
    for item in inferred:
        if item.attribute_type == "material":
            if item.direction == "negative" and item.attribute_value in preferred_terms:
                continue
            if item.direction == "positive" and item.attribute_value in avoided_terms:
                continue
        kept.append(item)
    return kept
