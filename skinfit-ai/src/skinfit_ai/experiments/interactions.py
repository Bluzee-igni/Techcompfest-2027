"""Interaction schema, validation, and temporal splitting for experiments.

Design rules (Stage 4 foundation):
- Absence of an interaction is never a negative label.
- Unknown interaction types are ``unknown`` — never assumed positive/negative.
- Deduplication identity is ``(user_id, event_id)`` when an event_id exists;
  records without event_id are never deduplicated against each other.
- Temporal splits are by timestamp cutoffs: train < valid <= test boundaries
  are exclusive/inclusive exactly as documented in ``temporal_split``.
- Validation never imputes: missing/unknown values stay missing/unknown.
"""

from __future__ import annotations

import math
from collections.abc import Iterable
from dataclasses import dataclass
from datetime import datetime
from typing import Literal

Label = Literal["positive", "negative", "unknown"]

SCHEMA_VERSION = "evidence-export-1"

POSITIVE_TYPES = frozenset({"liked", "selected"})
NEGATIVE_TYPES = frozenset({"disliked", "rejected"})

# Singular contract spellings (Stage 4.4.2 approved table) map onto the
# canonical past-tense forms used by Laravel interaction records. Matching is
# case/whitespace-insensitive; anything unmapped stays "unknown" — never
# inferred as positive or negative.
TYPE_ALIASES = {
    "like": "liked",
    "select": "selected",
    "dislike": "disliked",
    "reject": "rejected",
}


@dataclass(frozen=True, slots=True)
class InteractionRecord:
    """One user-item interaction. ``user_id`` is an opaque local scope label.

    Never populate ``user_id`` with real-account identifiers for new data
    pipelines without a privacy review; experiments consume Laravel-side
    aggregates or properly anonymized extracts only.
    """

    user_id: str
    item_id: str
    interaction_type: str
    timestamp: datetime
    event_id: str | None = None
    rating: float | None = None
    session_id: str | None = None

    def __post_init__(self) -> None:
        if not self.user_id.strip():
            raise ValueError("user_id must not be blank")
        if not self.item_id.strip():
            raise ValueError("item_id must not be blank")
        if len(self.item_id) > 255:
            raise ValueError("item_id exceeds the 255-character catalog bound")
        if not self.interaction_type.strip():
            raise ValueError("interaction_type must not be blank")
        if self.timestamp.tzinfo is None or self.timestamp.utcoffset() is None:
            raise ValueError("timestamp must be timezone-aware")
        if self.rating is not None and (
            isinstance(self.rating, bool) or not math.isfinite(float(self.rating))
        ):
            raise ValueError("rating must be a finite number when present")

    @property
    def label(self) -> Label:
        key = self.interaction_type.strip().lower()
        key = TYPE_ALIASES.get(key, key)
        if key in POSITIVE_TYPES:
            return "positive"
        if key in NEGATIVE_TYPES:
            return "negative"
        return "unknown"


@dataclass(frozen=True, slots=True)
class ValidationReport:
    """Counts from validation/deduplication; nothing is silently dropped."""

    total: int
    distinct_events: int
    duplicate_events: int
    without_event_id: int
    unknown_label: int
    positive_label: int
    negative_label: int
    unknown_item_refs: tuple[str, ...]


@dataclass(frozen=True, slots=True)
class TemporalSplit:
    train: tuple[InteractionRecord, ...]
    valid: tuple[InteractionRecord, ...]
    test: tuple[InteractionRecord, ...]


def dedupe_interactions(records: Iterable[InteractionRecord]) -> list[InteractionRecord]:
    """Remove exact re-deliveries of the same logical event, preserving order.

    Identity is ``(user_id, event_id)``; records without ``event_id`` are
    always kept (they cannot be proven duplicates).
    """
    seen: set[tuple[str, str]] = set()
    unique: list[InteractionRecord] = []
    for record in records:
        if record.event_id is not None:
            identity = (record.user_id, record.event_id)
            if identity in seen:
                continue
            seen.add(identity)
        unique.append(record)
    return unique


