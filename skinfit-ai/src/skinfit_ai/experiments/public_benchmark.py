"""Public-benchmark staging for Amazon Fashion 2018 (Stage 8).

Separate from the production evidence-export contract (`evidence-export-1`):
public rows are staged under the `public-benchmark-1` mapping with Amazon-namespaced
identifiers, original ratings preserved (never reinterpreted as skin-comfort labels),
and exact-duplicate / invalid rows counted explicitly. Nothing here reads or writes
the SkinFit catalog namespaces (ASOS/WFC).
"""

from __future__ import annotations

import csv
import hashlib
from collections import Counter
from dataclasses import dataclass
from pathlib import Path

PUBLIC_NAMESPACE = "amazon2018"
EXPECTED_RATINGS_SHA256 = "c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825"
EXPECTED_RATINGS_BYTES = 36_881_609
RATINGS_SOURCE_URL = (
    "https://mcauleylab.ucsd.edu/public_datasets/data/amazon_v2/"
    "categoryFilesSmall/AMAZON_FASHION.csv"
)


@dataclass(frozen=True, slots=True)
class StagedInteraction:
    """One staged public-benchmark interaction with namespaced identifiers."""

    user_id: str
    item_id: str
    rating_original: float
    timestamp_epoch_seconds: int


@dataclass(frozen=True, slots=True)
class StagingResult:
    """Subset records plus the full audit summary of the staging run."""

    records: tuple[StagedInteraction, ...]
    summary: dict[str, object]


@dataclass(frozen=True, slots=True)
class PublicSplit:
    train: tuple[StagedInteraction, ...]
    valid: tuple[StagedInteraction, ...]
    test: tuple[StagedInteraction, ...]
    t1: int
    t2: int
    stats: dict[str, object]


def verify_sha256(path: Path, expected: str) -> bool:
    """Stream-hash `path` and compare to the expected lowercase hex digest."""
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1 << 20), b""):
            digest.update(chunk)
    return digest.hexdigest() == expected.lower()


def stage_ratings_csv(
    raw_path: Path,
    *,
    min_user_ratings: int = 5,
    min_item_ratings: int = 2,
    expected_sha256: str | None = None,
) -> StagingResult:
    """Audit, dedupe, and subset the Amazon Fashion ratings CSV deterministically.

    The source CSV has no header; columns are (user_id, item_id, rating, timestamp).
    Rows with missing fields, a rating outside [1, 5], or a non-integer timestamp are
    quarantined and counted — never imputed. Exact duplicates (all four fields) are
    counted and dropped once. The subset filter is one-pass after dedupe.
    """
    if expected_sha256 is not None and not verify_sha256(raw_path, expected_sha256):
        raise ValueError(f"sha256 mismatch for {raw_path}: refusing to ingest unverified file")

    raw_rows = 0
    exact_duplicates = 0
    quarantined = 0
    seen: set[tuple[str, str, str, str]] = set()
    deduped: list[tuple[str, str, float, int]] = []
    rating_distribution: Counter[str] = Counter()
    timestamps: list[int] = []

    with raw_path.open(newline="", encoding="utf-8") as handle:
        for row in csv.reader(handle):
            raw_rows += 1
            if len(row) != 4:
                quarantined += 1
                continue
            user_id, item_id, rating_text, ts_text = (field.strip() for field in row)
            if not user_id or not item_id or not rating_text or not ts_text:
                quarantined += 1
                continue
            try:
                rating = float(rating_text)
                timestamp = int(float(ts_text))
            except ValueError:
                quarantined += 1
                continue
            if not (1.0 <= rating <= 5.0):
                quarantined += 1
                continue
            key = (user_id, item_id, rating_text, ts_text)
            if key in seen:
                exact_duplicates += 1
                continue
            seen.add(key)
            deduped.append((user_id, item_id, rating, timestamp))
            if rating_text.endswith(".0"):
                rating_distribution[rating_text[:-2]] += 1
            else:
                rating_distribution[rating_text] += 1
            timestamps.append(timestamp)

    user_counts: Counter[str] = Counter(r[0] for r in deduped)
    item_counts: Counter[str] = Counter(r[1] for r in deduped)
    subset = [
        r
        for r in deduped
        if user_counts[r[0]] >= min_user_ratings and item_counts[r[1]] >= min_item_ratings
    ]
    subset.sort(key=lambda r: (r[3], r[0], r[1]))
    records = tuple(
        StagedInteraction(
            user_id=f"{PUBLIC_NAMESPACE}:user:{user_id}",
            item_id=f"{PUBLIC_NAMESPACE}:item:{item_id}",
            rating_original=rating,
            timestamp_epoch_seconds=timestamp,
        )
        for user_id, item_id, rating, timestamp in subset
    )
    summary: dict[str, object] = {
        "contract": "public-benchmark-1",
        "source_url": RATINGS_SOURCE_URL,
        "raw_rows": raw_rows,
        "exact_duplicates": exact_duplicates,
        "quarantined_rows": quarantined,
        "deduped_rows": len(deduped),
        "unique_users_raw": len({r[0] for r in deduped}),
        "unique_items_raw": len({r[1] for r in deduped}),
        "rating_distribution_deduped": dict(sorted(rating_distribution.items())),
        "timestamp_min": min(timestamps) if timestamps else None,
        "timestamp_max": max(timestamps) if timestamps else None,
        "min_user_ratings": min_user_ratings,
        "min_item_ratings": min_item_ratings,
        "subset_rows": len(records),
        "subset_users": len({r.user_id for r in records}),
        "subset_items": len({r.item_id for r in records}),
    }
    return StagingResult(records=records, summary=summary)


