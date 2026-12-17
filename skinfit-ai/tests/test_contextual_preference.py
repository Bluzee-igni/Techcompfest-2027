"""Stage 4 contextual aggregation + preference inference tests (library level).

Synthetic scenarios only — no production data, no effectiveness claims.
Thresholds exercised here are the documented PROPOSED constants.
"""

from __future__ import annotations

from datetime import UTC, datetime, timedelta

from skinfit_ai.features.contextual_aggregation import (
    ContextKey,
    InteractionRecord,
    aggregate_contextual,
    rollup_general,
    weather_bucket,
)
from skinfit_ai.ranking.preference_inference import apply_explicit_precedence, infer_preferences

NOW = datetime(2026, 12, 12, 12, 0, tzinfo=UTC)


def _rec(
    event_id: str,
    *,
    value: str = "cotton",
    polarity: int = 1,
    bucket: str = "hot",
    days_ago: int = 1,
    session_id: str | None = None,
    product_id: str | None = None,
    owner_key: str = "user-test",
) -> InteractionRecord:
    return InteractionRecord(
        event_id=event_id,
        attribute_type="material",
        attribute_value=value,
        polarity=polarity,
        occurred_at=NOW - timedelta(days=days_ago),
        weather_bucket=bucket,
        session_id=session_id,
        product_id=product_id,
        owner_key=owner_key,
    )


def _batch(prefix: str, count: int, polarity: int, **kwargs: object) -> list[InteractionRecord]:
    return [_rec(f"{prefix}-{i}", polarity=polarity, **kwargs) for i in range(count)]  # type: ignore[arg-type]


def test_weather_buckets_missing_stays_unknown() -> None:
    assert weather_bucket(None) == "unknown"
    assert weather_bucket(35.0) == "hot"
    assert weather_bucket(5.0) == "cold"
    assert weather_bucket(20.0) == "mild"


def test_hot_cotton_strong_positive_cold_insufficient() -> None:
    records = _batch("hot", 8, 1, bucket="hot") + [_rec("hot-neg", polarity=-1, bucket="hot")]
    records += _batch("cold", 2, 1, bucket="cold")
    inferred = infer_preferences(aggregate_contextual(records), now=NOW)
    hot = [i for i in inferred if i.weather_bucket == "hot"]
    assert len(hot) == 1 and hot[0].direction == "positive" and hot[0].attribute_value == "cotton"
    assert [i for i in inferred if i.weather_bucket == "cold"] == []


def test_duplicate_event_id_counted_once() -> None:
    records = [_rec("dup-1")] * 5
    aggregated = aggregate_contextual(records)
    key: ContextKey = ("material", "cotton", "hot", "any")
    assert aggregated[key].positive == 1
    assert infer_preferences(aggregated, now=NOW) == []


def test_distinct_events_accumulate() -> None:
    records = _batch("distinct", 5, 1, product_id="p1")
    aggregated = aggregate_contextual(records)
    assert aggregated[("material", "cotton", "hot", "any")].positive == 5
    assert len(infer_preferences(aggregated, now=NOW)) == 1


def test_conflicting_evidence_never_sent() -> None:
    records = _batch("pos", 3, 1) + _batch("neg", 3, -1)
    assert infer_preferences(aggregate_contextual(records), now=NOW) == []


def test_negative_streak_does_not_bypass_minimum() -> None:
    records = _batch("neg", 4, -1)
    aggregated = aggregate_contextual(records)
    counts = aggregated[("material", "cotton", "hot", "any")]
    assert counts.consecutive_negative == 4
    assert infer_preferences(aggregated, now=NOW) == []


def test_stale_evidence_skipped_by_recency() -> None:
    records = _batch("old", 6, 1, days_ago=120)
    assert infer_preferences(aggregate_contextual(records), now=NOW) == []


def test_session_collapse_is_opt_in() -> None:
    records = [_rec(f"s-{i}", session_id="S1", product_id="p1", polarity=1) for i in range(4)]
    raw = aggregate_contextual(records)
    collapsed = aggregate_contextual(records, session_collapse=True)
    key: ContextKey = ("material", "cotton", "hot", "any")
    assert raw[key].positive == 4
    assert collapsed[key].positive == 1


def test_rollup_general_separate_from_contextual() -> None:
    records = _batch("hot", 3, 1, bucket="hot") + _batch("cold", 3, 1, bucket="cold")
    aggregated = aggregate_contextual(records)
    assert infer_preferences(aggregated, now=NOW) == []  # each bucket below minimum
    rolled = rollup_general(aggregated)
    inferred = infer_preferences(rolled, now=NOW)
    assert len(inferred) == 1
    assert inferred[0].weather_bucket == "any"


