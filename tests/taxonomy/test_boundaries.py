"""Architecture boundary checks (AC-51): no DB/ORM or fuzzy deps may creep in."""

from __future__ import annotations

import re
import tomllib

from tests.taxonomy.helpers import REPO_ROOT

PYPROJECT = REPO_ROOT / "pyproject.toml"
UV_LOCK = REPO_ROOT / "uv.lock"
SRC = REPO_ROOT / "src" / "skinfit_ai"

EXPECTED_RUNTIME_DEPS = {"fastapi", "pydantic", "pydantic-settings", "uvicorn"}
FORBIDDEN = {
    "sqlalchemy",
    "pymysql",
    "mysqlclient",
    "psycopg",
    "psycopg2",
    "asyncpg",
    "rapidfuzz",
    "thefuzz",
}


def _normalize(name: str) -> str:
    return re.split(r"[\[<>=!~; ]", name.strip(), maxsplit=1)[0].lower()


def _is_forbidden(name: str) -> bool:
    lowered = name.lower()
    return any(
        lowered == base or lowered.startswith(f"{base}-") or lowered.startswith(f"{base}.")
        for base in FORBIDDEN
    )


def test_runtime_dependencies_unchanged() -> None:
    data = tomllib.loads(PYPROJECT.read_text(encoding="utf-8"))
    deps = {_normalize(d) for d in data["project"]["dependencies"]}
    assert deps == EXPECTED_RUNTIME_DEPS
    assert not any(_is_forbidden(dep) for dep in deps)


def test_uv_lock_has_no_database_or_fuzzy_packages() -> None:
    lock = tomllib.loads(UV_LOCK.read_text(encoding="utf-8"))
    names = {str(pkg["name"]).lower() for pkg in lock.get("package", [])}
    offending = sorted(name for name in names if _is_forbidden(name))
    assert offending == [], f"forbidden packages in uv.lock: {offending}"


def test_source_does_not_import_database_or_fuzzy_libraries() -> None:
    pattern = re.compile(
        r"^\s*(?:import|from)\s+(" + "|".join(sorted(FORBIDDEN)) + r")\b", re.MULTILINE
    )
    offenders = [
        str(path.relative_to(REPO_ROOT))
        for path in SRC.rglob("*.py")
        if pattern.search(path.read_text(encoding="utf-8"))
    ]
    assert offenders == []


def test_package_does_not_import_dev_only_tools() -> None:
    pattern = re.compile(r"^\s*(?:import|from)\s+tools\b", re.MULTILINE)
    offenders = [
        str(path.relative_to(REPO_ROOT))
        for path in SRC.rglob("*.py")
        if pattern.search(path.read_text(encoding="utf-8"))
    ]
    assert offenders == []
