"""Taxonomy snapshot export and ownership gate (Stage 2, Phase A).

The export is a deterministic, byte-identical copy of the checksummed taxonomy JSON
plus a manifest that carries ownership/baseline OUTSIDE the checksum. Ownership may
only move to ``skinfit-ai`` through the explicit G1 gate; everything else fails closed.
"""

from __future__ import annotations

import argparse
import contextlib
import json
import os
import tempfile
from dataclasses import dataclass
from pathlib import Path
from typing import Any, cast

from skinfit_ai.taxonomy.errors import TaxonomyIntegrityError
from skinfit_ai.taxonomy.registry import (
    DEFAULT_MANIFEST_PATH,
    DEFAULT_TAXONOMY_PATH,
    MANIFEST_SCHEMA,
    compute_sha256,
    load_taxonomy,
)

JSON_NAME = "material_taxonomy.json"
MANIFEST_NAME = "material_taxonomy.manifest.json"
OWNERSHIPS = frozenset({"laravel", "skinfit-ai"})
BASELINE_KEYS = frozenset({"laravel_commit", "laravel_branch", "source_blobs"})


class ExportError(Exception):
    """Refused snapshot export (would clobber differing output, or G1 gate not approved)."""


@dataclass(frozen=True, slots=True)
class ExportResult:
    json_path: Path
    manifest_path: Path
    sha256: str
    version: str


def _dump_manifest(manifest: dict[str, Any]) -> bytes:
    text = json.dumps(manifest, indent=2, sort_keys=True, ensure_ascii=False) + "\n"
    return text.encode("utf-8")


def _validate_manifest(manifest: dict[str, Any]) -> None:
    if manifest.get("manifest_schema") != MANIFEST_SCHEMA:
        raise TaxonomyIntegrityError("unsupported manifest schema")
    if manifest.get("ownership") not in OWNERSHIPS:
        raise TaxonomyIntegrityError(
            f"unexpected manifest ownership: {manifest.get('ownership')!r}"
        )
    baseline = manifest.get("baseline")
    if not isinstance(baseline, dict) or not baseline.keys() >= BASELINE_KEYS:
        raise TaxonomyIntegrityError("manifest baseline is missing or incomplete")
    digest = manifest.get("sha256")
    if not isinstance(digest, str) or len(digest) != 64:
        raise TaxonomyIntegrityError("manifest sha256 is missing or malformed")
    version = manifest.get("taxonomy_version")
    if not isinstance(version, str) or not version:
        raise TaxonomyIntegrityError("manifest taxonomy_version is missing")
    counts = manifest.get("entry_counts")
    if not isinstance(counts, dict) or not counts:
        raise TaxonomyIntegrityError("manifest entry_counts is missing or empty")
    if not isinstance(manifest.get("file"), str) or not manifest["file"]:
        raise TaxonomyIntegrityError("manifest file is missing")


def _parse_manifest(raw: bytes) -> dict[str, Any]:
    try:
        manifest = cast(dict[str, Any], json.loads(raw))
    except (ValueError, TypeError) as exc:
        raise TaxonomyIntegrityError(f"manifest is not valid JSON: {exc}") from exc
    if not isinstance(manifest, dict):
        raise TaxonomyIntegrityError("manifest must be a JSON object")
    _validate_manifest(manifest)
    return manifest


def _preflight(path: Path, data: bytes, *, force: bool) -> None:
    if path.exists() and not force and path.read_bytes() != data:
        raise ExportError(f"refusing to overwrite differing artifact without --force: {path}")


def _atomic_write(path: Path, data: bytes) -> None:
    if path.exists() and path.read_bytes() == data:
        return
    fd, tmp_name = tempfile.mkstemp(dir=path.parent, prefix=f".{path.name}.", suffix=".tmp")
    try:
        with os.fdopen(fd, "wb") as handle:
            handle.write(data)
            handle.flush()
            os.fsync(handle.fileno())
        os.replace(tmp_name, path)
    except BaseException:
        with contextlib.suppress(FileNotFoundError):
            os.unlink(tmp_name)
        raise


