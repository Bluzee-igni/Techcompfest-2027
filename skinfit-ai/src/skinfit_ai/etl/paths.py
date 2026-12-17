"""Dataset and repository path resolution for SkinFit offline ETL modules."""

from __future__ import annotations

import os
from pathlib import Path

ETL_DIR = Path(__file__).resolve().parent
PACKAGE_ROOT = ETL_DIR.parent
SRC_ROOT = PACKAGE_ROOT.parent
SKINFIT_ROOT = SRC_ROOT.parent
WORKSPACE_ROOT = SKINFIT_ROOT.parent


def resolve_datasets_root() -> Path:
    """Resolve the datasets directory without copying 555 MB raw files into skinfit-ai.

    Priority:
    1. ``SKINFIT_DATASETS_DIR`` environment variable (if set).
    2. ``SKINFIT_LARAVEL_REPO/storage/app/datasets`` (if set and present).
    3. ``<skinfit-ai>/storage/app/datasets`` (if datasets are placed locally).
    4. Sibling ``../Techcompfest-2027/storage/app/datasets`` (standard workspace layout).
    5. Fallback ``<skinfit-ai>/storage/app/datasets``.
    """
    explicit = os.environ.get("SKINFIT_DATASETS_DIR")
    if explicit:
        return Path(explicit).expanduser().resolve()

    laravel_repo = os.environ.get("SKINFIT_LARAVEL_REPO")
    if laravel_repo:
        candidate = Path(laravel_repo).expanduser().resolve() / "storage" / "app" / "datasets"
        if candidate.exists():
            return candidate

    local_datasets = SKINFIT_ROOT / "storage" / "app" / "datasets"
    if local_datasets.exists():
        return local_datasets

    sibling_datasets = WORKSPACE_ROOT / "Techcompfest-2027" / "storage" / "app" / "datasets"
    if sibling_datasets.exists():
        return sibling_datasets

    return local_datasets
