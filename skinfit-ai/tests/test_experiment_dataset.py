"""Stage 4 experiment-foundation tests: schema, dedupe, split, adapters.

All interaction data here is the explicitly-labeled synthetic fixture.
No quality metric is computed (no ground truth exists in this repo).
"""

from __future__ import annotations

import json
import math
import os
import shutil
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

import pytest

from skinfit_ai.experiments.adapters import (
    RECBOLE_INTER_HEADER,
    render_recbole_inter,
    to_lenskit_rows,
    to_recbole_rows,
)
from skinfit_ai.experiments.interactions import (
    InteractionRecord,
    dedupe_interactions,
    quantile_cutoffs,
    temporal_split,
    validate_interactions,
)

FIXTURE = (
    Path(__file__).resolve().parent / "fixtures" / "experiments" / "synthetic_interactions.json"
)
CATALOG = Path(
    "/home/lalita/Projects/Techcompfest-2027/storage/app/datasets/unified/processed/result_unified_data_v2.json"
)
LARAVEL_REPO = os.environ.get("SKINFIT_LARAVEL_REPO")
needs_catalog = pytest.mark.skipif(
    not (
        LARAVEL_REPO
        and (
            Path(LARAVEL_REPO)
            / "storage/app/datasets/unified/processed/result_unified_data_v2.json"
        ).is_file()
    ),
    reason="needs SKINFIT_LARAVEL_REPO with unified dataset",
)


def _fixture() -> dict[str, Any]:
    data: dict[str, Any] = json.loads(FIXTURE.read_text(encoding="utf-8"))
    return data


def _records() -> list[InteractionRecord]:
    records: list[InteractionRecord] = []
    for raw in _fixture()["records"]:
        records.append(
            InteractionRecord(
                user_id=raw["user_id"],
                item_id=raw["item_id"],
                interaction_type=raw["interaction_type"],
                timestamp=datetime.fromisoformat(raw["timestamp"]),
                event_id=raw.get("event_id"),
                rating=raw.get("rating"),
            )
        )
    return records


def test_fixture_is_explicitly_synthetic() -> None:
    assert _fixture()["metadata"]["synthetic"] is True


def test_validate_counts_duplicates_and_labels() -> None:
    report = validate_interactions(
        _records(), catalog_item_ids=set(_fixture()["metadata"]["catalog_item_ids"])
    )
    assert report.total == 13
    assert report.distinct_events == 12  # evt-001 delivered twice
    assert report.duplicate_events == 1
    assert report.without_event_id == 1  # last record has no event_id
    assert report.unknown_label == 1  # "viewed"
    assert report.unknown_item_refs == ()


def test_validate_flags_unknown_item_refs_without_imputing() -> None:
    report = validate_interactions(_records(), catalog_item_ids={"synthetic-prod-a"})
    assert report.unknown_item_refs == ("synthetic-prod-b", "synthetic-prod-c")


def test_labels_mapping_and_unknown_never_positive() -> None:
    labels = {r.interaction_type: r.label for r in _records()}
    assert labels["liked"] == "positive"
    assert labels["selected"] == "positive"
    assert labels["disliked"] == "negative"
    assert labels["rejected"] == "negative"
    assert labels["viewed"] == "unknown"


def test_record_rejects_naive_timestamp_and_bool_rating() -> None:
    with pytest.raises(ValueError):
        InteractionRecord(
            user_id="u",
            item_id="i",
            interaction_type="liked",
            timestamp=datetime(2026, 1, 1),
        )
    with pytest.raises(ValueError):
        InteractionRecord(
            user_id="u",
            item_id="i",
            interaction_type="liked",
            timestamp=datetime(2026, 1, 1, tzinfo=UTC),
            rating=True,
        )
    with pytest.raises(ValueError):
        InteractionRecord(
            user_id="u",
            item_id="i",
            interaction_type="liked",
            timestamp=datetime(2026, 1, 1, tzinfo=UTC),
            rating=math.inf,
        )


def test_temporal_split_no_leakage_and_boundaries() -> None:
    records = dedupe_interactions(_records())
    train_end = datetime(2026, 2, 1, tzinfo=UTC)
    valid_end = datetime(2026, 3, 1, tzinfo=UTC)
    split = temporal_split(records, train_end=train_end, valid_end=valid_end)
    assert all(r.timestamp < train_end for r in split.train)
    assert all(train_end <= r.timestamp < valid_end for r in split.valid)
    assert all(r.timestamp >= valid_end for r in split.test)
    assert len(split.train) + len(split.valid) + len(split.test) == len(records)
    # Boundary event exactly at train_end belongs to valid, never train.
    edge = InteractionRecord(
        user_id="u",
        item_id="synthetic-prod-a",
        interaction_type="liked",
        timestamp=train_end,
        event_id="edge-1",
    )
    split2 = temporal_split([edge], train_end=train_end, valid_end=valid_end)
    assert split2.train == () and len(split2.valid) == 1


