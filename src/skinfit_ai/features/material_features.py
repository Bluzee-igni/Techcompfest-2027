"""Deterministic material feature extraction for ranking (Stage 4).

Candidate and preference materials are resolved through the Stage 2 taxonomy:
inline canonical values win, otherwise the raw label is normalized. Only
*resolved* normalizations contribute matching terms — unknown or ambiguous
terms never count as a match. No feature is derived from absent data.
"""

from __future__ import annotations

from dataclasses import dataclass

from skinfit_ai.schemas.rank import CandidateInput, MaterialInput, PreferenceInput
from skinfit_ai.taxonomy.normalizer import normalize_material, normalize_material_list
from skinfit_ai.taxonomy.registry import TaxonomyRegistry, default_registry
from skinfit_ai.taxonomy.text import clean_material_text


@dataclass(frozen=True, slots=True)
class ResolvedMaterial:
    """Per-material resolved evidence for one candidate row (Stage 7 scoring)."""

    terms: frozenset[str]
    percentage: float | None
    contact_likelihood: str | None


@dataclass(frozen=True, slots=True)
class CandidateMaterialFeatures:
    """Resolved material evidence for one candidate."""

    terms: frozenset[str]
    known_count: int
    unknown_count: int
    has_missing_materials: bool
    materials: tuple[ResolvedMaterial, ...] = ()


@dataclass(frozen=True, slots=True)
class PreferenceFeatures:
    """Resolved preferred/avoided canonical terms (canonical + base fiber)."""

    preferred_terms: frozenset[str]
    avoided_terms: frozenset[str]


def _resolve_material(
    material: MaterialInput, registry: TaxonomyRegistry
) -> tuple[str | None, str | None]:
    """Return (canonical, base_fiber) for one material, or (None, None) if unresolved."""
    inline = material.canonical_material
    if inline is not None and inline.strip():
        canonical = clean_material_text(inline)
        if material.base_fiber is not None and material.base_fiber.strip():
            return canonical, clean_material_text(material.base_fiber)
        return canonical, normalize_material(canonical, registry).base_fiber
    result = normalize_material(material.raw_label, registry)
    if result.canonical_material is None:
        return None, None
    return result.canonical_material, result.base_fiber


def candidate_material_features(
    candidate: CandidateInput, registry: TaxonomyRegistry | None = None
) -> CandidateMaterialFeatures:
    """Extract resolved material terms and known/unknown counts for a candidate."""
    reg = registry if registry is not None else default_registry()
    if not candidate.materials:
        return CandidateMaterialFeatures(
            terms=frozenset(), known_count=0, unknown_count=0, has_missing_materials=True
        )
    terms: set[str] = set()
    known = 0
    unknown = 0
    resolved_rows: list[ResolvedMaterial] = []
    for material in candidate.materials:
        canonical, base = _resolve_material(material, reg)
        if canonical is None:
            unknown += 1
            resolved_rows.append(
                ResolvedMaterial(
                    terms=frozenset(),
                    percentage=material.percentage,
                    contact_likelihood=material.contact_likelihood,
                )
            )
            continue
        known += 1
        row_terms = {canonical}
        if base is not None:
            row_terms.add(base)
        terms.update(row_terms)
        resolved_rows.append(
            ResolvedMaterial(
                terms=frozenset(row_terms),
                percentage=material.percentage,
                contact_likelihood=material.contact_likelihood,
            )
        )
    return CandidateMaterialFeatures(
        terms=frozenset(terms),
        known_count=known,
        unknown_count=unknown,
        has_missing_materials=False,
        materials=tuple(resolved_rows),
    )


def resolved_terms_for_values(
    raw_terms: list[str], registry: TaxonomyRegistry | None = None
) -> frozenset[str]:
    """Resolve raw attribute values to canonical matching terms (public helper)."""
    reg = registry if registry is not None else default_registry()
    return _resolved_terms(raw_terms, reg)


def _resolved_terms(raw_terms: list[str], registry: TaxonomyRegistry) -> frozenset[str]:
    result = normalize_material_list(raw_terms, registry)
    terms: set[str] = set()
    for item in result.items:
        if item.normalization_status == "resolved" and item.canonical_material is not None:
            terms.add(item.canonical_material)
            if item.base_fiber is not None:
                terms.add(item.base_fiber)
    return frozenset(terms)


def preference_features(
    preferences: PreferenceInput | None, registry: TaxonomyRegistry | None = None
) -> PreferenceFeatures:
    """Resolve raw preferred/avoided material terms to canonical matching terms."""
    if preferences is None:
        return PreferenceFeatures(preferred_terms=frozenset(), avoided_terms=frozenset())
    reg = registry if registry is not None else default_registry()
    return PreferenceFeatures(
        preferred_terms=_resolved_terms(preferences.preferred_materials, reg),
        avoided_terms=_resolved_terms(preferences.avoided_materials, reg),
    )
