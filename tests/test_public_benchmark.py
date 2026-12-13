"""Stage 8 public-benchmark staging tests (Amazon Fashion 2018 ratings CSV).

Contract under test (public-benchmark-1, separate from evidence-export-1):
- Exact-duplicate rows are counted and dropped; invalid rows quarantined+counted.
- Subset filter is one-pass after dedupe: users >= min_user_ratings AND items >= min_item_ratings.
- IDs are namespaced (amazon2018:) and never collide with SkinFit catalog IDs.
- Temporal split: train < T1 <= valid < T2 <= test, deterministic order, cold cohorts counted.
- Adapters emit RecBole .inter and LensKit (user_id/item_id) rows,
  without touching production adapters.
"""

from __future__ import annotations

import hashlib
from pathlib import Path

import pytest

from skinfit_ai.experiments.public_benchmark import (
    EXPECTED_RATINGS_SHA256,
    StagedInteraction,
    render_recbole_inter,
    stage_ratings_csv,
    temporal_split_public,
    to_lenskit_rows,
    verify_sha256,
)

ROWS = [
    ("u1", "A1", "5.0", "1000"),
    ("u1", "A2", "4.0", "2000"),
    ("u1", "A3", "3.0", "3000"),
    ("u2", "A1", "5.0", "1500"),
    ("u2", "A2", "2.0", "2500"),
    ("u2", "A4", "5.0", "3500"),
    ("u3", "A9", "5.0", "9000"),  # user below threshold -> filtered from subset
    ("u1", "A1", "5.0", "1000"),  # exact duplicate
    ("u1", "A5", "", "4000"),  # missing rating -> quarantined
    ("u2", "A2", "9.0", "2600"),  # rating out of range -> quarantined
]


def _write_csv(tmp_path: Path, rows: list[tuple[str, ...]]) -> Path:
    path = tmp_path / "ratings.csv"
    path.write_text("".join(",".join(row) + "\n" for row in rows), encoding="utf-8")
    return path


def test_stage_counts_duplicates_quarantine_and_namespaces(tmp_path: Path) -> None:
    result = stage_ratings_csv(_write_csv(tmp_path, ROWS), min_user_ratings=2, min_item_ratings=2)
    summary = result.summary
    assert summary["raw_rows"] == 10
    assert summary["exact_duplicates"] == 1
    assert summary["quarantined_rows"] == 2
    assert summary["deduped_rows"] == 7
    assert summary["unique_users_raw"] == 3
    assert summary["unique_items_raw"] == 5
    # u3 filtered (1 rating); A3/A4/A9 below 2 ratings after dedupe -> subset keeps A1/A2 rows.
    assert summary["subset_rows"] == 4
    assert {r.user_id for r in result.records} == {"amazon2018:user:u1", "amazon2018:user:u2"}
    assert {r.item_id for r in result.records} == {"amazon2018:item:A1", "amazon2018:item:A2"}
    assert all(r.rating_original >= 1.0 for r in result.records)


def test_stage_rejects_checksum_mismatch(tmp_path: Path) -> None:
    path = _write_csv(tmp_path, ROWS)
    with pytest.raises(ValueError, match="sha256"):
        stage_ratings_csv(path, min_user_ratings=2, min_item_ratings=2, expected_sha256="0" * 64)


def test_verify_sha256_matches_known_file(tmp_path: Path) -> None:
    path = _write_csv(tmp_path, ROWS)
    digest = hashlib.sha256(path.read_bytes()).hexdigest()
    assert verify_sha256(path, digest)
    assert not verify_sha256(path, "f" * 64)
    assert len(EXPECTED_RATINGS_SHA256) == 64


def test_temporal_split_boundaries_and_cold_start() -> None:
    records = [
        StagedInteraction("amazon2018:user:u1", "amazon2018:item:A1", 5.0, 1000),
        StagedInteraction("amazon2018:user:u1", "amazon2018:item:A2", 4.0, 9000),
        StagedInteraction("amazon2018:user:u2", "amazon2018:item:A1", 5.0, 5000),
        StagedInteraction("amazon2018:user:u3", "amazon2018:item:A3", 5.0, 8000),
    ]
    split = temporal_split_public(records, train_fraction=0.5, valid_fraction=0.75)
    assert split.t1 <= split.t2
    assert all(r.timestamp_epoch_seconds < split.t1 for r in split.train)
    assert all(split.t1 <= r.timestamp_epoch_seconds < split.t2 for r in split.valid)
    assert all(r.timestamp_epoch_seconds >= split.t2 for r in split.test)
    total = len(split.train) + len(split.valid) + len(split.test)
    assert total == len(records)
    assert split.stats["cold_users_after_train"] >= 1  # u3 first appears after train window


def test_adapters_emit_recbole_and_lenskit_formats() -> None:
    records = [StagedInteraction("amazon2018:user:u1", "amazon2018:item:A1", 4.0, 1700000000)]
    inter = render_recbole_inter(records)
    lines = inter.splitlines()
    assert lines[0] == "user_id:token\titem_id:token\trating:float\ttimestamp:float"
    assert lines[1] == "amazon2018:user:u1\tamazon2018:item:A1\t4.0\t1700000000.0"
    rows = to_lenskit_rows(records)
    assert rows == [
        {
            "user_id": "amazon2018:user:u1",
            "item_id": "amazon2018:item:A1",
            "rating": 4.0,
            "timestamp": 1700000000,
        }
    ]


def test_validate_staged_records_rejects_bad_rows() -> None:
    from skinfit_ai.experiments.public_benchmark import validate_staged_records

    good = StagedInteraction("amazon2018:user:u1", "amazon2018:item:A1", 4.0, 1700000000)
    validate_staged_records([good])  # must not raise
    with pytest.raises(ValueError):
        validate_staged_records([])
    with pytest.raises(ValueError, match="namespace"):
        validate_staged_records([StagedInteraction("u1", "amazon2018:item:A1", 4.0, 1700000000)])
    with pytest.raises(ValueError, match="rating"):
        validate_staged_records(
            [StagedInteraction("amazon2018:user:u1", "amazon2018:item:A1", 9.0, 1700000000)]
        )
    with pytest.raises(ValueError, match="duplicate"):
        validate_staged_records([good, good])