def temporal_split_public(
    records: list[StagedInteraction] | tuple[StagedInteraction, ...],
    *,
    train_fraction: float = 0.7,
    valid_fraction: float = 0.85,
) -> PublicSplit:
    """Temporal split by distinct-timestamp quantiles (same semantics as interactions.py)."""
    if not records:
        raise ValueError("temporal_split_public requires at least one record")
    stamps = sorted({r.timestamp_epoch_seconds for r in records})
    if len(stamps) < 3:
        raise ValueError("at least 3 distinct timestamps are required for quantile cutoffs")
    if not (0.0 < train_fraction < valid_fraction < 1.0):
        raise ValueError("fractions must satisfy 0 < train < valid < 1")
    n = len(stamps)
    t1 = stamps[min(n - 2, max(1, int(train_fraction * n)))]
    t2 = stamps[min(n - 1, max(1, int(valid_fraction * n)))]
    if not t1 < t2:
        # Degenerate distinct-timestamp distribution: fall back to adjacent distinct stamps.
        idx1 = stamps.index(t1)
        t2 = stamps[min(n - 1, idx1 + 1)]
    ordered = sorted(records, key=lambda r: (r.timestamp_epoch_seconds, r.user_id, r.item_id))
    train = tuple(r for r in ordered if r.timestamp_epoch_seconds < t1)
    valid = tuple(r for r in ordered if t1 <= r.timestamp_epoch_seconds < t2)
    test = tuple(r for r in ordered if r.timestamp_epoch_seconds >= t2)
    train_users = {r.user_id for r in train}
    train_items = {r.item_id for r in train}
    later = valid + test
    stats: dict[str, object] = {
        "t1_epoch": t1,
        "t2_epoch": t2,
        "train_rows": len(train),
        "valid_rows": len(valid),
        "test_rows": len(test),
        "train_users": len(train_users),
        "train_items": len(train_items),
        "cold_users_after_train": len({r.user_id for r in later} - train_users),
        "cold_items_after_train": len({r.item_id for r in later} - train_items),
    }
    return PublicSplit(train=train, valid=valid, test=test, t1=t1, t2=t2, stats=stats)


def write_subset_csv(records: tuple[StagedInteraction, ...], path: Path) -> None:
    """Write staged subset deterministically (sorted by timestamp, user, item)."""
    path.parent.mkdir(parents=True, exist_ok=True)
    ordered = sorted(records, key=lambda r: (r.timestamp_epoch_seconds, r.user_id, r.item_id))
    with path.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.writer(handle)
        writer.writerow(["user_id", "item_id", "rating_original", "timestamp_epoch_seconds"])
        for r in ordered:
            writer.writerow(
                [r.user_id, r.item_id, f"{r.rating_original:.1f}", r.timestamp_epoch_seconds]
            )


def read_staged_csv(path: Path) -> tuple[StagedInteraction, ...]:
    records: list[StagedInteraction] = []
    with path.open(newline="", encoding="utf-8") as handle:
        for row in csv.DictReader(handle):
            records.append(
                StagedInteraction(
                    user_id=row["user_id"],
                    item_id=row["item_id"],
                    rating_original=float(row["rating_original"]),
                    timestamp_epoch_seconds=int(row["timestamp_epoch_seconds"]),
                )
            )
    return tuple(records)


def validate_staged_records(
    records: list[StagedInteraction] | tuple[StagedInteraction, ...],
) -> None:
    """Fail-closed schema validation for staged public-benchmark records (Stage 8.12)."""
    if not records:
        raise ValueError("staged records must be non-empty")
    seen: set[tuple[str, str, float, int]] = set()
    for record in records:
        if not record.user_id.startswith(f"{PUBLIC_NAMESPACE}:user:"):
            raise ValueError(f"user_id outside amazon2018 namespace: {record.user_id!r}")
        if not record.item_id.startswith(f"{PUBLIC_NAMESPACE}:item:"):
            raise ValueError(f"item_id outside amazon2018 namespace: {record.item_id!r}")
        if not (1.0 <= record.rating_original <= 5.0):
            raise ValueError(f"rating_original out of [1,5]: {record.rating_original}")
        if record.timestamp_epoch_seconds <= 0:
            raise ValueError(
                f"timestamp_epoch_seconds must be positive: {record.timestamp_epoch_seconds}"
            )
        key = (
            record.user_id,
            record.item_id,
            record.rating_original,
            record.timestamp_epoch_seconds,
        )
        if key in seen:
            raise ValueError(f"duplicate staged record: {key}")
        seen.add(key)


def to_recbole_rows(
    records: list[StagedInteraction] | tuple[StagedInteraction, ...],
) -> list[dict[str, object]]:
    """RecBole atomic rows: token user/item, float rating, float epoch timestamp."""
    return [
        {
            "user_id": r.user_id,
            "item_id": r.item_id,
            "rating": float(r.rating_original),
            "timestamp": float(r.timestamp_epoch_seconds),
        }
        for r in records
    ]


def render_recbole_inter(records: list[StagedInteraction] | tuple[StagedInteraction, ...]) -> str:
    lines = ["user_id:token\titem_id:token\trating:float\ttimestamp:float"]
    for row in to_recbole_rows(records):
        lines.append(f"{row['user_id']}\t{row['item_id']}\t{row['rating']}\t{row['timestamp']}")
    return "\n".join(lines) + "\n"


def to_lenskit_rows(
    records: list[StagedInteraction] | tuple[StagedInteraction, ...],
) -> list[dict[str, object]]:
    """LensKit current-style rows: user_id/item_id/rating/timestamp (2025+ data model)."""
    return [
        {
            "user_id": r.user_id,
            "item_id": r.item_id,
            "rating": float(r.rating_original),
            "timestamp": int(r.timestamp_epoch_seconds),
        }
        for r in records
    ]
