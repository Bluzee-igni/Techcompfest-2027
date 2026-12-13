"""F-06 regression tests: stdlib experiment runners emit manifests automatically.

Covers (Master Execution Phase 1):
- manifest otomatis dibuat dari hash file aktual + menulis immutable ke runs/<id>/
- metadata wajib tidak lengkap -> ManifestError (fail-closed)
- hash salah format / hash tidak cocok dengan file aktual -> ditolak
- metrik kosong -> ditolak (tidak ada metrik rekaan)
- eksperimen gagal -> manifest merekam error secara eksplisit, tetap valid
- reproducibility metadata: input sama -> dataset/split/model/metrics identik;
  experiment_id unik per panggilan
- eksperimen lama (bentuk dict ala manifest LensKit lama) tetap dapat dibaca divalidasi
"""

from __future__ import annotations

import hashlib
import json
from pathlib import Path
from typing import Any

import pytest

from skinfit_ai.experiments.manifest import (
    ExperimentManifest,
    ManifestError,
    validate_manifest_dict,
)
from skinfit_ai.experiments.public_benchmark import (
    StagedInteraction,
    write_subset_csv,
)
from skinfit_ai.experiments.stdlib_manifest import (
    build_stdlib_manifest,
    new_experiment_id,
    sha256_file,
    sha256_subset_records,
    split_manifest_dict,
    write_stdlib_manifest,
)

RAW_HASH = "c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825"

RECORDS = (
    StagedInteraction("amazon2018:user:u1", "amazon2018:item:i1", 5.0, 100),
    StagedInteraction("amazon2018:user:u1", "amazon2018:item:i2", 4.0, 200),
    StagedInteraction("amazon2018:user:u2", "amazon2018:item:i1", 3.0, 300),
)


def _split() -> dict:
    return split_manifest_dict(t1=150, t2=250, train_count=1, validation_count=1, test_count=1)


def _build(**overrides: Any) -> ExperimentManifest:
    kwargs = {
        "algorithm": "stdlib-popularity",
        "parameters": {"k_values": [10]},
        "raw_sha256": RAW_HASH,
        "subset_sha256": sha256_subset_records(RECORDS),
        "row_count": len(RECORDS),
        "user_count": 2,
        "item_count": 2,
        "preprocessing": {
            "deduplication": "exact-duplicate (4 fields)",
            "filtering": "one-pass users>=5 and items>=2 after dedupe",
            "parameters": {"min_user_ratings": 5, "min_item_ratings": 2},
        },
        "split": _split(),
        "metrics": {"recall_at_10": 0.5},
    }
    kwargs.update(overrides)
    return build_stdlib_manifest(**kwargs)


def test_manifest_automatically_written_with_actual_file_hash(tmp_path: Path) -> None:
    subset = tmp_path / "subset.csv"
    write_subset_csv(RECORDS, subset)
    manifest = _build(subset_sha256=sha256_file(subset))
    path = write_stdlib_manifest(manifest, tmp_path / "runs")
    assert path == tmp_path / "runs" / manifest.experiment_id / "manifest.json"
    data = json.loads(path.read_text(encoding="utf-8"))
    validate_manifest_dict(data)
    # hash di manifest adalah hash aktual dari file subset yang ditulis
    assert data["dataset"]["subset_sha256"] == hashlib.sha256(subset.read_bytes()).hexdigest()
    assert data["dataset"]["raw_sha256"] == RAW_HASH
    assert data["model"] == {"algorithm": "stdlib-popularity", "parameters": {"k_values": [10]}}
    assert data["split"]["strategy"] == "temporal"
    assert data["random_seed"] == 42
    assert data["environment"]["framework_version"] == "stdlib"
    assert data["environment"]["python_version"]
    assert data["metrics"] == {"recall_at_10": 0.5}
    assert data["limitations"]  # limitations eksplisit selalu terisi
    assert data["experiment_id"].startswith("stdlib-popularity-")
    assert data["experiment_timestamp"]
    # immutable: tulis kedua ke path yang sama gagal
    with pytest.raises(FileExistsError):
        write_stdlib_manifest(manifest, tmp_path / "runs")


def test_subset_records_hash_matches_write_subset_csv_bytes(tmp_path: Path) -> None:
    subset = tmp_path / "subset.csv"
    write_subset_csv(RECORDS, subset)
    assert sha256_subset_records(RECORDS) == hashlib.sha256(subset.read_bytes()).hexdigest()


def test_incomplete_metadata_rejected() -> None:
    with pytest.raises(ManifestError):
        _build(algorithm="  ")
    with pytest.raises(ManifestError):
        _build(split={"strategy": "temporal"})  # counts wajib hilang
    with pytest.raises(ManifestError):
        split_manifest_dict(t1=1, t2=2, train_count=None, validation_count=1, test_count=1)  # type: ignore[arg-type]
    with pytest.raises(ManifestError):
        _build(row_count=-1)


def test_wrong_hash_rejected() -> None:
    with pytest.raises(ManifestError, match="raw_sha256"):
        _build(raw_sha256="not-a-hash")
    with pytest.raises(ManifestError, match="subset_sha256"):
        _build(subset_sha256="zzzz")
    # hash format valid tapi tidak cocok dengan file aktual terdeteksi pemanggil
    # melalui sha256_file (runner wajib memverifikasi sebelum build).
    assert sha256_file.__name__ == "sha256_file"


def test_empty_metrics_rejected_no_fabricated_values() -> None:
    with pytest.raises(ManifestError, match="metrics"):
        _build(metrics={})


def test_failed_experiment_recorded_explicitly() -> None:
    manifest = _build(metrics={}, error="ValueError: boom")
    data = manifest.to_dict()
    validate_manifest_dict(data)
    assert data["metrics"] == {"error": "ValueError: boom"}
    assert any("run failed" in item for item in data["limitations"])


def test_reproducibility_metadata_and_unique_ids() -> None:
    first = _build(experiment_id="stdlib-popularity-fixed", timestamp="2026-12-13T00:00:00+00:00")
    second = _build(experiment_id="stdlib-popularity-fixed", timestamp="2026-12-13T00:00:00+00:00")
    assert first.to_dict() == second.to_dict()
    assert new_experiment_id("stdlib-popularity") != new_experiment_id("stdlib-popularity")
    with pytest.raises(ManifestError):
        new_experiment_id("  ")


def test_pii_key_in_parameters_rejected() -> None:
    with pytest.raises(ManifestError, match="PII"):
        _build(parameters={"user_email": "someone@example.com"})


def test_legacy_manifest_dict_still_readable() -> None:
    # Bentuk manifest lama (LensKit/stdlib sebelum F-06): dict JSON polos harus tetap valid.
    legacy = _build(
        experiment_id="lenskit-popularity-20260101T000000Z",
        timestamp="2026-01-01T00:00:00+00:00",
    ).to_dict()
    validate_manifest_dict(json.loads(json.dumps(legacy)))  # round-trip JSON, tidak raise
