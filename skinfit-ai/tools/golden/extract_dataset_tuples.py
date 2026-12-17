#!/usr/bin/env python3
"""Extract G6 dataset component tuples from the real unified V2 dataset (read-only).

Memory-safe: streams the top-level JSON array object-by-object instead of loading the
~171 MB file at once. Never writes to / modifies the dataset.

Usage:
  SKINFIT_LARAVEL_REPO=/path/to/laravel uv run python tools/golden/extract_dataset_tuples.py
"""

from __future__ import annotations

import argparse
import hashlib
import json
import sys
from collections import Counter
from collections.abc import Iterator
from pathlib import Path
from typing import Any

DATASET_REL = "storage/app/datasets/unified/processed/result_unified_data_v2.json"
FIXTURE_NAME = "dataset_component_tuples.json"

TUPLE_FIELDS = (
    "canonical_material",
    "material_class",
    "base_fiber",
    "sourcing_modifier",
    "treatment_modifier",
    "fiber_variant_modifier",
    "taxonomy_status",
    "decomposition_status",
    "raw_label",
    "class_resolution",
)


def iter_array(path: Path, *, chunk_size: int = 1 << 20) -> Iterator[Any]:
    """Yield each top-level element of a JSON array without loading the whole file."""
    if chunk_size <= 0:
        raise ValueError("chunk_size must be positive")
    decoder = json.JSONDecoder()
    with path.open(encoding="utf-8") as handle:
        buf = ""
        while "[" not in buf:
            chunk = handle.read(chunk_size)
            if not chunk:
                raise ValueError(f"no JSON array in {path}")
            buf += chunk
        buf = buf[buf.index("[") + 1 :]
        while True:
            buf = buf.lstrip()
            if buf.startswith(","):
                buf = buf[1:].lstrip()
            if not buf:
                chunk = handle.read(chunk_size)
                if not chunk:
                    raise ValueError(f"unterminated JSON array in {path}")
                buf += chunk
                continue
            if buf.startswith("]"):
                return
            try:
                obj, end = decoder.raw_decode(buf)
            except json.JSONDecodeError:
                chunk = handle.read(chunk_size)
                if not chunk:
                    raise
                buf += chunk
                continue
            yield obj
            buf = buf[end:]


def sha256_file(path: Path) -> str:
    digest = hashlib.sha256()
    with path.open("rb") as handle:
        for chunk in iter(lambda: handle.read(1 << 20), b""):
            digest.update(chunk)
    return digest.hexdigest()


def summarize(path: Path) -> dict[str, Any]:
    """Return the deterministic dataset summary + unique component tuples (no PHP keys)."""
    records = sections = components = 0
    by_source: Counter[Any] = Counter()
    taxonomy_status: Counter[Any] = Counter()
    decomposition_status: Counter[Any] = Counter()
    class_resolution: Counter[Any] = Counter()
    canonical_material: Counter[Any] = Counter()
    eligibility: Counter[Any] = Counter()
    fragments = 0
    fragment_labels: Counter[Any] = Counter()
    tuples: Counter[tuple[Any, ...]] = Counter()

    for record in iter_array(path):
        records += 1
        by_source[record.get("source_dataset")] += 1
        eligibility[record.get("eligibility", {}).get("material_eligibility")] += 1
        for section in record.get("material_sections", []):
            sections += 1
            raw_fragments = section.get("unmapped_fragments") or []
            fragments += len(raw_fragments)
            for fragment in raw_fragments:
                key = (
                    fragment
                    if isinstance(fragment, str)
                    else json.dumps(fragment, sort_keys=True, ensure_ascii=False)
                )
                fragment_labels[key] += 1
            for material in section.get("materials", []):
                components += 1
                taxonomy_status[material.get("taxonomy_status")] += 1
                decomposition_status[material.get("decomposition_status")] += 1
                canonical_material[material.get("canonical_material")] += 1
                provenance = material.get("provenance") or {}
                class_resolution[provenance.get("class_resolution")] += 1
                key = (
                    material.get("canonical_material"),
                    material.get("material_class"),
                    material.get("base_fiber"),
                    material.get("sourcing_modifier"),
                    material.get("treatment_modifier"),
                    material.get("fiber_variant_modifier"),
                    material.get("taxonomy_status"),
                    material.get("decomposition_status"),
                    provenance.get("raw_label"),
                    provenance.get("class_resolution"),
                )
                tuples[key] += 1

    rows = [
        {**dict(zip(TUPLE_FIELDS, key, strict=True)), "count": count}
        for key, count in sorted(tuples.items(), key=lambda kv: str(kv[0]))
    ]
    header = {
        "generator": "extract_dataset_tuples.py",
        "python_version": sys.version.split()[0],
        "dataset_rel": DATASET_REL,
        "dataset_sha256": sha256_file(path),
        "records": records,
        "sections": sections,
        "components": components,
        "by_source": dict(sorted(by_source.items(), key=lambda kv: str(kv[0]))),
        "taxonomy_status": dict(sorted(taxonomy_status.items(), key=lambda kv: str(kv[0]))),
        "decomposition_status": dict(
            sorted(decomposition_status.items(), key=lambda kv: str(kv[0]))
        ),
        "class_resolution": dict(sorted(class_resolution.items(), key=lambda kv: str(kv[0]))),
        "canonical_material_counts": dict(
            sorted(canonical_material.items(), key=lambda kv: str(kv[0]))
        ),
        "eligibility": dict(sorted(eligibility.items(), key=lambda kv: str(kv[0]))),
        "unmapped_fragments_total": fragments,
        "unmapped_fragments_unique": len(fragment_labels),
        "unique_tuples": len(rows),
    }
    return {"header": header, "tuples": rows}


def add_php_match_keys(repo: Path, body: dict[str, Any]) -> None:
    """Attach V2MaterialMatcher::componentMatchKeys output to every unique tuple."""
    sys.path.insert(0, str(Path(__file__).resolve().parent))
    import common  # noqa: PLC0415  (dev-only sibling tool)

    payload = [
        {
            "base_fiber": row["base_fiber"],
            "canonical_material": row["canonical_material"],
            "material_class": row["material_class"],
        }
        for row in body["tuples"]
    ]
    keys = common.run_php(repo, "match_keys", payload)
    for row, key_list in zip(body["tuples"], keys, strict=True):
        row["php_match_keys"] = key_list


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--repo", type=Path, default=None, help="Laravel checkout (read-only)")
    args = parser.parse_args()

    sys.path.insert(0, str(Path(__file__).resolve().parent))
    import common  # noqa: PLC0415

    repo = args.repo or common.laravel_repo()
    common.verify_baseline(repo)
    body = summarize(repo / DATASET_REL)
    header = common.header(repo, "extract_dataset_tuples.py", php=True)
    body["header"] = {**header, **body["header"]}
    add_php_match_keys(repo, body)
    common.write_fixture(FIXTURE_NAME, body)
    print(f"generated: {FIXTURE_NAME} ({body['header']['records']} records)")


if __name__ == "__main__":
    main()