def records_from_extraction(payload: dict[str, object]) -> list[InteractionRecord]:
    """Parse a Laravel extraction document into validated InteractionRecords.

    Expects the extractor shape ``{"metadata": {...}, "records": [...]}`` with
    pseudonymous user/event ids. Rating is carried through only when numeric
    (adapters ignore it — binary labels are derived from interaction_type).
    """
    raw_records = payload.get("records")
    if not isinstance(raw_records, list):
        raise ValueError("extraction payload must contain a records list")
    records: list[InteractionRecord] = []
    for raw in raw_records:
        if not isinstance(raw, dict):
            raise ValueError("extraction record must be an object")
        rating_raw = raw.get("rating")
        rating = (
            float(rating_raw)
            if isinstance(rating_raw, (int, float)) and not isinstance(rating_raw, bool)
            else None
        )
        records.append(
            InteractionRecord(
                user_id=str(raw["user_id"]),
                item_id=str(raw["item_id"]),
                interaction_type=str(raw["interaction_type"]),
                timestamp=datetime.fromisoformat(str(raw["timestamp"])),
                event_id=str(raw["event_id"]) if raw.get("event_id") is not None else None,
                rating=rating,
            )
        )
    return records


def validate_interactions(
    records: Iterable[InteractionRecord],
    *,
    catalog_item_ids: set[str] | None = None,
) -> ValidationReport:
    """Validate records against each other (and optionally the catalog).

    Never imputes or repairs: unknown item references, duplicate deliveries,
    and unknown labels are reported, not silently fixed or dropped.
    """
    rows = list(records)
    distinct = dedupe_interactions(rows)
    unknown_refs: tuple[str, ...] = ()
    if catalog_item_ids is not None:
        unknown_refs = tuple(
            sorted({r.item_id for r in distinct if r.item_id not in catalog_item_ids})
        )
    return ValidationReport(
        total=len(rows),
        distinct_events=len(distinct),
        duplicate_events=len(rows) - len(distinct),
        without_event_id=sum(1 for r in rows if r.event_id is None),
        unknown_label=sum(1 for r in distinct if r.label == "unknown"),
        positive_label=sum(1 for r in distinct if r.label == "positive"),
        negative_label=sum(1 for r in distinct if r.label == "negative"),
        unknown_item_refs=unknown_refs,
    )


def temporal_split(
    records: Iterable[InteractionRecord],
    *,
    train_end: datetime,
    valid_end: datetime,
) -> TemporalSplit:
    """Split by timestamp: train `< train_end`, valid `[train_end, valid_end)`, test `>= valid_end`.

    Leakage rule: no record at or after a boundary can enter the earlier
    split. Output order is deterministic: ``(timestamp, user_id, event_id or "")``.
    """
    if train_end.tzinfo is None or train_end.utcoffset() is None:
        raise ValueError("train_end must be timezone-aware")
    if valid_end.tzinfo is None or valid_end.utcoffset() is None:
        raise ValueError("valid_end must be timezone-aware")
    if not train_end < valid_end:
        raise ValueError("train_end must be before valid_end")

    ordered = sorted(
        dedupe_interactions(records),
        key=lambda r: (r.timestamp, r.user_id, r.event_id or ""),
    )
    return TemporalSplit(
        train=tuple(r for r in ordered if r.timestamp < train_end),
        valid=tuple(r for r in ordered if train_end <= r.timestamp < valid_end),
        test=tuple(r for r in ordered if r.timestamp >= valid_end),
    )


def quantile_cutoffs(
    records: Iterable[InteractionRecord],
    *,
    train_fraction: float = 0.7,
    valid_fraction: float = 0.85,
) -> tuple[datetime, datetime]:
    """Timestamp cutoffs at the given quantiles of sorted distinct timestamps.

    ``train_end`` is the first timestamp at/after the train quantile, so the
    boundary event itself belongs to validation (no leakage by construction).
    """
    stamps = sorted({r.timestamp for r in records})
    if len(stamps) < 3:
        raise ValueError("at least 3 distinct timestamps are required for quantile cutoffs")
    if not (0.0 < train_fraction < valid_fraction < 1.0):
        raise ValueError("fractions must satisfy 0 < train < valid < 1")
    train_idx = min(len(stamps) - 2, max(1, int(train_fraction * len(stamps))))
    valid_idx = min(len(stamps) - 1, max(train_idx + 1, int(valid_fraction * len(stamps))))
    return stamps[train_idx], stamps[valid_idx]
