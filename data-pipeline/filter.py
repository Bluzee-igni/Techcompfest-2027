"""Reusable dataset-agnostic filtering helpers."""

import json
from collections.abc import Callable
from pathlib import Path


def load_json(path: str | Path) -> list[dict]:
    """Load a JSON list from disk."""
    with Path(path).open("r", encoding="utf-8") as f:
        return json.load(f)


def save_json(data: list[dict], path: str | Path) -> None:
    """Save a JSON list to disk, creating parent directories if needed."""
    target = Path(path)
    target.parent.mkdir(parents=True, exist_ok=True)
    with target.open("w", encoding="utf-8") as f:
        json.dump(data, f, indent=2, ensure_ascii=False)


def default_rejection_record(item: dict, reason: str) -> dict:
    """Build a traceable rejection record preserving source identity and reason."""
    category = item.get("category") or {}
    return {
        "id": item.get("id"),
        "title": item.get("title"),
        "url": item.get("url"),
        "product_type": item.get("product_type"),
        "category_name": category.get("name"),
        "category_full_path": category.get("full_path"),
        "rejection_reason": reason,
    }


def filter_items(
    items: list[dict],
    predicate: Callable[[dict], tuple[bool, str | None]],
    rejection_builder: Callable[[dict, str], dict] = default_rejection_record,
) -> tuple[list[dict], list[dict]]:
    """Split items into (accepted, rejected) using a dataset-provided predicate."""
    accepted: list[dict] = []
    rejected: list[dict] = []

    for item in items:
        keep, reason = predicate(item)
        if keep:
            accepted.append(item)
        else:
            rejected.append(rejection_builder(item, reason or "Rejected"))

    return accepted, rejected
