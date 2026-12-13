"""Registry loading, invariants (AC-02), tamper detection (AC-03) and fail-closed loading (AC-53)."""

from __future__ import annotations

import copy
import json
import shutil
from collections.abc import Callable
from pathlib import Path
from typing import Any

import pytest

from skinfit_ai.taxonomy.errors import TaxonomyIntegrityError
from skinfit_ai.taxonomy.registry import (
    TaxonomyRegistry,
    compute_sha256,
    default_registry,
    load_taxonomy,
    registry_from_data,
)
from tests.taxonomy.helpers import DATA_DIR


def _good() -> dict[str, Any]:
    return json.loads((DATA_DIR / "material_taxonomy.json").read_bytes())  # type: ignore[no-any-return]


def test_default_registry_loads_with_expected_shape() -> None:
    reg = default_registry()
    assert reg.version == "1.0.0"
    assert len(reg.canonical) == 50
    assert len(reg.aliases_en) == 24 and len(reg.aliases_id) == 8
    assert reg.sha256 == compute_sha256((DATA_DIR / "material_taxonomy.json").read_bytes())
    assert default_registry() is reg


def _m_alias_collision(d: dict[str, Any]) -> None:
    d["aliases_en"]["cotton"] = "linen"


def _m_alias_id_collision(d: dict[str, Any]) -> None:
    d["aliases_id"]["cotton"] = "linen"


def _m_en_id_overlap(d: dict[str, Any]) -> None:
    d["aliases_id"]["spandex"] = "elastane"


def _m_uncertain_in_canonical(d: dict[str, Any]) -> None:
    d["canonical_taxonomy"].append("tencel")


def _m_alias_target_unknown(d: dict[str, Any]) -> None:
    d["aliases_en"]["foo"] = "not-a-material"


def _m_base_fiber_not_fiber(d: dict[str, Any]) -> None:
    d["decompositions"]["recycled nylon"]["base_fiber"] = "leather"


def _m_base_fiber_unknown(d: dict[str, Any]) -> None:
    d["decompositions"]["merino wool"]["base_fiber"] = "ghost"


def _m_non_fiber_not_canonical(d: dict[str, Any]) -> None:
    d["non_fiber_materials"].append("ghost")


def _m_non_fiber_is_fiber_class(d: dict[str, Any]) -> None:
    d["non_fiber_materials"].append("cotton")


def _m_uncertain_decomp_not_canonical(d: dict[str, Any]) -> None:
    d["uncertain_canonical_decompositions"].append("ghost")


def _m_class_map_missing_key(d: dict[str, Any]) -> None:
    del d["material_class_map"]["cotton"]


def _m_class_map_bad_class(d: dict[str, Any]) -> None:
    d["material_class_map"]["cotton"] = "bogus"


def _m_decomp_overlaps_non_fiber(d: dict[str, Any]) -> None:
    d["decompositions"]["leather"] = {
        "base_fiber": "cotton",
        "sourcing_modifier": None,
        "treatment_modifier": None,
        "fiber_variant_modifier": None,
    }


def _m_missing_section(d: dict[str, Any]) -> None:
    del d["aliases_id"]


MUTATIONS: list[Callable[[dict[str, Any]], None]] = [
    _m_alias_collision, _m_alias_id_collision, _m_en_id_overlap, _m_uncertain_in_canonical,
    _m_alias_target_unknown, _m_base_fiber_not_fiber, _m_base_fiber_unknown, _m_non_fiber_not_canonical,
    _m_non_fiber_is_fiber_class, _m_uncertain_decomp_not_canonical, _m_class_map_missing_key,
    _m_class_map_bad_class, _m_decomp_overlaps_non_fiber, _m_missing_section,
]


@pytest.mark.parametrize("mutate", MUTATIONS, ids=lambda f: f.__name__)
def test_invariant_violation_rejected(mutate: Callable[[dict[str, Any]], None]) -> None:
    data = copy.deepcopy(_good())
    registry_from_data(copy.deepcopy(data), sha256="x")  # control: unmutated data is valid
    mutate(data)
    with pytest.raises(TaxonomyIntegrityError):
        registry_from_data(data, sha256="x")


def _copy_data(tmp_path: Path) -> tuple[Path, Path]:
    j, m = tmp_path / "material_taxonomy.json", tmp_path / "material_taxonomy.manifest.json"
    shutil.copy(DATA_DIR / "material_taxonomy.json", j)
    shutil.copy(DATA_DIR / "material_taxonomy.manifest.json", m)
    return j, m


def test_untampered_copy_loads(tmp_path: Path) -> None:
    j, m = _copy_data(tmp_path)
    assert load_taxonomy(j, m).sha256 == default_registry().sha256


def test_single_byte_change_is_rejected(tmp_path: Path) -> None:
    j, m = _copy_data(tmp_path)
    raw = bytearray(j.read_bytes())
    raw[raw.index(b"cotton")] ^= 0x01
    j.write_bytes(bytes(raw))
    with pytest.raises(TaxonomyIntegrityError, match="checksum"):
        load_taxonomy(j, m)


def test_version_mismatch_is_rejected(tmp_path: Path) -> None:
    j, m = _copy_data(tmp_path)
    man = json.loads(m.read_text())
    man["taxonomy_version"] = "9.9.9"
    m.write_text(json.dumps(man))
    with pytest.raises(TaxonomyIntegrityError, match="version"):
        load_taxonomy(j, m)


@pytest.mark.parametrize("which", ["json_missing", "manifest_missing", "json_broken", "manifest_broken"])
def test_load_failures_never_fall_back(tmp_path: Path, which: str) -> None:
    j, m = _copy_data(tmp_path)
    if which == "json_missing":
        j.unlink()
    elif which == "manifest_missing":
        m.unlink()
    elif which == "json_broken":
        j.write_bytes(b"{not json")
        man = json.loads(m.read_text())
        man["sha256"] = compute_sha256(b"{not json")
        m.write_text(json.dumps(man))
    else:
        m.write_text("{not json")
    with pytest.raises(TaxonomyIntegrityError):
        load_taxonomy(j, m)


def test_registry_is_immutable() -> None:
    reg: TaxonomyRegistry = default_registry()
    with pytest.raises(AttributeError):
        reg.version = "2.0.0"  # type: ignore[misc]
    with pytest.raises(TypeError):
        reg.aliases_en["x"] = "y"  # type: ignore[index]
    assert isinstance(reg.canonical, frozenset)
