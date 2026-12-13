"""Shared helpers for golden generation (dev-only; not part of the skinfit_ai package)."""

from __future__ import annotations

import json
import os
import subprocess
import sys
from pathlib import Path
from typing import Any

REPO_ROOT = Path(__file__).resolve().parents[2]
FIXTURES = REPO_ROOT / "tests" / "fixtures" / "golden"
DATA_DIR = REPO_ROOT / "src" / "skinfit_ai" / "taxonomy" / "data"
PHP_RUNNER = Path(__file__).resolve().parent / "php_runner.php"

BASELINE: dict[str, Any] = {
    "laravel_branch": "feat/data-normalization",
    "laravel_commit": "3ef5047e39e21ffe109ae8fcff92845dd6cc5858",
    "source_blobs": {
        "config/material_aliases.php": "89e694c202f61e643c0916ea14a2c45a15e480e6",
        "data-pipeline/mappings.py": "fcc5476229e73db9a1a60dcad3b66aefb84c0f15",
        "app/Services/Normalization/MaterialTextNormalizer.php": "c771734c94147bb2ba5be6e04502bc2527ae5a49",
        "app/Services/Recommendation/V2/V2MaterialMatcher.php": "9ff31b504304dc3e13a86afd92651f4e99637088",
    },
}

MAPPINGS_SCRIPT = r"""
import json, sys
sys.dont_write_bytecode = True
repo, op = sys.argv[1], sys.argv[2]
sys.path.insert(0, repo + "/data-pipeline")
import mappings as m
payload = json.load(sys.stdin)
if op == "dump":
    out = {
        "CANONICAL_FIBER_TAXONOMY": sorted(m.CANONICAL_FIBER_TAXONOMY),
        "FIBER_ALIAS_MAP": m.FIBER_ALIAS_MAP,
        "UNCERTAIN_FIBER_TERMS": m.UNCERTAIN_FIBER_TERMS,
        "MATERIAL_CLASS_MAP": m.MATERIAL_CLASS_MAP,
        "MATERIAL_CLASS_VALUES": list(m.MATERIAL_CLASS_VALUES),
        "FIBER_DECOMPOSITION_MAP": m.FIBER_DECOMPOSITION_MAP,
        "UNCERTAIN_CANONICAL_DECOMPOSITIONS": m.UNCERTAIN_CANONICAL_DECOMPOSITIONS,
        "NON_FIBER_CANONICAL_MATERIALS": m.NON_FIBER_CANONICAL_MATERIALS,
    }
elif op == "decompose":
    out = [m.decompose_canonical_fiber(x) for x in payload]
else:
    raise SystemExit("unknown op")
print(json.dumps(out))
"""


def laravel_repo() -> Path:
    value = os.environ.get("SKINFIT_LARAVEL_REPO")
    if not value:
        raise SystemExit("Set SKINFIT_LARAVEL_REPO to the Laravel checkout (read-only use).")
    return Path(value)


def _git(repo: Path, *args: str) -> str:
    return subprocess.run(
        ["git", "-C", str(repo), *args], check=True, capture_output=True, text=True
    ).stdout.strip()


def verify_baseline(repo: Path) -> None:
    """Refuse to generate anything unless Laravel sources equal the recorded baseline blobs."""
    commit = _git(repo, "rev-parse", "HEAD")
    if commit != BASELINE["laravel_commit"]:
        raise SystemExit(f"Laravel HEAD {commit} != baseline {BASELINE['laravel_commit']}")
    for rel, blob in BASELINE["source_blobs"].items():
        working = _git(repo, "hash-object", rel)
        if working != blob:
            raise SystemExit(f"{rel}: working blob {working} != baseline {blob}")


def run_php(repo: Path, op: str, payload: Any) -> Any:
    proc = subprocess.run(
        ["php", str(PHP_RUNNER), f"--repo={repo}", f"--op={op}"],
        input=json.dumps(payload),
        capture_output=True,
        text=True,
        check=True,
    )
    return json.loads(proc.stdout)


def run_mappings(repo: Path, op: str, payload: Any) -> Any:
    proc = subprocess.run(
        [sys.executable, "-B", "-c", MAPPINGS_SCRIPT, str(repo), op],
        input=json.dumps(payload),
        capture_output=True,
        text=True,
        check=True,
    )
    return json.loads(proc.stdout)


def header(repo: Path, generator: str, *, php: bool) -> dict[str, Any]:
    head: dict[str, Any] = {
        "generator": generator,
        "python_version": sys.version.split()[0],
        **BASELINE,
    }
    if php:
        head["php_version"] = run_php(repo, "version", None)
    return head


def write_fixture(name: str, body: dict[str, Any]) -> None:
    FIXTURES.mkdir(parents=True, exist_ok=True)
    text = json.dumps(body, indent=1, ensure_ascii=True) + "\n"
    (FIXTURES / name).write_text(text, encoding="utf-8")


def read_fixture(name: str) -> dict[str, Any]:
    data: dict[str, Any] = json.loads((FIXTURES / name).read_text(encoding="utf-8"))
    return data


def taxonomy_bytes(inventory: dict[str, Any], version: str = "1.0.0") -> bytes:
    """Build the canonical taxonomy JSON bytes from the frozen Laravel inventory (G1)."""
    cfg = inventory["config"]
    maps = inventory["mappings"]

    # Cross-source consistency: runtime PHP config and offline mappings.py must agree.
    checks = {
        "canonical": set(cfg["canonical_taxonomy"]) == set(maps["CANONICAL_FIBER_TAXONOMY"]),
        "aliases_en": cfg["aliases"] == maps["FIBER_ALIAS_MAP"],
        "uncertain_terms": set(cfg["uncertain_terms"]) == set(maps["UNCERTAIN_FIBER_TERMS"]),
        "decompositions": cfg["decompositions"] == maps["FIBER_DECOMPOSITION_MAP"],
        "non_fiber": set(cfg["non_fiber_materials"]) == set(maps["NON_FIBER_CANONICAL_MATERIALS"]),
        "uncertain_decomp": set(cfg["uncertain_canonical_decompositions"])
        == set(maps["UNCERTAIN_CANONICAL_DECOMPOSITIONS"]),
    }
    bad = [k for k, ok in checks.items() if not ok]
    if bad:
        raise SystemExit(f"Laravel config and mappings.py disagree on: {bad}")

    data = {
        "schema_version": "skinfit_material_taxonomy",
        "taxonomy_version": version,
        "canonical_taxonomy": sorted(cfg["canonical_taxonomy"]),
        "aliases_en": cfg["aliases"],
        "aliases_id": cfg["indonesian_aliases"],
        "uncertain_terms": cfg["uncertain_terms"],
        "uncertain_canonical_decompositions": sorted(cfg["uncertain_canonical_decompositions"]),
        "non_fiber_materials": sorted(cfg["non_fiber_materials"]),
        "decompositions": cfg["decompositions"],
        "material_class_map": maps["MATERIAL_CLASS_MAP"],
        "material_classes": sorted(maps["MATERIAL_CLASS_VALUES"]),
        # Documentary only (Stage 10 collision audit in mappings.py); not used by any logic.
        "collision_excluded_terms": {
            "lycra": "intra-record collision with 'elastane' on asos_121184336",
            "lycra elastane": "intra-record collision with 'elastane' on asos_121184336",
            "elastic": "intra-record collision with 'elastane' on asos_128138941",
        },
    }
    return (json.dumps(data, indent=2, sort_keys=True, ensure_ascii=False) + "\n").encode("utf-8")
