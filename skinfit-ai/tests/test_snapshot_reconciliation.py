"""Stage 4.4.1 snapshot reconciliation simulator tests (synthetic only).

Covers the 15 required scenarios: strong->strong, insufficient, stale,
reactivation, suppressed, unsuppressed, superseded-by-algorithm, failed,
invalid, empty-success, duplicate keys, out-of-order batch, retry, taxonomy
mismatch. No storage, no HTTP, no real users.
"""

from __future__ import annotations

from dataclasses import replace
from datetime import UTC, datetime, timedelta

from skinfit_ai.experiments.reconciliation import (
    BatchOutcome,
    BucketKey,
    InferenceBatch,
    SnapshotBucket,
    SnapshotState,
    Status,
    reconcile,
)

NOW = datetime(2026, 12, 12, 12, 0, tzinfo=UTC)
COTTON_HOT: BucketKey = ("material", "cotton", "hot", "any")


def _bucket(
    value: str = "cotton",
    *,
    weather: str = "hot",
    direction: str = "positive",
    pos: int = 8,
    neg: int = 1,
    streak: int = 0,
    days_ago: int = 1,
) -> dict[str, object]:
    return {
        "attribute_type": "material",
        "attribute_value": value,
        "weather_bucket": weather,
        "activity_bucket": "any",
        "direction": direction,
        "positive_count": pos,
        "negative_count": neg,
        "consecutive_negative_count": streak,
        "last_evidence_at": NOW - timedelta(days=days_ago),
    }


def _batch(
    batch_id: str = "batch-1",
    *,
    base_revision: int = 0,
    buckets: tuple[dict[str, object], ...] = (),  # converted by reconcile()
    outcome: BatchOutcome = "success",
    algorithm_version: str = "preference-inference-1",
    taxonomy_version: str = "1.0.0",
    evidence: dict[BucketKey, dict[str, object]] | None = None,
    preferred: frozenset[str] = frozenset(),
    avoided: frozenset[str] = frozenset(),
    evaluation_scope: str = "full_profile",
    scoped_keys: frozenset[BucketKey] = frozenset(),
) -> InferenceBatch:
    return InferenceBatch(
        batch_id=batch_id,
        base_revision=base_revision,
        algorithm_version=algorithm_version,
        taxonomy_version=taxonomy_version,
        outcome=outcome,
        buckets=buckets,
        evidence={} if evidence is None else evidence,
        explicit_preferred=preferred,
        explicit_avoided=avoided,
        evaluation_scope=evaluation_scope,  # type: ignore[arg-type]
        scoped_keys=scoped_keys,
    )


def _state_with_cotton(status: Status = "valid", **kw: object) -> SnapshotState:
    bucket = SnapshotBucket(
        attribute_type="material",
        attribute_value="cotton",
        weather_bucket="hot",
        activity_bucket="any",
        direction="positive",
        status=status,
        positive_count=8,
        negative_count=1,
        consecutive_negative_count=0,
        last_evidence_at=NOW - timedelta(days=1),
        algorithm_version="preference-inference-1",
        taxonomy_version="1.0.0",
        batch_id="batch-0",
        status_since=NOW - timedelta(days=1),
        **kw,
    )
    return SnapshotState(
        buckets={COTTON_HOT: bucket},
        revision=1,
        last_batch_id="batch-0",
        algorithm_version="preference-inference-1",
        taxonomy_version="1.0.0",
    )


def test_01_strong_to_strong_with_more_evidence() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state, _batch("b2", base_revision=1, buckets=(_bucket(pos=12, neg=1),)), now=NOW
    )
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "valid"
    assert result.state.buckets[COTTON_HOT].positive_count == 12
    assert result.state.revision == 2


def test_02_strong_to_insufficient_keeps_snapshot() -> None:
    state = _state_with_cotton()
    evidence: dict[BucketKey, dict[str, object]] = {
        COTTON_HOT: {"positive": 2, "negative": 0, "streak": 0, "last_days_ago": 1}
    }
    result = reconcile(state, _batch("b2", base_revision=1, evidence=evidence), now=NOW)
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "valid"  # not deleted


