"""Reusable dataset-agnostic normalization helpers."""

import re
from collections.abc import Callable


def map_value(
    raw_value: str | None,
    mapping: dict[str, str],
    default: str = "unknown",
    case_sensitive: bool = False,
) -> str:
    """Map a raw scalar string using an explicit dictionary."""
    if not raw_value:
        return default
    cleaned = str(raw_value).strip()
    key = cleaned if case_sensitive else cleaned.lower()
    return mapping.get(key, default)


def normalize_list_tokens(
    raw_value: str | None,
    mapping: dict[str, str],
    separators: str = r"[,/]+",
) -> list[str]:
    """Split a delimited string and map each unique token explicitly."""
    if not raw_value:
        return []
    result: list[str] = []
    for token in re.split(separators, str(raw_value)):
        mapped = mapping.get(token.strip().lower())
        if mapped and mapped not in result:
            result.append(mapped)
    return result


def normalize_colors_from_variants(
    variants: list[dict],
    family_map: dict[str, str],
    default_family: str = "other",
) -> tuple[list[str], list[str]]:
    """Extract unique color names and mapped color families from product variants."""
    colors: list[str] = []
    families: list[str] = []
    seen_colors: set[str] = set()
    seen_families: set[str] = set()

    for variant in variants or []:
        options = variant.get("options") or {}
        for opt_key, opt_val in options.items():
            if opt_key.lower() == "color" and opt_val:
                cleaned = " ".join(str(opt_val).strip().split()).title()
                if cleaned not in seen_colors:
                    seen_colors.add(cleaned)
                    colors.append(cleaned)
                fam = family_map.get(cleaned.lower(), default_family)
                if fam not in seen_families:
                    seen_families.add(fam)
                    families.append(fam)

    return colors, families


def extract_composition(text: str | None, pattern: re.Pattern[str]) -> str | None:
    """Extract explicit percentage fiber composition matching the given regex."""
    if not text:
        return None
    matches = [m.group(0).strip() for m in pattern.finditer(text)]
    if not matches:
        return None
    return ", ".join(dict.fromkeys(matches))


def normalize_items(
    items: list[dict],
    transform_fn: Callable[[dict], dict],
) -> list[dict]:
    """Apply a dataset-specific normalization transform to each item."""
    return [transform_fn(item) for item in items]
