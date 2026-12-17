"""Snapshot reconciliation simulator (pure, no storage, no HTTP).

Semantics frozen by the Stage 4.4.1 design: a successful batch is applied
atomically against an explicit base revision; failed/invalid/stale batches
change nothing; buckets absent from a successful batch are never deleted —
they transition only by the explicit reasons in ``reconcile`` (stale by
evidence age, suppressed by explicit preference, superseded by algorithm
change). Insufficient evidence is not a stored status: it simply does not
produce a bucket, leaving any existing snapshot untouched.
"""

from __future__ import annotations

from collections.abc import Mapping
from dataclasses import dataclass
from datetime import datetime, timedelta
from typing import Literal

BucketKey = tuple[str, str, str, str]  # (attribute_type, attribute_value, weather, activity)

Status = Literal["valid", "stale", "suppressed_by_explicit", "superseded"]
BatchOutcome = Literal["success", "empty_success", "failed", "invalid"]


@dataclass(frozen=True, slots=True)
class BatchBucket:
    attribute_type: str
    attribute_value: str
    weather_bucket: str
    activity_bucket: str
    direction: Literal["positive", "negative"]
    positive_count: int
    negative_count: int
    consecutive_negative_count: int
    last_evidence_at: datetime


@dataclass(frozen=True, slots=True)
class SnapshotBucket:
    attribute_type: str
    attribute_value: str
    weather_bucket: str
    activity_bucket: str
    direction: Literal["positive", "negative"]
    status: Status
    positive_count: int
    negative_count: int
    consecutive_negative_count: int
    last_evidence_at: datetime
    algorithm_version: str
    taxonomy_version: str
    batch_id: str
    status_since: datetime

    @property
    def key(self) -> BucketKey:
        return (
            self.attribute_type,
            self.attribute_value,
            self.weather_bucket,
            self.activity_bucket,
        )


@dataclass(frozen=True, slots=True)
class InferenceBatch:
    batch_id: str
    base_revision: int
    algorithm_version: str
    taxonomy_version: str
    outcome: BatchOutcome
    buckets: tuple[BatchBucket | Mapping[str, object], ...] = ()
    evidence: Mapping[BucketKey, object] | None = None
    explicit_preferred: frozenset[str] = frozenset()
    explicit_avoided: frozenset[str] = frozenset()
    # Explicit evaluation scope (Stage 4.4.2): full_profile evaluates every
    # key; partial evaluates only scoped_keys. Batch identity/concurrency do
    # not depend on scope.
    evaluation_scope: Literal["full_profile", "partial"] = "full_profile"
    scoped_keys: frozenset[BucketKey] = frozenset()


@dataclass(frozen=True, slots=True)
class RevisionMeta:
    """Append-only applied-batch record (retained independently of snapshots)."""

    revision: int
    batch_id: str
    algorithm_version: str
    applied_at: datetime


@dataclass(frozen=True, slots=True)
class SnapshotState:
    buckets: dict[BucketKey, SnapshotBucket]
    revision: int = 0
    last_batch_id: str | None = None
    algorithm_version: str = "preference-inference-1"
    taxonomy_version: str = "1.0.0"
    revisions: tuple[RevisionMeta, ...] = ()


@dataclass(frozen=True, slots=True)
class ReconcileResult:
    state: SnapshotState
    applied: bool
    reason: str


def _as_bucket(raw: object) -> BatchBucket:
    if isinstance(raw, BatchBucket):
        return raw
    if isinstance(raw, Mapping):
        direction = raw["direction"]
        if direction not in ("positive", "negative"):
            raise ValueError(f"unsupported bucket direction: {direction!r}")
        last = raw["last_evidence_at"]
        if not isinstance(last, datetime):
            raise ValueError("bucket last_evidence_at must be a datetime")
        return BatchBucket(
            attribute_type=str(raw["attribute_type"]),
            attribute_value=str(raw["attribute_value"]),
            weather_bucket=str(raw["weather_bucket"]),
            activity_bucket=str(raw.get("activity_bucket", "any")),
            direction=direction,
            positive_count=int(raw["positive_count"]),
            negative_count=int(raw["negative_count"]),
            consecutive_negative_count=int(raw["consecutive_negative_count"]),
            last_evidence_at=last,
        )
    raise TypeError(f"unsupported bucket payload: {type(raw)!r}")


def _evidence_last(info: object, now: datetime) -> datetime | None:
    if isinstance(info, Mapping):
        last = info.get("last_evidence_at")
        if isinstance(last, datetime):
            return last
        days = info.get("last_days_ago")
        if isinstance(days, int):
            return now - timedelta(days=days)
    return None


def _is_suppressed(
    *, attribute_type: str, attribute_value: str, direction: str, batch: InferenceBatch
) -> bool:
    if attribute_type != "material":
        return False
    if direction == "positive" and attribute_value in batch.explicit_avoided:
        return True
    return direction == "negative" and attribute_value in batch.explicit_preferred