def test_03_strong_to_stale() -> None:
    state = _state_with_cotton()
    evidence: dict[BucketKey, dict[str, object]] = {
        COTTON_HOT: {"positive": 6, "negative": 0, "streak": 0, "last_days_ago": 120}
    }
    result = reconcile(state, _batch("b2", base_revision=1, evidence=evidence), now=NOW)
    assert result.state.buckets[COTTON_HOT].status == "stale"


def test_04_stale_reactivates_with_fresh_evidence() -> None:
    state = _state_with_cotton(status="stale")
    result = reconcile(
        state, _batch("b2", base_revision=1, buckets=(_bucket(pos=9, neg=1),)), now=NOW
    )
    assert result.state.buckets[COTTON_HOT].status == "valid"


def test_05_strong_to_suppressed_by_explicit() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state,
        _batch("b2", base_revision=1, buckets=(_bucket(),), avoided=frozenset({"cotton"})),
        now=NOW,
    )
    assert result.state.buckets[COTTON_HOT].status == "suppressed_by_explicit"


def test_06_suppressed_reactivates_when_explicit_removed() -> None:
    state = _state_with_cotton(status="suppressed_by_explicit")
    result = reconcile(state, _batch("b2", base_revision=1, buckets=(_bucket(),)), now=NOW)
    assert result.state.buckets[COTTON_HOT].status == "valid"


def test_07_algorithm_change_supersedes_unmatched_buckets() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state,
        _batch(
            "b2",
            base_revision=1,
            buckets=(_bucket(value="wool", pos=8, neg=1),),
            algorithm_version="preference-inference-2",
        ),
        now=NOW,
    )
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "superseded"
    wool_key: BucketKey = ("material", "wool", "hot", "any")
    assert result.state.buckets[wool_key].status == "valid"
    assert result.state.algorithm_version == "preference-inference-2"


def test_08_failed_batch_changes_nothing() -> None:
    state = _state_with_cotton()
    result = reconcile(state, _batch("b2", base_revision=1, outcome="failed"), now=NOW)
    assert not result.applied
    assert result.state == state


def test_09_invalid_batch_changes_nothing() -> None:
    state = _state_with_cotton()
    result = reconcile(state, _batch("b2", base_revision=1, outcome="invalid"), now=NOW)
    assert not result.applied
    assert result.state == state


def test_10_empty_successful_batch_applies_but_keeps_buckets() -> None:
    state = _state_with_cotton()
    result = reconcile(state, _batch("b2", base_revision=1, outcome="empty_success"), now=NOW)
    assert result.applied
    assert result.state.revision == 2
    assert result.state.buckets[COTTON_HOT].status == "valid"
    assert result.state.last_batch_id == "b2"


def test_11_duplicate_bucket_keys_rejected() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state,
        _batch("b2", base_revision=1, buckets=(_bucket(), _bucket())),
        now=NOW,
    )
    assert not result.applied
    assert result.state == state


def test_12_out_of_order_batch_rejected() -> None:
    state = _state_with_cotton()  # revision 1
    result = reconcile(state, _batch("b-old", base_revision=0, buckets=(_bucket(),)), now=NOW)
    assert not result.applied
    assert result.state.revision == 1


def test_13_concurrent_batches_only_current_base_applies() -> None:
    state = _state_with_cotton()
    first = reconcile(state, _batch("b-a", base_revision=1, buckets=(_bucket(pos=9),)), now=NOW)
    assert first.applied
    stale = reconcile(
        first.state, _batch("b-b", base_revision=1, buckets=(_bucket(pos=99),)), now=NOW
    )
    assert not stale.applied
    assert stale.state.buckets[COTTON_HOT].positive_count == 9


def test_14_retry_identical_batch_is_noop() -> None:
    state = _state_with_cotton()
    batch = _batch("b2", base_revision=1, buckets=(_bucket(pos=9),))
    first = reconcile(state, batch, now=NOW)
    retry = reconcile(first.state, batch, now=NOW)
    assert first.applied and not retry.applied
    assert retry.state == first.state


def test_15_taxonomy_mismatch_rejected() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state,
        _batch("b2", base_revision=1, buckets=(_bucket(),), taxonomy_version="9.9.9"),
        now=NOW,
    )
    assert not result.applied
    assert result.state == state


