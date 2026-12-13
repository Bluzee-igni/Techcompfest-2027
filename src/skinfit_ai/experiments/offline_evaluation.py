"""Offline evaluation harness for AI profile inference (Stage 5.7).

Pure measurement utilities over synthetic fixtures: outcome distributions,
stability probes, and a baseline-vs-experimental ranking comparison where
inferred preferences act only as a soft adjustment. Nothing here is wired
into production ranking, and no quality metric is computed — there is no
ground truth in this repository. All inputs must be labeled synthetic.
"""

from __future__ import annotations

from collections import Counter
from dataclasses import dataclass

from skinfit_ai.experiments.inference_contract import (
    EvidenceRow,
    InferenceRequest,
    InferenceResponse,
)
from skinfit_ai.features.contextual_aggregation import ContextKey
from skinfit_ai.ranking.preference_inference import InferredPreference
from skinfit_ai.schemas.rank import RankResponse

SOFT_INFERRED_BOOST = 0.10


@dataclass(frozen=True, slots=True)
class DistributionSummary:
    """Outcome distribution of one inference response."""

    total_evidence: int
    emitted: int
    conflicting: int
    insufficient: int
    weak: int
    stale: int
    suppressed_by_explicit: int
    positive_strong: int
    negative_strong: int


def summarize_response(response: InferenceResponse) -> DistributionSummary:
    """Count evaluation outcomes and strong directions in an inference response."""
    outcomes = Counter(e.outcome for e in response.evaluations)
    return DistributionSummary(
        total_evidence=len(response.evaluations),
        emitted=outcomes.get("emitted", 0),
        conflicting=outcomes.get("conflicting", 0),
        insufficient=outcomes.get("insufficient", 0),
        weak=outcomes.get("weak", 0),
        stale=outcomes.get("stale", 0),
        suppressed_by_explicit=outcomes.get("suppressed_by_explicit", 0),
        positive_strong=sum(1 for i in response.inferred if i.direction == "positive"),
        negative_strong=sum(1 for i in response.inferred if i.direction == "negative"),
    )


@dataclass(frozen=True, slots=True)
class RankingComparison:
    """Baseline vs experimental ordering over the same submitted candidates."""

    baseline_order: tuple[str, ...]
    experimental_order: tuple[str, ...]
    top_changed: bool
    positions_changed: int
    discordant_pairs: int
    avoided_present_experimental: tuple[str, ...]


def experimental_scores(
    baseline: RankResponse,
    inferred: list[InferredPreference],
    *,
    candidate_terms: dict[str, frozenset[str]],
) -> dict[str, float]:
    """Adjust baseline scores with inferred buckets (soft signal only).

    A candidate gains ``+SOFT_INFERRED_BOOST`` per matched positive inferred
    bucket (attribute value in its material terms, any context) and loses the
    same per matched negative bucket. Hard exclusions from baseline (e.g.
    avoided materials) are inherited: this function only re-scores products
    already present in the baseline response.
    """
    positive_terms = {i.attribute_value.lower() for i in inferred if i.direction == "positive"}
    negative_terms = {i.attribute_value.lower() for i in inferred if i.direction == "negative"}
    scores: dict[str, float] = {}
    for item in baseline.ranked:
        terms = {t.lower() for t in candidate_terms.get(item.product_id, frozenset())}
        score = item.score
        if terms & positive_terms:
            score += SOFT_INFERRED_BOOST
        if terms & negative_terms:
            score -= SOFT_INFERRED_BOOST
        scores[item.product_id] = min(1.0, max(0.0, score))
    return scores


def compare_rankings(
    baseline: RankResponse,
    inferred: list[InferredPreference],
    *,
    candidate_terms: dict[str, frozenset[str]],
    avoided_terms: frozenset[str] = frozenset(),
) -> RankingComparison:
    """Compare baseline ordering with the soft-signal experimental ordering."""
    scores = experimental_scores(baseline, inferred, candidate_terms=candidate_terms)
    experimental_order = tuple(sorted(scores, key=lambda pid: (-scores[pid], pid)))
    baseline_order = tuple(item.product_id for item in baseline.ranked)

    positions_changed = sum(
        1
        for idx, pid in enumerate(baseline_order)
        if idx >= len(experimental_order) or experimental_order[idx] != pid
    )
    discordant = 0
    for i in range(len(baseline_order)):
        for j in range(i + 1, len(baseline_order)):
            a, b = baseline_order[i], baseline_order[j]
            if experimental_order.index(a) > experimental_order.index(b):
                discordant += 1

    avoided_present = tuple(
        pid
        for pid in experimental_order
        if {t.lower() for t in candidate_terms.get(pid, frozenset())} & avoided_terms
    )
    return RankingComparison(
        baseline_order=baseline_order,
        experimental_order=experimental_order,
        top_changed=bool(
            baseline_order and experimental_order and baseline_order[0] != experimental_order[0]
        ),
        positions_changed=positions_changed,
        discordant_pairs=discordant,
        avoided_present_experimental=avoided_present,
    )


@dataclass(frozen=True, slots=True)
class ShadowResult:
    """Shadow comparison outcome; ``experimental`` is None when disabled."""

    enabled: bool
    baseline: RankResponse
    experimental: RankingComparison | None


def shadow_compare(
    baseline: RankResponse,
    inferred: list[InferredPreference],
    *,
    enabled: bool,
    candidate_terms: dict[str, frozenset[str]],
    avoided_terms: frozenset[str] = frozenset(),
) -> ShadowResult:
    """Compute the experimental ranking only when shadow mode is enabled.

    Disabled (the default) returns the baseline untouched — the shape a
    future feature-flagged endpoint wiring must preserve.
    """
    if not enabled:
        return ShadowResult(enabled=False, baseline=baseline, experimental=None)
    return ShadowResult(
        enabled=True,
        baseline=baseline,
        experimental=compare_rankings(
            baseline, inferred, candidate_terms=candidate_terms, avoided_terms=avoided_terms
        ),
    )


def evidence_key_of(row: EvidenceRow) -> ContextKey:
    """Context key of an InferenceRequest evidence row."""
    return (row.attribute_type, row.attribute_value, row.weather_bucket, row.activity_bucket)


def request_evidence_keys(request: InferenceRequest) -> tuple[ContextKey, ...]:
    return tuple(evidence_key_of(row) for row in request.evidence)
