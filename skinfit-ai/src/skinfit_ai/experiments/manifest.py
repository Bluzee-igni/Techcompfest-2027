"""Reproducibility manifest emitter for experiments (Stage 8.10).

Every experiment run writes one immutable JSON manifest (protocol §5.3 fields plus
dataset hashes computed from the actual files). Validation is fail-closed: missing
sections, malformed hashes, or PII-bearing keys raise ManifestError instead of
producing a citable-but-unverifiable artifact.
"""

from __future__ import annotations

import json
import re
from dataclasses import dataclass, field
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

REQUIRED_TOP_LEVEL = (
    "experiment_id",
    "experiment_timestamp",
    "dataset",
    "preprocessing",
    "split",
    "model",
    "environment",
    "random_seed",
    "metrics",
    "limitations",
)

_HASH_RE = re.compile(r"^[0-9a-f]{64}$")
_PII_KEY_FRAGMENTS = ("email", "password", "secret", "token", "api_key", "phone", "ssn", "birth")


class ManifestError(ValueError):
    """Raised when a manifest is incomplete or invalid."""


@dataclass(frozen=True, slots=True)
class ExperimentManifest:
    experiment_id: str
    experiment_timestamp: str
    dataset: dict[str, Any]
    preprocessing: dict[str, Any]
    split: dict[str, Any]
    model: dict[str, Any]
    environment: dict[str, Any]
    random_seed: int
    metrics: dict[str, Any]
    limitations: list[str] = field(default_factory=list)

    def to_dict(self) -> dict[str, Any]:
        data = {
            "experiment_id": self.experiment_id,
            "experiment_timestamp": self.experiment_timestamp,
            "dataset": dict(self.dataset),
            "preprocessing": dict(self.preprocessing),
            "split": dict(self.split),
            "model": dict(self.model),
            "environment": dict(self.environment),
            "random_seed": self.random_seed,
            "metrics": dict(self.metrics),
            "limitations": list(self.limitations),
        }
        validate_manifest_dict(data)
        return data


def _check_no_pii_keys(node: Any, path: str = "") -> None:
    if isinstance(node, dict):
        for key, value in node.items():
            lowered = str(key).lower()
            if any(fragment in lowered for fragment in _PII_KEY_FRAGMENTS):
                raise ManifestError(f"PII-bearing key forbidden in manifest at {path}{key}")
            _check_no_pii_keys(value, f"{path}{key}.")
    elif isinstance(node, list):
        for index, value in enumerate(node):
            _check_no_pii_keys(value, f"{path}{index}.")


def validate_manifest_dict(data: dict[str, Any]) -> None:
    """Fail-closed validation of a manifest dictionary."""
    for key in REQUIRED_TOP_LEVEL:
        if key not in data:
            raise ManifestError(f"manifest missing required section: {key}")
    dataset = data["dataset"]
    if not isinstance(dataset, dict):
        raise ManifestError("manifest dataset section must be an object")
    for hash_key in ("raw_sha256", "subset_sha256"):
        value = dataset.get(hash_key)
        if not isinstance(value, str) or not _HASH_RE.match(value):
            raise ManifestError(f"manifest dataset.{hash_key} must be a 64-char hex sha256")
    for count_key in ("row_count", "user_count", "item_count"):
        value = dataset.get(count_key)
        if not isinstance(value, int) or isinstance(value, bool) or value < 0:
            raise ManifestError(f"manifest dataset.{count_key} must be a non-negative integer")
    split = data["split"]
    if not isinstance(split, dict) or split.get("strategy") != "temporal":
        raise ManifestError("manifest split.strategy must be 'temporal' for primary evaluation")
    for count_key in ("train_count", "validation_count", "test_count"):
        if count_key not in split:
            raise ManifestError(f"manifest split missing {count_key}")
    if not isinstance(data["metrics"], dict) or not data["metrics"]:
        raise ManifestError("manifest metrics must be a non-empty object with measured values")
    _check_no_pii_keys(data)


def build_manifest(
    *,
    experiment_id: str,
    algorithm: str,
    parameters: dict[str, Any],
    raw_sha256: str,
    subset_sha256: str,
    row_count: int,
    user_count: int,
    item_count: int,
    preprocessing: dict[str, Any],
    split: dict[str, Any],
    metrics: dict[str, Any],
    limitations: list[str],
    python_version: str,
    framework_version: str,
    dependency_versions: dict[str, str],
    random_seed: int = 42,
    dataset_name: str = "Amazon Fashion 2018",
    contract_version: str = "public-benchmark-1",
    dataset_version: str = "amazon_v2",
    timestamp: str | None = None,
) -> ExperimentManifest:
    """Assemble a validated manifest; raises ManifestError on any invalid field."""
    manifest = ExperimentManifest(
        experiment_id=experiment_id,
        experiment_timestamp=timestamp or datetime.now(UTC).isoformat(),
        dataset={
            "name": dataset_name,
            "contract_version": contract_version,
            "dataset_version": dataset_version,
            "raw_sha256": raw_sha256,
            "subset_sha256": subset_sha256,
            "row_count": row_count,
            "user_count": user_count,
            "item_count": item_count,
        },
        preprocessing=preprocessing,
        split=split,
        model={"algorithm": algorithm, "parameters": parameters},
        environment={
            "python_version": python_version,
            "framework_version": framework_version,
            "dependency_versions": dict(dependency_versions),
        },
        random_seed=random_seed,
        metrics=dict(metrics),
        limitations=list(limitations),
    )
    manifest.to_dict()  # validation gate: construction fails closed
    return manifest


def write_manifest(manifest: ExperimentManifest, path: Path) -> Path:
    """Write the manifest JSON immutably; an existing file is never overwritten."""
    if path.exists():
        raise FileExistsError(f"manifest already exists (immutable): {path}")
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(
        json.dumps(manifest.to_dict(), indent=2, sort_keys=True) + "\n", encoding="utf-8"
    )
    return path