def test_quantile_cutoffs_monotonic_and_leakage_free() -> None:
    records = _records()
    train_end, valid_end = quantile_cutoffs(records)
    assert train_end < valid_end
    split = temporal_split(records, train_end=train_end, valid_end=valid_end)
    assert split.train and split.valid and split.test


def test_recbole_adapter_positive_only_and_ratings() -> None:
    rows = to_recbole_rows(_records())
    # distinct positives: evt-001,002,004,006,007,009,010 = 7 (+1 without event_id liked)
    assert len(rows) == 8
    assert all(isinstance(r["rating"], (int, float)) and float(r["rating"]) > 0 for r in rows)
    rendered = render_recbole_inter(_records())
    assert rendered.splitlines()[0] == RECBOLE_INTER_HEADER
    with_negative = to_recbole_rows(_records(), include_negative=True)
    assert len(with_negative) == 11  # 8 positive + 3 negative, unknown excluded


def test_lenskit_rows_shape() -> None:
    rows = to_lenskit_rows(_records())
    assert rows and all(set(r) == {"user", "item", "rating"} for r in rows)


def test_dedupe_requires_owner_scope_for_multi_user() -> None:
    records = [
        InteractionRecord(
            user_id="u1",
            item_id="synthetic-prod-a",
            interaction_type="liked",
            timestamp=datetime(2026, 1, 1, tzinfo=UTC),
            event_id="evt-x",
        ),
        InteractionRecord(
            user_id="u2",
            item_id="synthetic-prod-a",
            interaction_type="liked",
            timestamp=datetime(2026, 1, 1, tzinfo=UTC),
            event_id="evt-x",
        ),
    ]
    # Same event_id, different user_id: identity is composite -> both kept.
    assert len(dedupe_interactions(records)) == 2


@needs_catalog
def test_catalog_dataset_product_ids_unique() -> None:
    from tests.taxonomy.helpers import load_tool

    iter_array = load_tool("extract_dataset_tuples").iter_array

    path = (
        Path(str(LARAVEL_REPO))
        / "storage/app/datasets/unified/processed/result_unified_data_v2.json"
    )
    ids: set[str] = set()
    total = 0
    for record in iter_array(path):
        total += 1
        ids.add(str(record.get("product_id")))
    assert total == 29097
    assert len(ids) == 29097
    assert shutil.which("php") is not None  # environment sanity for live lane


@pytest.mark.parametrize(
    ("interaction_type", "expected"),
    [
        ("liked", "positive"),
        ("like", "positive"),
        ("selected", "positive"),
        ("select", "positive"),
        (" Liked ", "positive"),
        ("disliked", "negative"),
        ("dislike", "negative"),
        ("rejected", "negative"),
        ("reject", "negative"),
        ("viewed", "unknown"),
        ("view", "unknown"),
        ("skip", "unknown"),
        ("replaced", "unknown"),
        ("something-else", "unknown"),
    ],
)
def test_implicit_feedback_label_mapping(interaction_type: str, expected: str) -> None:
    record = InteractionRecord(
        user_id="u1",
        item_id="synthetic-prod-a",
        interaction_type=interaction_type,
        timestamp=datetime(2026, 1, 1, tzinfo=UTC),
    )
    assert record.label == expected


def test_replaced_is_never_negative_or_exported() -> None:
    record = InteractionRecord(
        user_id="u1",
        item_id="synthetic-prod-a",
        interaction_type="replaced",
        timestamp=datetime(2026, 1, 1, tzinfo=UTC),
        event_id="evt-replaced",
    )
    assert record.label == "unknown"
    assert to_recbole_rows([record], include_negative=True) == []
    assert to_lenskit_rows([record], include_negative=True) == []


def test_unknown_never_exported_even_with_negatives() -> None:
    viewed = InteractionRecord(
        user_id="u1",
        item_id="synthetic-prod-a",
        interaction_type="viewed",
        timestamp=datetime(2026, 1, 1, tzinfo=UTC),
        event_id="evt-view",
    )
    assert to_recbole_rows([viewed], include_negative=True) == []
    assert to_lenskit_rows([viewed], include_negative=True) == []


