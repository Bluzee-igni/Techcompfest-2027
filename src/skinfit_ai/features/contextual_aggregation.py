"""Contextual interaction aggregation (Stage 4 library, not wired to HTTP).

Aggregates interaction records by ``attribute x context`` so the same material
can carry different evidence in hot vs cold weather. Pure and deterministic:
duplicate ``event_id`` values count once (defense-in-depth behind Laravel
idempotency), distinct events always count separately. Thresholds for weather
buckets are PROPOSED calibration starting points, passed explicitly.
"""

from __future__ import annotations

import math
from dataclasses import dataclass, field
from datetime import datetime

ContextKey = tuple[
    str, str, str, str
]  # (attribute_type, attribute_value, weather_bucket, activity_bucket)

PROPOSED_HOT_CELSIUS = 28.0
PROPOSED_COLD_CELSIUS = 12.0


@dataclass(frozen=True, slots=True)
class InteractionRecord:
    """One already-validated interaction evidence unit (Laravel-owned raw data)."""

    event_id: str
    attribute_type: str
    attribute_value: str
    polarity: int  # +1 positive evidence, -1 negative evidence
    occurred_at: datetime
    owner_key: str
    weather_bucket: str = "unknown"
    activity_bucket: str = "any"
    session_id: str | None = None
    product_id: str | None = None

    def __post_init__(self) -> None:
        if type(self.polarity) is not int or self.polarity not in (1, -1):
            raise ValueError("polarity must be int +1 or -1 (bool rejected)")
        if self.occurred_at.tzinfo is None or self.occurred_at.utcoffset() is None:
            raise ValueError("occurred_at must be timezone-aware")
        if not self.event_id.strip():
            raise ValueError("event_id must not be blank")
        if not self.owner_key.strip():
            raise ValueError(
                "owner_key must not be blank: aggregation is owner-scoped; "
                "pass a local non-identity scope label per user"
            )


@dataclass(frozen=True, slots=True)
class EvidenceCounts:
    """Aggregated evidence for one context key. Streak is a subset of negatives."""

    positive: int = 0
    negative: int = 0
    consecutive_negative: int = 0
    last_interacted_at: datetime | None = None
    distinct_products: frozenset[str] = field(default_factory=frozenset)

    @property
    def total(self) -> int:
        return self.positive + self.negative


def weather_bucket(
    temperature_c: float | None,
    *,
    hot_at: float = PROPOSED_HOT_CELSIUS,
    cold_at: float = PROPOSED_COLD_CELSIUS,
) -> str:
    """Derive a weather context bucket; missing/non-finite/non-numeric stays ``unknown``.

    Unknown is never silently mapped to a temperature band: NaN, infinities,
    booleans, and numeric strings are rejected to ``unknown`` at this boundary
    (Laravel's numeric validation is a separate, earlier boundary).
    """
    if isinstance(temperature_c, bool) or not isinstance(temperature_c, (int, float)):
        return "unknown"
    value = float(temperature_c)
    if not math.isfinite(value):
        return "unknown"
    if value >= hot_at:
        return "hot"
    if value <= cold_at:
        return "cold"
    return "mild"


def _dedupe(records: list[InteractionRecord]) -> list[InteractionRecord]:
    # Identity is composite (owner_key, event_id): the same event_id from two
    # different owners is two distinct logical actions. Callers aggregating a
    # single user may leave owner_key empty; multi-user inputs must set it.
    seen: set[tuple[str, str]] = set()
    unique: list[InteractionRecord] = []
    for record in records:
        identity = (record.owner_key, record.event_id)
        if identity in seen:
            continue
        seen.add(identity)
        unique.append(record)
    return unique


def aggregate_contextual(
    records: list[InteractionRecord],
    *,
    session_collapse: bool = False,
    as_of: datetime | None = None,
) -> dict[ContextKey, EvidenceCounts]:
    """Aggregate records per (attribute, value, weather, activity) context key.

    Duplicate ``event_id`` retries count once. With ``session_collapse``,
    repeated same-polarity actions on the same product inside one session
    count once (analysis lens only; default counts distinct events raw).
    """
    if as_of is not None and (as_of.tzinfo is None or as_of.utcoffset() is None):
        raise ValueError("as_of must be timezone-aware")
    unique = _dedupe(records)
    if as_of is not None:
        unique = [r for r in unique if r.occurred_at <= as_of]
    if session_collapse:
        seen_groups: set[tuple[str, str | None, str | None, int, ContextKey]] = set()
        collapsed: list[InteractionRecord] = []
        for record in sorted(unique, key=lambda r: (r.occurred_at, r.event_id)):
            collapse_key = (
                record.owner_key,
                record.session_id,
                record.product_id,
                record.polarity,
                (
                    record.attribute_type,
                    record.attribute_value,
                    record.weather_bucket,
                    record.activity_bucket,
                ),
            )
            if record.session_id is not None and collapse_key in seen_groups:
                continue
            seen_groups.add(collapse_key)
            collapsed.append(record)
        unique = collapsed

    by_key: dict[ContextKey, list[InteractionRecord]] = {}
    for record in unique:
        key: ContextKey = (
            record.attribute_type,
            record.attribute_value,
            record.weather_bucket,
            record.activity_bucket,
        )
        by_key.setdefault(key, []).append(record)

    aggregated: dict[ContextKey, EvidenceCounts] = {}
    for key, group in by_key.items():
        ordered = sorted(group, key=lambda r: (r.occurred_at, r.event_id))
        positive = sum(1 for r in ordered if r.polarity == 1)
        negative = len(ordered) - positive
        streak = 0
        for record in reversed(ordered):
            if record.polarity != -1:
                break
            streak += 1
        aggregated[key] = EvidenceCounts(
            positive=positive,
            negative=negative,
            consecutive_negative=streak,
            last_interacted_at=max(r.occurred_at for r in ordered),
            distinct_products=frozenset(r.product_id for r in ordered if r.product_id is not None),
        )
    return aggregated


def rollup_general(
    aggregated: dict[ContextKey, EvidenceCounts],
) -> dict[ContextKey, EvidenceCounts]:
    """Collapse context buckets into a general (``any``/``any``) rollup per attribute.

    Streak in the rollup is the maximum bucket streak (approximation: true
    cross-bucket streak needs record-level order; inference does not gate on
    streak, it is reported only).
    """
    merged: dict[tuple[str, str], list[EvidenceCounts]] = {}
    for (attr_type, attr_value, _, _), counts in aggregated.items():
        merged.setdefault((attr_type, attr_value), []).append(counts)
    rolled: dict[ContextKey, EvidenceCounts] = {}
    for (attr_type, attr_value), groups in merged.items():
        last_times = [g.last_interacted_at for g in groups if g.last_interacted_at is not None]
        rolled[(attr_type, attr_value, "any", "any")] = EvidenceCounts(
            positive=sum(g.positive for g in groups),
            negative=sum(g.negative for g in groups),
            consecutive_negative=max((g.consecutive_negative for g in groups), default=0),
            last_interacted_at=max(last_times) if last_times else None,
            distinct_products=frozenset().union(*(g.distinct_products for g in groups))
            if groups
            else frozenset(),
        )
    return rolled
