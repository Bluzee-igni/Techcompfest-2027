"""Versioned, checksummed, immutable taxonomy registry. Fail-closed: no fallback on any error."""

from __future__ import annotations

import functools
import hashlib
import json
from collections.abc import Mapping
from dataclasses import dataclass
from pathlib import Path
from types import MappingProxyType
from typing import Any

from skinfit_ai.taxonomy.errors import TaxonomyIntegrityError
from skinfit_ai.taxonomy.models import DecompositionSpec

DATA_DIR = Path(__file__).resolve().parent / "data"
DEFAULT_TAXONOMY_PATH = DATA_DIR / "material_taxonomy.json"
DEFAULT_MANIFEST_PATH = DATA_DIR / "material_taxonomy.manifest.json"
MANIFEST_SCHEMA = "skinfit_material_taxonomy_manifest_v1"

_REQUIRED = (
    "taxonomy_version", "canonical_taxonomy", "aliases_en", "aliases_id", "uncertain_terms",
    "uncertain_canonical_decompositions", "non_fiber_materials", "decompositions",
    "material_class_map", "material_classes",
)


@dataclass(frozen=True, slots=True)
class TaxonomyRegistry:
    version: str
    sha256: str
    canonical: frozenset[str]
    aliases_en: Mapping[str, str]
    aliases_id: Mapping[str, str]
    uncertain_terms: Mapping[str, str]
    uncertain_canonical_decompositions: frozenset[str]
    non_fiber_materials: frozenset[str]
    decompositions: Mapping[str, DecompositionSpec]
    material_class_map: Mapping[str, str]
    material_classes: frozenset[str]


def compute_sha256(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def _fail(message: str) -> TaxonomyIntegrityError:
    return TaxonomyIntegrityError(message)


def registry_from_data(data: Mapping[str, Any], *, sha256: str) -> TaxonomyRegistry:
    """Validate every structural invariant and build an immutable registry."""
    missing = [k for k in _REQUIRED if k not in data]
    if missing:
        raise _fail(f"taxonomy missing sections: {missing}")
    try:
        canonical = frozenset(data["canonical_taxonomy"])
        aliases_en = dict(data["aliases_en"])
        aliases_id = dict(data["aliases_id"])
        uncertain = dict(data["uncertain_terms"])
        unc_decomp = frozenset(data["uncertain_canonical_decompositions"])
        non_fiber = frozenset(data["non_fiber_materials"])
        class_map = dict(data["material_class_map"])
        classes = frozenset(data["material_classes"])
        decomps = {k: DecompositionSpec(**v) for k, v in dict(data["decompositions"]).items()}
    except (TypeError, ValueError) as exc:
        raise _fail(f"taxonomy sections have invalid types: {exc}") from exc

    if canonical & aliases_en.keys():
        raise _fail("canonical and aliases_en overlap")
    if canonical & aliases_id.keys():
        raise _fail("canonical and aliases_id overlap")
    if aliases_en.keys() & aliases_id.keys():
        raise _fail("aliases_en and aliases_id overlap")
    if canonical & uncertain.keys():
        raise _fail("canonical and uncertain_terms overlap")
    if (aliases_en.keys() | aliases_id.keys()) & uncertain.keys():
        raise _fail("aliases and uncertain_terms overlap")
    for name, aliases in (("aliases_en", aliases_en), ("aliases_id", aliases_id)):
        unknown = {t for t in aliases.values() if t not in canonical}
        if unknown:
            raise _fail(f"{name} targets not in canonical: {sorted(unknown)}")
    if not unc_decomp <= canonical:
        raise _fail("uncertain_canonical_decompositions not subset of canonical")
    if not non_fiber <= canonical:
        raise _fail("non_fiber_materials not subset of canonical")
    if set(class_map) != canonical | uncertain.keys():
        raise _fail("material_class_map keys must equal canonical + uncertain_terms")
    if not set(class_map.values()) <= classes:
        raise _fail("material_class_map has a class outside material_classes")
    for term in non_fiber:
        if class_map[term] == "fiber":
            raise _fail(f"non-fiber material {term!r} classified as fiber")
    if decomps.keys() & (non_fiber | unc_decomp):
        raise _fail("decompositions overlap non-fiber or uncertain decompositions")
    for term, spec in decomps.items():
        if term not in canonical:
            raise _fail(f"decomposition {term!r} not canonical")
        if spec.base_fiber is None or spec.base_fiber not in canonical:
            raise _fail(f"decomposition {term!r} has unknown base_fiber {spec.base_fiber!r}")
        if class_map[spec.base_fiber] != "fiber":
            raise _fail(f"decomposition {term!r} base_fiber is not a fiber")

    return TaxonomyRegistry(
        version=str(data["taxonomy_version"]),
        sha256=sha256,
        canonical=canonical,
        aliases_en=MappingProxyType(aliases_en),
        aliases_id=MappingProxyType(aliases_id),
        uncertain_terms=MappingProxyType(uncertain),
        uncertain_canonical_decompositions=unc_decomp,
        non_fiber_materials=non_fiber,
        decompositions=MappingProxyType(decomps),
        material_class_map=MappingProxyType(class_map),
        material_classes=classes,
    )


def load_taxonomy(path: Path | None = None, manifest_path: Path | None = None) -> TaxonomyRegistry:
    json_path = path or DEFAULT_TAXONOMY_PATH
    man_path = manifest_path or DEFAULT_MANIFEST_PATH
    try:
        raw = json_path.read_bytes()
        manifest = json.loads(man_path.read_bytes())
        if manifest.get("manifest_schema") != MANIFEST_SCHEMA:
            raise _fail("unsupported manifest schema")
        digest = compute_sha256(raw)
        if manifest.get("sha256") != digest:
            raise _fail("taxonomy checksum mismatch")
        data = json.loads(raw)
        if manifest.get("taxonomy_version") != data.get("taxonomy_version"):
            raise _fail("taxonomy version mismatch between manifest and data")
    except TaxonomyIntegrityError:
        raise
    except (OSError, ValueError, AttributeError, TypeError) as exc:
        raise _fail(f"cannot load taxonomy: {exc}") from exc
    return registry_from_data(data, sha256=digest)


@functools.cache
def default_registry() -> TaxonomyRegistry:
    return load_taxonomy()