def test_explicit_precedence_drops_conflicting_buckets() -> None:
    positive_wool = _batch("wpos", 6, 1, value="wool")
    inferred = infer_preferences(aggregate_contextual(positive_wool), now=NOW)
    assert len(inferred) == 1
    kept = apply_explicit_precedence(
        inferred, preferred_terms=frozenset(), avoided_terms=frozenset({"wool"})
    )
    assert kept == []

    negative_cotton = _batch("cneg", 6, -1, value="cotton")
    inferred_neg = infer_preferences(aggregate_contextual(negative_cotton), now=NOW)
    assert len(inferred_neg) == 1 and inferred_neg[0].direction == "negative"
    kept_neg = apply_explicit_precedence(
        inferred_neg, preferred_terms=frozenset({"cotton"}), avoided_terms=frozenset()
    )
    assert kept_neg == []


def test_same_event_id_different_owners_both_counted() -> None:
    records = [
        _rec("shared-event", owner_key="user-a"),
        _rec("shared-event", owner_key="user-b"),
    ]
    aggregated = aggregate_contextual(records)
    assert aggregated[("material", "cotton", "hot", "any")].positive == 2


def test_as_of_cutoff_excludes_future_events() -> None:
    records = _batch("past", 5, 1, days_ago=5) + _batch("future", 5, 1, days_ago=-2)
    aggregated = aggregate_contextual(records, as_of=NOW - timedelta(days=1))
    counts = aggregated[("material", "cotton", "hot", "any")]
    assert counts.positive == 5


def test_event_exactly_at_cutoff_is_included() -> None:
    records = [_rec("edge-1", days_ago=0)]
    aggregated = aggregate_contextual(records, as_of=NOW)
    assert aggregated[("material", "cotton", "hot", "any")].positive == 1


def test_out_of_order_records_aggregate_identically() -> None:
    records = _batch("pos", 3, 1) + _batch("neg", 2, -1, days_ago=0)
    forward = aggregate_contextual(records)
    reversed_agg = aggregate_contextual(list(reversed(records)))
    assert forward == reversed_agg


def test_weather_bucket_rejects_non_finite_and_non_numeric() -> None:
    import math

    assert weather_bucket(math.nan) == "unknown"
    assert weather_bucket(math.inf) == "unknown"
    assert weather_bucket(True) == "unknown"
    assert weather_bucket("35") == "unknown"  # type: ignore[arg-type]


def test_record_rejects_bool_polarity_and_naive_datetime() -> None:
    import pytest

    with pytest.raises(ValueError):
        _rec("bool-pol", polarity=True)
    with pytest.raises(ValueError):
        InteractionRecord(
            event_id="naive-1",
            attribute_type="material",
            attribute_value="cotton",
            polarity=1,
            occurred_at=datetime(2026, 12, 12, 12, 0),  # naive on purpose
            owner_key="user-test",
        )


def test_blank_owner_key_rejected() -> None:
    import pytest

    with pytest.raises(ValueError):
        _rec("owner-blank", owner_key="  ")


def test_rollup_totals_equal_contextual_sums() -> None:
    import random

    rng = random.Random(42)
    records: list[InteractionRecord] = []
    for i in range(60):
        records.append(
            _rec(
                f"roll-{i}",
                value=rng.choice(["cotton", "wool", "linen"]),
                polarity=rng.choice([1, -1]),
                bucket=rng.choice(["hot", "cold", "mild", "unknown"]),
                days_ago=rng.randint(0, 30),
                product_id=f"p{rng.randint(0, 5)}",
            )
        )
    aggregated = aggregate_contextual(records)
    rolled = rollup_general(aggregated)
    for value in ("cotton", "wool", "linen"):
        ctx_pos = sum(
            c.positive for (t, v, _, _), c in aggregated.items() if t == "material" and v == value
        )
        assert rolled[("material", value, "any", "any")].positive == ctx_pos
    # General + contextual must never be summed: inference consumes one view.
    assert set(rolled) <= {("material", v, "any", "any") for v in ("cotton", "wool", "linen")}


def test_aggregation_order_invariant() -> None:
    import random

    records = _batch("ord", 8, 1) + _batch("ordn", 3, -1)
    shuffled = list(records)
    random.Random(7).shuffle(shuffled)
    assert aggregate_contextual(records) == aggregate_contextual(shuffled)


def test_session_collapse_dedupes_retry_first() -> None:
    retry = _rec("retry-1", session_id="S1", product_id="p1")
    records = [retry, retry, _rec("other-1", session_id="S1", product_id="p2")]
    collapsed = aggregate_contextual(records, session_collapse=True)
    assert collapsed[("material", "cotton", "hot", "any")].positive == 2


def test_as_of_naive_rejected() -> None:
    import pytest

    with pytest.raises(ValueError):
        aggregate_contextual([], as_of=datetime(2026, 12, 12, 12, 0))  # naive on purpose


def test_weather_bucket_extreme_bounds() -> None:
    assert weather_bucket(-60.0) == "cold"
    assert weather_bucket(60.0) == "hot"
