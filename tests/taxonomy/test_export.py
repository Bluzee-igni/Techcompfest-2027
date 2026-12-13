"""Taxonomy snapshot export + ownership gate (AC-40, AC-41).

Contract (STAGE_2_IMPLEMENTATION_PLAN.md Task 9):
- export copies the taxonomy JSON byte-for-byte and writes a deterministic manifest.
- idempotent; refuses to overwrite a differing artifact unless force=True.
- ownership/baseline live only in the manifest, never in the checksummed JSON.
- ownership may only flip to skinfit-ai through the explicit G1 gate.
"""

from __future__ import annotations

import hashlib
import json
import subprocess
import sys
from pathlib import Path
from typing import Any

import pytest

from skinfit_ai.taxonomy.errors import TaxonomyIntegrityError
from skinfit_ai.taxonomy.export import (
    ExportError,
    export_snapshot,
    transfer_ownership,
)
from tests.taxonomy.helpers import DATA_DIR

SOURCE_JSON = DATA_DIR / "material_taxonomy.json"
SOURCE_MANIFEST = DATA_DIR / "material_taxonomy.manifest.json"
JSON_NAME = "material_taxonomy.json"
MANIFEST_NAME = "material_taxonomy.manifest.json"


def _read_json(path: Path) -> dict[str, Any]:
    return json.loads(path.read_text(encoding="utf-8"))  # type: ignore[no-any-return]


def _copy_sources(tmp_path: Path) -> tuple[Path, Path]:
    taxonomy = tmp_path / JSON_NAME
    manifest = tmp_path / MANIFEST_NAME
    taxonomy.write_bytes(SOURCE_JSON.read_bytes())
    manifest.write_bytes(SOURCE_MANIFEST.read_bytes())
    return taxonomy, manifest


def test_export_is_byte_identical_and_manifest_checksum(tmp_path: Path) -> None:
    result = export_snapshot(tmp_path / "out")
    out_json = tmp_path / "out" / JSON_NAME
    out_manifest = tmp_path / "out" / MANIFEST_NAME

    assert result.json_path == out_json
    assert result.manifest_path == out_manifest
    assert result.version == "1.0.0"
    assert out_json.read_bytes() == SOURCE_JSON.read_bytes()

    source = _read_json(SOURCE_JSON)
    manifest = _read_json(out_manifest)
    assert manifest["sha256"] == hashlib.sha256(out_json.read_bytes()).hexdigest()
    assert result.sha256 == manifest["sha256"]
    assert manifest["taxonomy_version"] == source["taxonomy_version"] == "1.0.0"
    assert manifest["ownership"] == "laravel"
    assert manifest["baseline"]["laravel_commit"] == ("3ef5047e39e21ffe109ae8fcff92845dd6cc5858")
    assert "ownership" not in source and "baseline" not in source


def test_export_is_idempotent(tmp_path: Path) -> None:
    out = tmp_path / "out"
    first = export_snapshot(out)
    first_json = (out / JSON_NAME).read_bytes()
    first_manifest = (out / MANIFEST_NAME).read_bytes()

    second = export_snapshot(out)
    assert second.sha256 == first.sha256
    assert second.version == first.version
    assert (out / JSON_NAME).read_bytes() == first_json
    assert (out / MANIFEST_NAME).read_bytes() == first_manifest


def test_export_refuses_to_clobber_without_force(tmp_path: Path) -> None:
    out = tmp_path / "out"
    export_snapshot(out)
    (out / JSON_NAME).write_text("{}", encoding="utf-8")

    with pytest.raises(ExportError):
        export_snapshot(out)

    forced = export_snapshot(out, force=True)
    assert (out / JSON_NAME).read_bytes() == SOURCE_JSON.read_bytes()
    assert forced.sha256 == hashlib.sha256(SOURCE_JSON.read_bytes()).hexdigest()


def test_export_refusal_does_not_partially_write(tmp_path: Path) -> None:
    out = tmp_path / "out"
    out.mkdir()
    (out / MANIFEST_NAME).write_text("{}\n", encoding="utf-8")

    with pytest.raises(ExportError):
        export_snapshot(out)

    assert not (out / JSON_NAME).exists()
    assert (out / MANIFEST_NAME).read_text(encoding="utf-8") == "{}\n"


def test_export_fails_closed_on_tampered_source(tmp_path: Path) -> None:
    taxonomy, manifest = _copy_sources(tmp_path)
    bad = bytearray(taxonomy.read_bytes())
    bad[0] = ord("[") if bad[0] != ord("[") else ord("]")
    taxonomy.write_bytes(bytes(bad))

    with pytest.raises(TaxonomyIntegrityError):
        export_snapshot(tmp_path / "out", taxonomy_path=taxonomy, manifest_path=manifest)


def test_ownership_flip_requires_g1_gate(tmp_path: Path) -> None:
    out = tmp_path / "out"
    export_snapshot(out)
    manifest_path = out / MANIFEST_NAME
    json_bytes = (out / JSON_NAME).read_bytes()
    before = manifest_path.read_bytes()

    with pytest.raises(ExportError):
        transfer_ownership(manifest_path, gate_g1_approved=False)
    assert manifest_path.read_bytes() == before

    updated = transfer_ownership(manifest_path, gate_g1_approved=True)
    after = _read_json(manifest_path)
    assert updated["ownership"] == after["ownership"] == "skinfit-ai"
    assert after["sha256"] == hashlib.sha256(json_bytes).hexdigest()
    assert after["taxonomy_version"] == "1.0.0"
    assert after["baseline"] == _read_json(SOURCE_MANIFEST)["baseline"]
    # The checksummed JSON is untouched; ownership/baseline stay out of it.
    assert (out / JSON_NAME).read_bytes() == json_bytes
    data = _read_json(out / JSON_NAME)
    assert "ownership" not in data and "baseline" not in data


def test_ownership_transfer_is_idempotent(tmp_path: Path) -> None:
    out = tmp_path / "out"
    export_snapshot(out)
    manifest_path = out / MANIFEST_NAME
    transfer_ownership(manifest_path, gate_g1_approved=True)
    once = manifest_path.read_bytes()
    twice = transfer_ownership(manifest_path, gate_g1_approved=True)
    assert manifest_path.read_bytes() == once
    assert twice["ownership"] == "skinfit-ai"


def test_ownership_transfer_rejects_checksum_mismatch(tmp_path: Path) -> None:
    out = tmp_path / "out"
    export_snapshot(out)
    manifest_path = out / MANIFEST_NAME
    before = manifest_path.read_bytes()
    (out / JSON_NAME).write_text("{}", encoding="utf-8")

    with pytest.raises(TaxonomyIntegrityError):
        transfer_ownership(manifest_path, gate_g1_approved=True)

    assert manifest_path.read_bytes() == before


def test_cli_export_writes_snapshot(tmp_path: Path) -> None:
    out = tmp_path / "cli-out"
    proc = subprocess.run(
        [sys.executable, "-m", "skinfit_ai.taxonomy.export", "--out", str(out)],
        capture_output=True,
        text=True,
        check=True,
    )
    payload = json.loads(proc.stdout)
    assert payload["version"] == "1.0.0"
    assert payload["sha256"] == hashlib.sha256(SOURCE_JSON.read_bytes()).hexdigest()
    assert (out / JSON_NAME).read_bytes() == SOURCE_JSON.read_bytes()
    assert (out / MANIFEST_NAME).is_file()
