"""Component match-key construction and intersection — parity port of V2MaterialMatcher."""

from __future__ import annotations

from collections.abc import Sequence

from skinfit_ai.taxonomy.text import ascii_lower, php_empty, php_scalar_to_str


def component_match_keys(
    base_fiber: object,
    canonical_material: object,
    material_class: object,
) -> tuple[str, ...]:
    """Build ordered, deduplicated match keys `(base_fiber, canonical_material, material_class)`.

    Mirrors V2MaterialMatcher::componentMatchKeys():
    - skips PHP `empty()` values (`None`, `""`, `"0"`, `0`, `False`, empty containers)
    - casts remaining values with PHP `(string)` and `strtolower()` (ASCII-only)
    - deduplicates preserving first-occurrence order
    """
    keys: list[str] = []
    for raw in (base_fiber, canonical_material, material_class):
        if php_empty(raw):
            continue
        lowered = ascii_lower(php_scalar_to_str(raw))
        if lowered not in keys:
            keys.append(lowered)
    return tuple(keys)


def terms_match_keys(terms: Sequence[str], keys: Sequence[str]) -> bool:
    """Return True if any ASCII-lowercased preference term intersects component match keys."""
    if not terms or not keys:
        return False
    lowered_terms = {ascii_lower(t) for t in terms}
    return any(k in lowered_terms for k in keys)