def _build_manifest(
    source_manifest: dict[str, Any], *, sha256: str, version: str
) -> dict[str, Any]:
    manifest = dict(source_manifest)
    manifest["file"] = JSON_NAME
    manifest["sha256"] = sha256
    manifest["taxonomy_version"] = version
    return manifest


def export_snapshot(
    out_dir: Path,
    *,
    force: bool = False,
    taxonomy_path: Path | None = None,
    manifest_path: Path | None = None,
) -> ExportResult:
    """Write a byte-identical taxonomy JSON + deterministic manifest into ``out_dir``."""
    source_json = taxonomy_path or DEFAULT_TAXONOMY_PATH
    source_manifest_path = manifest_path or DEFAULT_MANIFEST_PATH

    raw = source_json.read_bytes()
    digest = compute_sha256(raw)
    source_manifest = _parse_manifest(source_manifest_path.read_bytes())
    registry = load_taxonomy(source_json, source_manifest_path)
    if digest != registry.sha256:
        raise TaxonomyIntegrityError("taxonomy changed between verification and export")
    if source_manifest["sha256"] != digest:
        raise TaxonomyIntegrityError("manifest checksum does not match taxonomy")
    if source_manifest["taxonomy_version"] != registry.version:
        raise TaxonomyIntegrityError("manifest version does not match taxonomy")

    manifest = _build_manifest(source_manifest, sha256=digest, version=registry.version)
    manifest_bytes = _dump_manifest(manifest)

    out_dir.mkdir(parents=True, exist_ok=True)
    out_json = out_dir / JSON_NAME
    out_manifest = out_dir / MANIFEST_NAME
    _preflight(out_json, raw, force=force)
    _preflight(out_manifest, manifest_bytes, force=force)
    _atomic_write(out_json, raw)
    _atomic_write(out_manifest, manifest_bytes)
    return ExportResult(
        json_path=out_json,
        manifest_path=out_manifest,
        sha256=digest,
        version=registry.version,
    )


def transfer_ownership(manifest_path: Path, *, gate_g1_approved: bool) -> dict[str, Any]:
    """Flip manifest ownership to ``skinfit-ai`` only when the G1 gate is approved.

    The checksummed taxonomy JSON is never touched; ownership is not part of the hash.
    """
    if not gate_g1_approved:
        raise ExportError("G1 gate not approved; refusing to transfer taxonomy ownership")

    manifest = _parse_manifest(manifest_path.read_bytes())
    ownership = manifest["ownership"]
    if ownership == "skinfit-ai":
        return manifest
    if ownership != "laravel":
        raise TaxonomyIntegrityError(f"unexpected manifest ownership: {ownership!r}")

    json_path = manifest_path.parent / manifest["file"]
    if not json_path.is_file():
        raise TaxonomyIntegrityError(f"companion taxonomy JSON is missing: {json_path}")
    raw = json_path.read_bytes()
    if compute_sha256(raw) != manifest["sha256"]:
        raise TaxonomyIntegrityError("taxonomy checksum mismatch before ownership transfer")
    try:
        data = json.loads(raw)
    except (ValueError, TypeError) as exc:
        raise TaxonomyIntegrityError(f"taxonomy is not valid JSON: {exc}") from exc
    if data.get("taxonomy_version") != manifest["taxonomy_version"]:
        raise TaxonomyIntegrityError("taxonomy version mismatch before ownership transfer")

    manifest["ownership"] = "skinfit-ai"
    _atomic_write(manifest_path, _dump_manifest(manifest))
    return manifest


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(prog="python -m skinfit_ai.taxonomy.export")
    parser.add_argument("--out", type=Path, required=True, help="output directory")
    parser.add_argument("--force", action="store_true", help="overwrite differing artifacts")
    args = parser.parse_args(argv)

    result = export_snapshot(args.out, force=args.force)
    print(
        json.dumps(
            {
                "json_path": str(result.json_path),
                "manifest_path": str(result.manifest_path),
                "sha256": result.sha256,
                "version": result.version,
            }
        )
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