def test_adapter_rating_is_binary_not_source_star_rating() -> None:
    liked = InteractionRecord(
        user_id="u1",
        item_id="synthetic-prod-a",
        interaction_type="liked",
        timestamp=datetime(2026, 1, 1, tzinfo=UTC),
        event_id="evt-star",
        rating=5.0,
    )
    disliked = InteractionRecord(
        user_id="u1",
        item_id="synthetic-prod-b",
        interaction_type="disliked",
        timestamp=datetime(2026, 1, 2, tzinfo=UTC),
        event_id="evt-star-2",
        rating=1.0,
    )
    recbole = to_recbole_rows([liked, disliked], include_negative=True)
    assert [row["rating"] for row in recbole] == [1.0, 0.0]
    lenskit = to_lenskit_rows([liked, disliked], include_negative=True)
    assert [row["rating"] for row in lenskit] == [1.0, 0.0]


def test_extraction_sample_loads_without_pii() -> None:
    from skinfit_ai.experiments.interactions import records_from_extraction

    text = (FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8")
    assert "@" not in text  # no emails anywhere in the sample
    payload = json.loads(text)
    assert payload["metadata"]["synthetic"] is True

    records = records_from_extraction(payload)
    assert [r.label for r in records] == ["positive", "unknown", "negative", "unknown"]
    assert all(r.user_id.startswith("u_") for r in records)
    assert all(r.rating is None for r in records)

    report = validate_interactions(
        records, catalog_item_ids={"synthetic-prod-a", "synthetic-prod-b"}
    )
    assert report.distinct_events == 4
    assert report.unknown_item_refs == ()


def test_export_validator_accepts_synthetic_sample() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    payload = json.loads((FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8"))
    assert validate_export_document(payload) == []


def test_export_validator_rejects_unverified_provenance() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    payload = json.loads((FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8"))
    payload["metadata"] = {
        "schema_version": "evidence-export-1",
        "synthetic": False,
        "provenance": "unverified-source",
    }
    assert "provenance_unverified" in validate_export_document(payload)


def test_export_validator_rejects_pii_and_raw_ids() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    payload = json.loads((FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8"))
    payload["records"][0]["user_id"] = "12345"
    payload["records"][0]["email"] = "someone@example.org"
    errors = validate_export_document(payload)
    assert any("user_id_not_pseudonymous" in e for e in errors)
    assert any("forbidden_key" in e for e in errors)
    assert "possible_pii_email" in errors


def test_export_validator_rejects_naive_and_unfloored_timestamps() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    payload = json.loads((FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8"))
    payload["records"][0]["timestamp"] = "2026-01-01T10:30:00"
    errors = validate_export_document(payload)
    assert any("timestamp_not_timezone_aware" in e for e in errors)

    payload = json.loads((FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8"))
    payload["records"][0]["timestamp"] = "2026-01-01T10:30:00+00:00"
    errors = validate_export_document(payload)
    assert any("timestamp_not_hour_floored" in e for e in errors)


def test_export_validator_rejects_duplicate_record() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    payload = json.loads((FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8"))
    payload["records"].append(dict(payload["records"][0]))
    assert any("duplicate_record" in e for e in validate_export_document(payload))


def _sample_doc() -> dict[str, Any]:
    doc: dict[str, Any] = json.loads(
        (FIXTURE.parent / "extraction_sample.json").read_text(encoding="utf-8")
    )
    return doc


def test_export_validator_synthetic_provenance_pairing() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    doc = _sample_doc()
    assert validate_export_document(doc) == []
    doc["metadata"]["provenance"] = "production-verified"
    assert "synthetic_provenance_mismatch" in validate_export_document(doc)


def test_export_validator_real_provenance_pairing() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    doc = _sample_doc()
    doc["metadata"] = {
        "schema_version": "evidence-export-1",
        "synthetic": False,
        "provenance": "synthetic-fixture",
    }
    assert "synthetic_provenance_mismatch" in validate_export_document(doc)


def test_export_validator_missing_metadata_fields() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    doc = _sample_doc()
    del doc["metadata"]["synthetic"]
    assert any("synthetic" in e for e in validate_export_document(doc))

    doc = _sample_doc()
    doc["metadata"] = {"schema_version": "evidence-export-1", "synthetic": False}
    assert "missing_provenance" in validate_export_document(doc)


def test_export_validator_rejects_unknown_schema_version() -> None:
    from skinfit_ai.experiments.export_validation import validate_export_document

    doc = _sample_doc()
    doc["metadata"]["schema_version"] = "evidence-export-99"
    assert "unsupported_schema_version" in validate_export_document(doc)
