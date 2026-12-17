"""Rule-Based V2 candidate ranking engine (Stage 4 v1 heuristic; Stage 7 scoring).

Transparent deterministic scoring over taxonomy-resolved material features,
computed as explicit contributions so every reason code traces to an applied
term of the final score:

- Hard constraint: a candidate matching an avoided term (canonical or base
  fiber) is excluded from the ranking entirely; no score can outrank it.
- Soft preferences: preferred-material match boosts the score. The boost is
  scaled by contact weight (Stage 7, when any row carries
  ``contact_likelihood``; weights mirror the Laravel production config
  ``contact_weights``) and by relative composition share (Stage 7, when every
  row carries ``percentage`` and the rows sum to at most 100). Absent or
  incomplete data falls back to the legacy full boost; an over-100 composition
  is ignored with reason ``composition_invalid_ignored``.
- Contextual inferred buckets (Stage 7, library-level only): optional
  ``InferredPreference`` inputs add a smaller soft adjustment (+/-0.10). They
  never override explicit preferences: a negative bucket on an explicitly
  preferred term is ignored, a positive bucket on an explicitly avoided term
  is ignored, and avoided candidates stay excluded regardless. Buckets apply
  only when their weather bucket is ``any`` or equals ``context_weather``, and
  only when their activity bucket is ``any`` (the rank contract carries no
  activity context). The HTTP route passes neither input, so production
  behavior is unchanged.
- Unknown data never counts as a match: fully unknown materials are
  penalized, missing materials stay neutral, partial unknowns are flagged.

Ordering is score descending, then ``product_id`` ascending. Weights are the
documented v1 heuristic below; no effectiveness metric is claimed for them
(no human relevance labels exist yet -- see docs/architecture.md).
"""

from __future__ import annotations

from collections.abc import Sequence
from dataclasses import dataclass

from skinfit_ai.features.material_features import (
    ResolvedMaterial,
    candidate_material_features,
    preference_features,
    resolved_terms_for_values,
)
from skinfit_ai.ranking.preference_inference import InferredPreference
from skinfit_ai.schemas.rank import RankedCandidate, RankRequest, RankResponse

BASE_SCORE = 0.5
PREFERRED_BOOST = 0.30
UNKNOWN_PENALTY = 0.20
INFERRED_ADJUSTMENT = 0.10

# Mirrors Laravel config/skinfit.php "contact_weights" (Stage 7 audit).
CONTACT_WEIGHTS: dict[str, float] = {
    "likely_direct": 1.0,
    "possible_direct": 0.75,
    "unknown": 0.5,
    "unlikely_direct": 0.25,
}

_COMPOSITION_EPSILON = 1e-9


@dataclass(frozen=True, slots=True)
class ScoreBreakdown:
    """Explicit score contributions for one candidate; reasons trace to these."""

    base: float
    preferred_contribution: float
    inferred_contribution: float
    unknown_penalty: float
    reason_codes: tuple[str, ...]

    @property
    def total(self) -> float:
        raw = self.base + self.preferred_contribution + self.inferred_contribution
        raw -= self.unknown_penalty
        return round(min(1.0, max(0.0, raw)), 10)


