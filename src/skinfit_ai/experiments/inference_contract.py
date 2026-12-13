"""D-1 inference contract models (library only — no HTTP endpoint wired).

Design summary:
- Laravel computes aggregate evidence counts from its own interaction store
  and sends ONLY those aggregates (plus pseudonymous user_ref and the explicit
  terms needed for precedence). Raw history and real identities never cross.
- Ratios are NOT sent: Python derives them from counts (single math owner).
- Python returns inferred buckets; Laravel validates and persists the
  snapshot. This module is the testable contract surface for that exchange;
  wiring it to HTTP is a separate, approved-later step.
"""

from __future__ import annotations

from datetime import datetime
from typing import Literal

from pydantic import BaseModel, ConfigDict, Field, field_validator, model_validator

from skinfit_ai.features.contextual_aggregation import ContextKey, EvidenceCounts
from skinfit_ai.features.material_features import preference_features
from skinfit_ai.ranking.preference_inference import (
    PROPOSED_CONFLICT_MIN,
    PROPOSED_DOMINANCE_RATIO,
    PROPOSED_MIN_EVIDENCE,
    PROPOSED_RECENCY_DAYS,
    InferredPreference,
    apply_explicit_precedence,
    classify_evidence,
    infer_preferences,
)
from skinfit_ai.schemas.rank import PreferenceInput

CONTRACT_VERSION: Literal["inference-1"] = "inference-1"
ALGORITHM_VERSION = "preference-inference-1"
MAX_EVIDENCE_ROWS = 1000

WeatherBucket = Literal["hot", "cold", "mild", "unknown", "any"]


class EvidenceRow(BaseModel):
    """One aggregate evidence cell sent by Laravel for one user."""

    model_config = ConfigDict(extra="forbid")

    attribute_type: str = Field(min_length=1, max_length=64)
    attribute_value: str = Field(min_length=1, max_length=128)
    weather_bucket: WeatherBucket
    activity_bucket: str = Field(default="any", min_length=1, max_length=64)
    positive_count: int = Field(strict=True, ge=0)
    negative_count: int = Field(strict=True, ge=0)
    consecutive_negative_count: int = Field(strict=True, ge=0)
    last_evidence_at: datetime

    @field_validator("last_evidence_at", mode="after")
    @classmethod
    def _require_aware(cls, value: datetime) -> datetime:
        if value.tzinfo is None or value.utcoffset() is None:
            raise ValueError("last_evidence_at must be timezone-aware")
        return value

    @model_validator(mode="after")
    def _streak_within_negatives(self) -> EvidenceRow:
        # Streak is a subset of negative evidence (verified in Laravel's
        # applySnapshotDelta); a larger streak is corrupt input, not data.
        if self.consecutive_negative_count > self.negative_count:
            raise ValueError("consecutive_negative_count cannot exceed negative_count")
        return self


class ScopedKey(BaseModel):
    """One context key named by a partial evaluation scope."""

    model_config = ConfigDict(extra="forbid")

    attribute_type: str = Field(min_length=1, max_length=64)
    attribute_value: str = Field(min_length=1, max_length=128)
    weather_bucket: WeatherBucket
    activity_bucket: str = Field(default="any", min_length=1, max_length=64)


