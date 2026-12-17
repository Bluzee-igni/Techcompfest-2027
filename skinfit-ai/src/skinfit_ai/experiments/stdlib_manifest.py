"""Stdlib-runner manifest automation (F-06 closure).

Wires the existing fail-closed manifest emitter
(:mod:`skinfit_ai.experiments.manifest`) into the stdlib public-benchmark
runners, mirroring the LensKit runner pattern without changing any algorithm
result. Hashes are computed from the actual staged files/bytes; missing or
empty mandatory metadata (algorithm, split counts, metrics, hashes) raises
ManifestError instead of producing a citable-but-unverifiable artifact.
No PII-bearing key is accepted (enforced by ``validate_manifest_dict``).
"""

from __future__ import annotations

import csv
import hashlib
import io
import re
import sys
import uuid
from datetime import UTC, datetime
from pathlib import Path
from typing import Any

from skinfit_ai.experiments.manifest import (
    ExperimentManifest,
    ManifestError,
    build_manifest,
    write_manifest,
)
from skinfit_ai.experiments.public_benchmark import StagedInteraction

STDLIB_LIMITATIONS = [
    "Amazon ratings are product ratings, not skin-comfort ground truth.",
    "Ranking relevance = held-out rating >= 4.0 (public benchmark convention).",
    "Metrics cover warm users only; cold-start cohorts reported separately.",
    "Stdlib baselines only; not the LensKit runs and not the Laravel production engine.",
]

_ID_PREFIX_RE = re.compile(r"^[A-Za-z0-9][A-Za-z0-9-]*$")


def sha256_file(path: Path) -> str:
    """SHA-256 hex digest of the actual file bytes at ``path``."""
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1 << 20), b""):
            digest.update(chunk)
    return digest.hexdigest()


def sha256_subset_records(
    records: tuple[StagedInteraction, ...] | list[StagedInteraction],
) -> str:
    """Hash of the canonical subset CSV bytes, identical to ``write_subset_csv`` output.

    Lets runners that stage in memory (robustness cohorts, never written to
    disk) still record the actual subset hash instead of a placeholder.
    """
    buffer = io.StringIO(newline="")
    writer = csv.writer(buffer)
    writer.writerow(["user_id", "item_id", "rating_original", "timestamp_epoch_seconds"])
    ordered = sorted(records, key=lambda r: (r.timestamp_epoch_seconds, r.user_id, r.item_id))
    for record in ordered:
        writer.writerow(
            [
                record.user_id,
                record.item_id,
                f"{record.rating_original:.1f}",
                record.timestamp_epoch_seconds,
            ]
        )
    return hashlib.sha256(buffer.getvalue().encode("utf-8")).hexdigest()


def split_manifest_dict(
    *,
    t1: int,
    t2: int,
    train_count: int,
    validation_count: int,
    test_count: int,
) -> dict[str, Any]:
    """Remap temporal-split counts to the manifest schema; fail-closed on gaps."""
    counts = {
        "t1": t1,
        "t2": t2,
        "train_count": train_count,
        "validation_count": validation_count,
        "test_count": test_count,
    }
    for key, value in counts.items():
        if not isinstance(value, int) or isinstance(value, bool) or value < 0:
            raise ManifestError(f"manifest split.{key} must be a non-negative integer")
    return {"strategy": "temporal", **counts}


def new_experiment_id(prefix: str) -> str:
    """Unique experiment id: ``<prefix>-<UTC stamp>-<8 hex>``."""
    cleaned = prefix.strip()
    if not _ID_PREFIX_RE.match(cleaned):
        raise ManifestError(f"invalid experiment id prefix: {prefix!r}")
    stamp = datetime.now(UTC).strftime("%Y%m%dT%H%M%SZ")
    return f"{cleaned}-{stamp}-{uuid.uuid4().hex[:8]}"


def python_version_str() -> str:
    return f"{sys.version_info.major}.{sys.version_info.minor}.{sys.version_info.micro}"


def build_stdlib_manifest(
    *,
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
    limitations: list[str] | None = None,
    error: str | None = None,
    experiment_id: str | None = None,
    random_seed: int = 42,
    timestamp: str | None = None,
) -> ExperimentManifest:
    """Build a validated stdlib manifest; raises ManifestError on missing metadata.

    A failed run (``error`` given) is recorded honestly exactly like the
    LensKit runner: metrics become ``{"error": ...}`` and the limitation
    list gains a ``run failed: ...`` entry. Empty metrics without an error
    are refused — no fabricated values.
    """
    if not algorithm or not algorithm.strip():
        raise ManifestError("manifest model.algorithm must be a non-empty string")
    effective_limitations = list(STDLIB_LIMITATIONS if limitations is None else limitations)
    if error is not None:
        effective_metrics: dict[str, Any] = {"error": error}
        effective_limitations.append(f"run failed: {error}")
    elif not metrics:
        raise ManifestError("manifest metrics must be a non-empty object with measured values")
    else:
        effective_metrics = dict(metrics)
    cleaned_algorithm = algorithm.strip()
    id_prefix = (
        cleaned_algorithm
        if cleaned_algorithm.startswith("stdlib-")
        else f"stdlib-{cleaned_algorithm}"
    )
    return build_manifest(
        experiment_id=experiment_id or new_experiment_id(id_prefix),
        algorithm=algorithm.strip(),
        parameters=parameters,
        raw_sha256=raw_sha256,
        subset_sha256=subset_sha256,
        row_count=row_count,
        user_count=user_count,
        item_count=item_count,
        preprocessing=preprocessing,
        split=split,
        metrics=effective_metrics,
        limitations=effective_limitations,
        python_version=python_version_str(),
        framework_version="stdlib",
        dependency_versions={},
        random_seed=random_seed,
        timestamp=timestamp,
    )


def write_stdlib_manifest(manifest: ExperimentManifest, runs_root: Path) -> Path:
    """Write ``runs_root/<experiment_id>/manifest.json`` immutably (LensKit layout)."""
    return write_manifest(manifest, runs_root / manifest.experiment_id / "manifest.json")
