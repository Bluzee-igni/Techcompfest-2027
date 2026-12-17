"""Offline catalog component decomposer — parity port of data-pipeline/mappings.py."""

from __future__ import annotations

from skinfit_ai.taxonomy.models import Decomposition, TaxonomyStatus
from skinfit_ai.taxonomy.registry import TaxonomyRegistry, default_registry


def normalize_material_lookup_key(raw_text: str) -> str:
    """Normalize whitespace, case, and trademark symbols (™, ®) like mappings.py.

    Note: Unlike MaterialTextNormalizer (which folds only ASCII whitespace via PCRE `/\\s+/`),
    offline catalog extraction uses Python `str.split()` (Unicode whitespace) and `str.lower()`.
    """
    cleaned = raw_text.replace("\u2122", "").replace("\u00ae", "")
    return " ".join(cleaned.split()).strip().lower()


def _decompose_resolved(
    resolved: str,
    taxonomy_status: TaxonomyStatus,
    reg: TaxonomyRegistry,
) -> Decomposition:
    material_class = reg.material_class_map[resolved]
    if resolved in reg.decompositions:
        spec = reg.decompositions[resolved]
        return Decomposition(
            canonical_fiber=resolved,
            material_class=material_class,
            base_fiber=spec.base_fiber,
            sourcing_modifier=spec.sourcing_modifier,
            treatment_modifier=spec.treatment_modifier,
            fiber_variant_modifier=spec.fiber_variant_modifier,
            taxonomy_status=taxonomy_status,
            decomposition_status="decomposed",
        )

    if resolved in reg.uncertain_canonical_decompositions:
        return Decomposition(
            canonical_fiber=resolved,
            material_class=material_class,
            base_fiber=None,
            sourcing_modifier=None,
            treatment_modifier=None,
            fiber_variant_modifier=None,
            taxonomy_status=taxonomy_status,
            decomposition_status="uncertain",
        )

    if resolved in reg.non_fiber_materials or material_class != "fiber":
        return Decomposition(
            canonical_fiber=resolved,
            material_class=material_class,
            base_fiber=None,
            sourcing_modifier=None,
            treatment_modifier=None,
            fiber_variant_modifier=None,
            taxonomy_status=taxonomy_status,
            decomposition_status="non_fiber",
        )

    return Decomposition(
        canonical_fiber=resolved,
        material_class=material_class,
        base_fiber=resolved,
        sourcing_modifier=None,
        treatment_modifier=None,
        fiber_variant_modifier=None,
        taxonomy_status=taxonomy_status,
        decomposition_status="exact_base",
    )


def decompose_canonical_fiber(
    value: object,
    registry: TaxonomyRegistry | None = None,
) -> Decomposition:
    """Classify and decompose a catalog material token (English aliases only, per mappings.py)."""
    if not isinstance(value, str):
        return Decomposition(
            canonical_fiber=None,
            material_class=None,
            base_fiber=None,
            sourcing_modifier=None,
            treatment_modifier=None,
            fiber_variant_modifier=None,
            taxonomy_status="invalid",
            decomposition_status="unsupported",
        )

    norm = normalize_material_lookup_key(value)
    if not norm:
        return Decomposition(
            canonical_fiber=None,
            material_class=None,
            base_fiber=None,
            sourcing_modifier=None,
            treatment_modifier=None,
            fiber_variant_modifier=None,
            taxonomy_status="invalid",
            decomposition_status="unsupported",
        )

    reg = registry if registry is not None else default_registry()

    if norm in reg.aliases_en:
        return _decompose_resolved(reg.aliases_en[norm], "mapped_alias", reg)

    if norm in reg.canonical:
        return _decompose_resolved(norm, "canonical", reg)

    if norm in reg.uncertain_terms:
        return Decomposition(
            canonical_fiber=norm,
            material_class=reg.material_class_map[norm],
            base_fiber=None,
            sourcing_modifier=None,
            treatment_modifier=None,
            fiber_variant_modifier=None,
            taxonomy_status="uncertain_review",
            decomposition_status="uncertain",
        )

    return Decomposition(
        canonical_fiber=norm,
        material_class="uncertain",
        base_fiber=None,
        sourcing_modifier=None,
        treatment_modifier=None,
        fiber_variant_modifier=None,
        taxonomy_status="unrecognized",
        decomposition_status="unsupported",
    )