def _two_key_state() -> SnapshotState:
    state = _state_with_cotton()
    wool = SnapshotBucket(
        attribute_type="material",
        attribute_value="wool",
        weather_bucket="hot",
        activity_bucket="any",
        direction="positive",
        status="valid",
        positive_count=7,
        negative_count=1,
        consecutive_negative_count=0,
        last_evidence_at=NOW - timedelta(days=1),
        algorithm_version="preference-inference-1",
        taxonomy_version="1.0.0",
        batch_id="batch-0",
        status_since=NOW - timedelta(days=1),
    )
    return SnapshotState(
        buckets={**state.buckets, ("material", "wool", "hot", "any"): wool},
        revision=state.revision,
        last_batch_id=state.last_batch_id,
        algorithm_version=state.algorithm_version,
        taxonomy_version=state.taxonomy_version,
    )


WOOL_HOT: BucketKey = ("material", "wool", "hot", "any")


def test_partial_scope_empty_batch_only_touches_scoped_key() -> None:
    state = _two_key_state()
    evidence: dict[BucketKey, dict[str, object]] = {
        COTTON_HOT: {"positive": 6, "negative": 0, "streak": 0, "last_days_ago": 120}
    }
    result = reconcile(
        state,
        _batch(
            "b2",
            base_revision=1,
            outcome="empty_success",
            evidence=evidence,
            evaluation_scope="partial",
            scoped_keys=frozenset({COTTON_HOT}),
        ),
        now=NOW,
    )
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "stale"
    assert result.state.buckets[WOOL_HOT].status == "valid"  # untouched, out of scope


def test_partial_scope_algorithm_change_respects_scope() -> None:
    state = _two_key_state()
    result = reconcile(
        state,
        _batch(
            "b2",
            base_revision=1,
            buckets=(_bucket(pos=9),),
            evaluation_scope="partial",
            scoped_keys=frozenset({COTTON_HOT}),
            algorithm_version="preference-inference-2",
        ),
        now=NOW,
    )
    assert result.applied
    assert result.state.buckets[COTTON_HOT].algorithm_version == "preference-inference-2"
    assert result.state.buckets[WOOL_HOT].status == "valid"
    assert result.state.buckets[WOOL_HOT].algorithm_version == "preference-inference-1"


def test_partial_scope_requires_scoped_keys() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state,
        _batch("b2", base_revision=1, evaluation_scope="partial", scoped_keys=frozenset()),
        now=NOW,
    )
    assert not result.applied
    assert result.state == state


def test_bucket_outside_partial_scope_rejected() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state,
        _batch(
            "b2",
            base_revision=1,
            buckets=(_bucket(value="wool", pos=9),),
            evaluation_scope="partial",
            scoped_keys=frozenset({COTTON_HOT}),
        ),
        now=NOW,
    )
    assert not result.applied
    assert result.state == state


def test_empty_success_does_not_stale_mark_without_evidence() -> None:
    # Lifecycle expiry is a separate process from inference: a heartbeat-empty
    # batch must not change any bucket status, however old its evidence is.
    state = _state_with_cotton()
    old = state.buckets[COTTON_HOT]
    aged = _state_with_cotton()
    aged_old = replace(
        old,
        last_evidence_at=NOW - timedelta(days=100),
        status_since=NOW - timedelta(days=100),
    )
    aged.buckets[COTTON_HOT] = aged_old
    result = reconcile(aged, _batch("b2", base_revision=1, outcome="empty_success"), now=NOW)
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "valid"


def test_suppressed_not_reactivated_by_explicit_removal_alone() -> None:
    state = _state_with_cotton(status="suppressed_by_explicit")
    result = reconcile(state, _batch("b2", base_revision=1, outcome="empty_success"), now=NOW)
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "suppressed_by_explicit"