class InferenceRequest(BaseModel):
    """Aggregate-only inference request. No raw history, no real identity.

    Batch identity (``batch_id``) and optimistic-concurrency token
    (``base_revision``) are Laravel-owned: Python echoes them and never
    orders by batch_id. ``evidence_cutoff`` is the batch's as-of instant;
    evidence after it is rejected rather than silently included.
    """

    model_config = ConfigDict(extra="forbid")

    # Required and explicit: there is no implicit default version. A caller
    # that omits it fails validation instead of silently riding the default.
    contract_version: Literal["inference-1"]
    request_id: str | None = Field(default=None, min_length=1, max_length=128)
    batch_id: str = Field(min_length=1, max_length=128)
    base_revision: int = Field(strict=True, ge=0)
    evidence_cutoff: datetime
    user_ref: str = Field(min_length=1, max_length=128)
    expected_taxonomy_version: str | None = Field(default=None, max_length=32)
    explicit: PreferenceInput | None = None
    evaluation_scope: Literal["full_profile", "partial"] = "full_profile"
    scoped_keys: list[ScopedKey] = Field(default_factory=list, max_length=MAX_EVIDENCE_ROWS)
    evidence: list[EvidenceRow] = Field(default_factory=list, max_length=MAX_EVIDENCE_ROWS)

    @field_validator("evidence_cutoff", mode="after")
    @classmethod
    def _require_aware_cutoff(cls, value: datetime) -> datetime:
        if value.tzinfo is None or value.utcoffset() is None:
            raise ValueError("evidence_cutoff must be timezone-aware")
        return value

    @model_validator(mode="after")
    def _validate_batch_shape(self) -> InferenceRequest:
        evidence_keys = [
            (r.attribute_type, r.attribute_value, r.weather_bucket, r.activity_bucket)
            for r in self.evidence
        ]
        if len(set(evidence_keys)) != len(evidence_keys):
            raise ValueError("duplicate evidence bucket key")
        if any(r.last_evidence_at > self.evidence_cutoff for r in self.evidence):
            raise ValueError("evidence_after_cutoff: last_evidence_at exceeds evidence_cutoff")
        scoped = [
            (k.attribute_type, k.attribute_value, k.weather_bucket, k.activity_bucket)
            for k in self.scoped_keys
        ]
        if self.evaluation_scope == "partial":
            if not scoped:
                raise ValueError("partial evaluation requires a non-empty scoped_keys")
            if len(set(scoped)) != len(scoped):
                raise ValueError("duplicate scoped key")
            if any(key not in set(scoped) for key in evidence_keys):
                raise ValueError("evidence outside declared partial scope")
        elif scoped:
            raise ValueError("scoped_keys must be empty for full_profile scope")
        return self


class InferredBucketOut(BaseModel):
    model_config = ConfigDict(extra="forbid")

    attribute_type: str
    attribute_value: str
    weather_bucket: str
    activity_bucket: str
    direction: Literal["positive", "negative"]
    confidence_tier: Literal["strong"] = "strong"
    positive_count: int
    negative_count: int
    consecutive_negative_count: int
    positive_ratio: float
    negative_ratio: float
    total_evidence: int


EvaluationOutcome = Literal[
    "emitted", "conflicting", "stale", "insufficient", "weak", "suppressed_by_explicit"
]


class EvaluationOut(BaseModel):
    """Per-evidence-key evaluation verdict (drives Laravel reconciliation)."""

    model_config = ConfigDict(extra="forbid")

    attribute_type: str
    attribute_value: str
    weather_bucket: str
    activity_bucket: str
    outcome: EvaluationOutcome


class InferenceResponse(BaseModel):
    model_config = ConfigDict(extra="forbid")

    contract_version: Literal["inference-1"]
    request_id: str | None = None
    batch_id: str
    base_revision: int
    evaluation_scope: Literal["full_profile", "partial"]
    evidence_cutoff: datetime
    user_ref: str
    algorithm_version: str = ALGORITHM_VERSION
    taxonomy_version: str
    inferred: list[InferredBucketOut] = Field(default_factory=list)
    evaluations: list[EvaluationOut] = Field(default_factory=list)