def reconcile(
    state: SnapshotState,
    batch: InferenceBatch,
    *,
    now: datetime,
    recency_days: int = 90,
) -> ReconcileResult:
    """Apply one inference batch to a snapshot. Pure: inputs are not mutated.

    Rejection reasons (snapshot returned unchanged): ``failed``, ``invalid``,
    ``idempotent-retry``, ``stale-write``, ``taxonomy-mismatch``,
    ``duplicate-bucket-key``. Successful application bumps revision by one.
    """

    def unchanged(reason: str) -> ReconcileResult:
        return ReconcileResult(state=state, applied=False, reason=reason)

    if batch.outcome in ("failed", "invalid"):
        return unchanged(batch.outcome)
    if batch.batch_id == state.last_batch_id:
        return unchanged("idempotent-retry")
    if batch.base_revision != state.revision:
        return unchanged("stale-write")
    if batch.taxonomy_version != state.taxonomy_version:
        return unchanged("taxonomy-mismatch")

    if batch.evaluation_scope == "partial" and not batch.scoped_keys:
        return unchanged("invalid-partial-scope")
    if batch.evaluation_scope == "full_profile" and batch.scoped_keys:
        return unchanged("invalid-full-scope")

    def in_scope(key: BucketKey) -> bool:
        return batch.evaluation_scope == "full_profile" or key in batch.scoped_keys

    buckets = [_as_bucket(b) for b in batch.buckets]
    keys = [
        (b.attribute_type, b.attribute_value, b.weather_bucket, b.activity_bucket) for b in buckets
    ]
    if len(set(keys)) != len(keys):
        return unchanged("duplicate-bucket-key")
    if any(not in_scope(key) for key in keys):
        return unchanged("bucket-outside-scope")

    new_buckets: dict[BucketKey, SnapshotBucket] = dict(state.buckets)
    batch_keys = set(keys)
    for bucket in buckets:
        key: BucketKey = (
            bucket.attribute_type,
            bucket.attribute_value,
            bucket.weather_bucket,
            bucket.activity_bucket,
        )
        suppressed = _is_suppressed(
            attribute_type=bucket.attribute_type,
            attribute_value=bucket.attribute_value,
            direction=bucket.direction,
            batch=batch,
        )
        new_buckets[key] = SnapshotBucket(
            attribute_type=bucket.attribute_type,
            attribute_value=bucket.attribute_value,
            weather_bucket=bucket.weather_bucket,
            activity_bucket=bucket.activity_bucket,
            direction=bucket.direction,
            status="suppressed_by_explicit" if suppressed else "valid",
            positive_count=bucket.positive_count,
            negative_count=bucket.negative_count,
            consecutive_negative_count=bucket.consecutive_negative_count,
            last_evidence_at=bucket.last_evidence_at,
            algorithm_version=batch.algorithm_version,
            taxonomy_version=batch.taxonomy_version,
            batch_id=batch.batch_id,
            status_since=now,
        )

    # Absent-key transitions require an actually-evaluated batch. An empty
    # batch (no buckets, no evidence) is a heartbeat: it bumps revision and
    # records the batch id, but touches no bucket status — lifecycle expiry
    # by time alone is a separate process from inference, and absence of a
    # key from evaluations[] must never be read as insufficient/stale/deleted.
    batch_nonempty = bool(buckets) or bool(batch.evidence)
    cutoff = now - timedelta(days=recency_days)
    if batch_nonempty:
        for key, old in state.buckets.items():
            if key in batch_keys or not in_scope(key):
                continue
            if batch.algorithm_version != state.algorithm_version:
                new_buckets[key] = _with_status(old, "superseded", now)
            elif _is_suppressed(
                attribute_type=old.attribute_type,
                attribute_value=old.attribute_value,
                direction=old.direction,
                batch=batch,
            ):
                new_buckets[key] = _with_status(old, "suppressed_by_explicit", now)
            else:
                evidence_last = _evidence_last((batch.evidence or {}).get(key), now)
                # Stale requires evidence for this key in this batch; without
                # it, absence proves nothing and the snapshot is untouched.
                if evidence_last is not None and evidence_last < cutoff:
                    new_buckets[key] = _with_status(old, "stale", now)
                # else: insufficient/fresh-but-not-emitted evidence changes nothing.

    new_revision = state.revision + 1
    new_state = SnapshotState(
        buckets=new_buckets,
        revision=new_revision,
        last_batch_id=batch.batch_id,
        # A heartbeat-empty batch evaluated nothing, so it must not advance
        # the state's algorithm version either.
        algorithm_version=batch.algorithm_version if batch_nonempty else state.algorithm_version,
        taxonomy_version=state.taxonomy_version,
        revisions=state.revisions
        + (
            RevisionMeta(
                revision=new_revision,
                batch_id=batch.batch_id,
                algorithm_version=batch.algorithm_version,
                applied_at=now,
            ),
        ),
    )
    return ReconcileResult(state=new_state, applied=True, reason="applied")


def retention_candidates(
    state: SnapshotState, *, now: datetime, retention_days: int = 90
) -> tuple[BucketKey, ...]:
    """Keys eligible for physical retention expiry (pure evaluation, no deletion).

    Only ``stale``/``superseded`` snapshots whose status began more than
    ``retention_days`` before ``now`` qualify. ``valid`` snapshots never do,
    and revision metadata is retained independently of snapshot retention.
    The 90-day default is an initial configuration value, not a calibrated
    constant.
    """
    cutoff = now - timedelta(days=retention_days)
    return tuple(
        sorted(
            key
            for key, bucket in state.buckets.items()
            if bucket.status in ("stale", "superseded") and bucket.status_since < cutoff
        )
    )


def _with_status(bucket: SnapshotBucket, status: Status, now: datetime) -> SnapshotBucket:
    return SnapshotBucket(
        attribute_type=bucket.attribute_type,
        attribute_value=bucket.attribute_value,
        weather_bucket=bucket.weather_bucket,
        activity_bucket=bucket.activity_bucket,
        direction=bucket.direction,
        status=status,
        positive_count=bucket.positive_count,
        negative_count=bucket.negative_count,
        consecutive_negative_count=bucket.consecutive_negative_count,
        last_evidence_at=bucket.last_evidence_at,
        algorithm_version=bucket.algorithm_version,
        taxonomy_version=bucket.taxonomy_version,
        batch_id=bucket.batch_id,
        status_since=now,
    )
