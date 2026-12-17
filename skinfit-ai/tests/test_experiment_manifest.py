"""Stage 8.10 reproducibility manifest tests.

Manifest rules: required sections present, dataset hashes are 64-hex digests of real
files, no PII-bearing keys, writes are immutable (second write to same path fails).
"""

from __future__ import annotations

import pytest

from skinfit_ai.experiments.manifest import (
    ExperimentManifest,
    ManifestError,
    build_manifest,
    validate_manifest_dict,
    write_manifest,
)

VALID_HASH = "c72e84207601cd00840a91b9b4433c60b8be800a27aa86991f5cb57f29b99825"


def _manifest() -> ExperimentManifest:
    return build_manifest(
        experiment_id="public-popularity-001",
        algorithm="popularity",
        parameters={"k_values": [5, 10, 20]},
        raw_sha256=VALID_HASH,
        subset_sha256=VALID_HASH,
        row_count=160665,
        user_count=25128,
        item_count=82629,
        preprocessing={
            "deduplication": "exact-duplicate (4 fields)",
            "filtering": "one-pass users>=5 and items>=2 after dedupe",
            "parameters": {"min_user_ratings": 5, "min_item_ratings": 2},
        },
        split={
            "strategy": "temporal",
            "t1": 1460678400,
            "t2": 1499385600,
            "train_count": 80848,
            "validation_count": 58929,
            "test_count": 20888,
        },
        metrics={"recall_at_10": 0.000054},
        limitations=["public benchmark relevance is rating>=4 convention, not human ground truth"],
        python_version="3.12.16",
        framework_version="stdlib",
        dependency_versions={},
        random_seed=42,
    )


def test_valid_manifest_roundtrip_and_immutable_write(tmp_path) -> None:
    manifest = _manifest()
    data = manifest.to_dict()
    validate_manifest_dict(data)  # must not raise
    path = tmp_path / "manifest.json"
    write_manifest(manifest, path)
    assert path.exists()
    with pytest.raises(FileExistsError):
        write_manifest(manifest, path)


def test_incomplete_manifest_rejected() -> None:
    data = _manifest().to_dict()
    del data["split"]
    with pytest.raises(ManifestError, match="split"):
        validate_manifest_dict(data)


def test_invalid_hash_rejected() -> None:
    data = _manifest().to_dict()
    data["dataset"]["raw_sha256"] = "not-a-hash"
    with pytest.raises(ManifestError, match="raw_sha256"):
        validate_manifest_dict(data)


def test_pii_key_rejected() -> None:
    data = _manifest().to_dict()
    data["model"]["parameters"] = {"user_email": "someone@example.com"}
    with pytest.raises(ManifestError, match="PII"):
        validate_manifest_dict(data)


def test_missing_metrics_key_rejected() -> None:
    data = _manifest().to_dict()
    del data["metrics"]
    with pytest.raises(ManifestError):
        validate_manifest_dict(data)