def infer_from_contract(
    request: InferenceRequest,
    *,
    taxonomy_version: str,
    min_evidence: int = PROPOSED_MIN_EVIDENCE,
    conflict_min: int = PROPOSED_CONFLICT_MIN,
    dominance_ratio: float = PROPOSED_DOMINANCE_RATIO,
    recency_days: int = PROPOSED_RECENCY_DAYS,
) -> InferenceResponse:
    """Run inference over contract evidence. Pure: no I/O, no storage.

    Ratios are derived here from counts (never sent by the caller). Explicit
    precedence is applied last: negative buckets on explicitly preferred terms
    and positive buckets on explicitly avoided terms are suppressed.

    Raises:
        ValueError: with message ``taxonomy_version_mismatch`` when the
            request pins a taxonomy version different from the loaded one.
            The future HTTP layer maps this to ``409`` (B-1 design §7);
            nothing is inferred in that case.
    """
    if (
        request.expected_taxonomy_version is not None
        and request.expected_taxonomy_version != taxonomy_version
    ):
        raise ValueError("taxonomy_version_mismatch")
    now = request.evidence_cutoff
    aggregated: dict[ContextKey, EvidenceCounts] = {}
    for row in request.evidence:
        key: ContextKey = (
            row.attribute_type,
            row.attribute_value,
            row.weather_bucket,
            row.activity_bucket,
        )
        aggregated[key] = EvidenceCounts(
            positive=row.positive_count,
            negative=row.negative_count,
            consecutive_negative=row.consecutive_negative_count,
            last_interacted_at=row.last_evidence_at,
        )

    inferred: list[InferredPreference] = infer_preferences(
        aggregated,
        now=now,
        min_evidence=min_evidence,
        conflict_min=conflict_min,
        dominance_ratio=dominance_ratio,
        recency_days=recency_days,
    )

    emitted_keys = {
        (i.attribute_type, i.attribute_value, i.weather_bucket, i.activity_bucket) for i in inferred
    }
    if request.explicit is not None:
        # Resolve explicit terms through the taxonomy (resolved-only), so an
        # alias such as "Katun" suppresses canonical "cotton" buckets exactly
        # like an already-canonical effective term would.
        resolved = preference_features(request.explicit)
        inferred = apply_explicit_precedence(
            inferred,
            preferred_terms=resolved.preferred_terms,
            avoided_terms=resolved.avoided_terms,
        )
    kept_keys = {
        (i.attribute_type, i.attribute_value, i.weather_bucket, i.activity_bucket) for i in inferred
    }

    evaluations: list[EvaluationOut] = []
    for row in request.evidence:
        key = (
            row.attribute_type,
            row.attribute_value,
            row.weather_bucket,
            row.activity_bucket,
        )
        outcome: EvaluationOutcome
        if key in kept_keys:
            outcome = "emitted"
        elif key in emitted_keys:
            outcome = "suppressed_by_explicit"
        else:
            verdict = classify_evidence(
                aggregated[key],
                now=now,
                min_evidence=min_evidence,
                conflict_min=conflict_min,
                dominance_ratio=dominance_ratio,
                recency_days=recency_days,
            )
            verdict_map: dict[str, EvaluationOutcome] = {
                "strong_positive": "emitted",
                "strong_negative": "emitted",
                "conflicting": "conflicting",
                "stale": "stale",
                "insufficient": "insufficient",
                "weak": "weak",
            }
            outcome = verdict_map[verdict]
            if outcome == "emitted":
                # Strong but filtered by a gate above that classify missed;
                # treat as suppressed only when explicit precedence applies.
                outcome = "suppressed_by_explicit"
        evaluations.append(
            EvaluationOut(
                attribute_type=row.attribute_type,
                attribute_value=row.attribute_value,
                weather_bucket=row.weather_bucket,
                activity_bucket=row.activity_bucket,
                outcome=outcome,
            )
        )
    evaluations.sort(
        key=lambda e: (e.attribute_type, e.attribute_value, e.weather_bucket, e.activity_bucket)
    )

    return InferenceResponse(
        contract_version=request.contract_version,
        request_id=request.request_id,
        batch_id=request.batch_id,
        base_revision=request.base_revision,
        evaluation_scope=request.evaluation_scope,
        evidence_cutoff=request.evidence_cutoff,
        user_ref=request.user_ref,
        taxonomy_version=taxonomy_version,
        inferred=[
            InferredBucketOut(
                attribute_type=item.attribute_type,
                attribute_value=item.attribute_value,
                weather_bucket=item.weather_bucket,
                activity_bucket=item.activity_bucket,
                direction=item.direction,
                positive_count=_count(aggregated, item, positive=True),
                negative_count=_count(aggregated, item, positive=False),
                consecutive_negative_count=item.consecutive_negative,
                positive_ratio=item.positive_ratio,
                negative_ratio=item.negative_ratio,
                total_evidence=item.total_evidence,
            )
            for item in inferred
        ],
        evaluations=evaluations,
    )


def _count(
    aggregated: dict[ContextKey, EvidenceCounts], item: InferredPreference, *, positive: bool
) -> int:
    counts = aggregated[
        (item.attribute_type, item.attribute_value, item.weather_bucket, item.activity_bucket)
    ]
    return counts.positive if positive else counts.negative