def test_retention_candidates_only_old_stale_and_superseded() -> None:
    from skinfit_ai.experiments.reconciliation import retention_candidates

    base = _state_with_cotton()

    def aged(status: str, days: int, value: str = "cotton", weather: str = "hot") -> SnapshotBucket:
        b = base.buckets[COTTON_HOT]
        return replace(
            b,
            attribute_value=value,
            weather_bucket=weather,
            status=status,  # type: ignore[arg-type]
            status_since=NOW - timedelta(days=days),
        )

    state = SnapshotState(
        buckets={
            ("material", "cotton", "hot", "any"): aged("stale", 100),
            ("material", "wool", "hot", "any"): aged("superseded", 100, value="wool"),
            ("material", "linen", "mild", "any"): aged("stale", 10, value="linen", weather="mild"),
            ("material", "silk", "cold", "any"): aged("valid", 200, value="silk", weather="cold"),
        },
        revision=5,
        last_batch_id="b-old",
        algorithm_version="preference-inference-2",
        taxonomy_version="1.0.0",
        revisions=(),
    )
    candidates = retention_candidates(state, now=NOW)
    assert candidates == (
        ("material", "cotton", "hot", "any"),
        ("material", "wool", "hot", "any"),
    )
    # Valid snapshots are never retention candidates, however old.
    assert ("material", "silk", "cold", "any") not in candidates


def test_retention_boundary_exactly_90_days_not_yet_candidate() -> None:
    from dataclasses import replace

    from skinfit_ai.experiments.reconciliation import RevisionMeta, retention_candidates

    base = _state_with_cotton()
    old = base.buckets[COTTON_HOT]
    at_boundary = replace(old, status="stale", status_since=NOW - timedelta(days=90))
    past_boundary = replace(old, status="stale", status_since=NOW - timedelta(days=91))
    state = SnapshotState(
        buckets={COTTON_HOT: at_boundary, ("material", "wool", "hot", "any"): past_boundary},
        revision=9,
        last_batch_id="b-old",
        algorithm_version="preference-inference-1",
        taxonomy_version="1.0.0",
        revisions=(
            RevisionMeta(
                revision=9,
                batch_id="b-old",
                algorithm_version="preference-inference-1",
                applied_at=NOW - timedelta(days=91),
            ),
        ),
    )
    candidates = retention_candidates(state, now=NOW)
    # Exact-boundary bucket (cotton, status_since == cutoff) is NOT eligible:
    assert ("material", "cotton", "hot", "any") not in candidates
    assert ("material", "wool", "hot", "any") in candidates  # 91d > 90d window
    # Revision metadata is retained independently of snapshot retention.
    assert len(state.revisions) == 1 and state.revisions[0].batch_id == "b-old"


def test_stale_snapshot_is_not_active_preference() -> None:
    state = _state_with_cotton(status="stale")
    assert state.buckets[COTTON_HOT].status != "valid"
    # Reactivation requires a fresh successful batch bucket (not time alone).
    result = reconcile(state, _batch("b2", base_revision=1, outcome="empty_success"), now=NOW)
    assert result.state.buckets[COTTON_HOT].status == "stale"


def test_empty_batch_does_not_supersede_on_algorithm_change() -> None:
    state = _state_with_cotton()
    result = reconcile(
        state,
        _batch(
            "b2",
            base_revision=1,
            outcome="empty_success",
            algorithm_version="preference-inference-2",
        ),
        now=NOW,
    )
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "valid"
    assert result.state.algorithm_version == "preference-inference-1"


def test_absent_key_without_evidence_unchanged_in_nonempty_batch() -> None:
    state = _state_with_cotton()
    old = state.buckets[COTTON_HOT]
    aged = _state_with_cotton()
    aged.buckets[COTTON_HOT] = replace(
        old,
        last_evidence_at=NOW - timedelta(days=100),
        status_since=NOW - timedelta(days=100),
    )
    # Batch carries a wool bucket but NO evidence row for cotton: cotton
    # absence must not be read as insufficient/stale/deleted.
    result = reconcile(
        aged,
        _batch("b2", base_revision=1, buckets=(_bucket(value="wool", pos=8, neg=1),)),
        now=NOW,
    )
    assert result.applied
    assert result.state.buckets[COTTON_HOT].status == "valid"


def test_opposite_direction_supersedes_valid_bucket() -> None:
    state = _state_with_cotton()  # valid positive cotton
    result = reconcile(
        state,
        _batch(
            "b2",
            base_revision=1,
            buckets=(_bucket(direction="negative", pos=1, neg=8, streak=5),),
        ),
        now=NOW,
    )
    assert result.applied
    bucket = result.state.buckets[COTTON_HOT]
    assert bucket.direction == "negative"
    assert bucket.status == "valid"
    assert len(result.state.buckets) == 1