class RuleBasedV2RankingService:
    """Deterministic rule-based ranker over inline candidate materials."""

    def rank(
        self,
        request: RankRequest,
        *,
        request_id: str,
        taxonomy_version: str,
        inferred: Sequence[InferredPreference] | None = None,
        context_weather: str | None = None,
    ) -> RankResponse:
        preferences = preference_features(request.preferences)
        inferred_terms = self._resolved_inferred_terms(inferred)
        scored: list[tuple[str, float, tuple[str, ...]]] = []
        for candidate in request.inline_candidates:
            features = candidate_material_features(candidate)
            if preferences.avoided_terms and features.terms & preferences.avoided_terms:
                continue
            breakdown = self._score_candidate(
                features_terms=features.terms,
                materials=features.materials,
                preferred_terms=preferences.preferred_terms,
                avoided_terms=preferences.avoided_terms,
                inferred_terms=inferred_terms,
                context_weather=context_weather,
                has_missing=features.has_missing_materials,
                known_count=features.known_count,
                unknown_count=features.unknown_count,
            )
            scored.append((candidate.product_id, breakdown.total, breakdown.reason_codes))
        scored.sort(key=lambda item: (-item[1], item[0]))
        return RankResponse(
            request_id=request_id,
            algorithm="rule-based-v2",
            algorithm_version="1.0.0",
            taxonomy_version=taxonomy_version,
            ranked=[
                RankedCandidate(
                    product_id=product_id,
                    score=score,
                    rank=index + 1,
                    reason_codes=list(reasons),
                )
                for index, (product_id, score, reasons) in enumerate(scored)
            ],
        )

    @staticmethod
    def _resolved_inferred_terms(
        inferred: Sequence[InferredPreference] | None,
    ) -> tuple[tuple[InferredPreference, frozenset[str]], ...]:
        if not inferred:
            return ()
        resolved: list[tuple[InferredPreference, frozenset[str]]] = []
        for bucket in inferred:
            terms = resolved_terms_for_values([bucket.attribute_value])
            if terms:
                resolved.append((bucket, terms))
        return tuple(resolved)

    @staticmethod
    def _score_candidate(
        *,
        features_terms: frozenset[str],
        materials: tuple[ResolvedMaterial, ...],
        preferred_terms: frozenset[str],
        avoided_terms: frozenset[str],
        inferred_terms: tuple[tuple[InferredPreference, frozenset[str]], ...],
        context_weather: str | None,
        has_missing: bool,
        known_count: int,
        unknown_count: int,
    ) -> ScoreBreakdown:
        reasons: list[str] = []
        preferred_contribution = 0.0
        matching_rows = [row for row in materials if row.terms and row.terms & preferred_terms]
        if preferred_terms and matching_rows:
            contact_factor = 1.0
            if any(row.contact_likelihood is not None for row in materials):
                contact_factor = max(
                    CONTACT_WEIGHTS.get(row.contact_likelihood or "unknown", 0.5)
                    for row in matching_rows
                )
                reasons.append("contact_weighted_match")
            composition_factor, composition_reason = _composition_factor(
                materials=list(materials),
                matching_rows=matching_rows,
            )
            if composition_reason is not None:
                reasons.append(composition_reason)
            preferred_contribution = PREFERRED_BOOST * contact_factor * composition_factor
            reasons.append("preferred_material_match")

        inferred_contribution = 0.0
        positive_applied = False
        negative_applied = False
        for bucket, terms in inferred_terms:
            if bucket.activity_bucket != "any":
                continue
            if bucket.weather_bucket != "any" and bucket.weather_bucket != context_weather:
                continue
            if not (features_terms & terms):
                continue
            if bucket.direction == "positive":
                if positive_applied or (terms & avoided_terms):
                    continue
                inferred_contribution += INFERRED_ADJUSTMENT
                positive_applied = True
                reasons.append("inferred_preference_match")
            else:
                if negative_applied or (terms & preferred_terms):
                    continue
                inferred_contribution -= INFERRED_ADJUSTMENT
                negative_applied = True
                reasons.append("inferred_preference_avoid")

        unknown_penalty = 0.0
        if has_missing:
            reasons.append("missing_material_data")
        elif known_count == 0:
            unknown_penalty = UNKNOWN_PENALTY
            reasons.append("material_unknown")
        elif unknown_count > 0:
            reasons.append("partial_material_unknown")

        return ScoreBreakdown(
            base=BASE_SCORE,
            preferred_contribution=preferred_contribution,
            inferred_contribution=inferred_contribution,
            unknown_penalty=unknown_penalty,
            reason_codes=tuple(reasons),
        )


def _composition_factor(
    *, materials: list[ResolvedMaterial], matching_rows: list[ResolvedMaterial]
) -> tuple[float, str | None]:
    """Relative composition share factor for the preferred boost.

    Applies only when every row carries a percentage. Rows summing over 100
    are invalid source data: factor falls back to 1.0 with an explicit reason.
    Duplicate rows are taken as supplied (no dedupe), matching source semantics.
    """
    if not materials or any(row.percentage is None for row in materials):
        return 1.0, None
    percentages = [row.percentage for row in materials if row.percentage is not None]
    total = sum(percentages)
    if total > 100.0 + _COMPOSITION_EPSILON:
        return 1.0, "composition_invalid_ignored"
    if total <= 0.0:
        return 1.0, None
    matched = sum(row.percentage or 0.0 for row in matching_rows)
    factor = matched / total
    if factor < 1.0:
        return factor, "composition_weighted_match"
    return 1.0, None
