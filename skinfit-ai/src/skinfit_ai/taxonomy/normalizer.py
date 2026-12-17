"""Runtime material preference normalizer — parity port of Laravel MaterialTextNormalizer."""

from __future__ import annotations

from collections.abc import Sequence

from skinfit_ai.taxonomy.models import (
    MaterialListNormalization,
    MaterialNormalization,
    Modifiers,
    TaxonomyStatus,
    UnresolvedTerm,
)
from skinfit_ai.taxonomy.registry import TaxonomyRegistry, default_registry
from skinfit_ai.taxonomy.text import clean_material_text, php_scalar_to_str

_EMPTY_MODIFIERS = Modifiers()


def _build_resolved(
    raw_input: str,
    normalized_input: str,
    canonical_material: str,
    taxonomy_status: TaxonomyStatus,
    reg: TaxonomyRegistry,
) -> MaterialNormalization:
    if canonical_material in reg.decompositions:
        spec = reg.decompositions[canonical_material]
        return MaterialNormalization(
            raw_input=raw_input,
            normalized_input=normalized_input,
            canonical_material=canonical_material,
            base_fiber=spec.base_fiber,
            modifiers=Modifiers(
                sourcing_modifier=spec.sourcing_modifier,
                treatment_modifier=spec.treatment_modifier,
                fiber_variant_modifier=spec.fiber_variant_modifier,
            ),
            taxonomy_status=taxonomy_status,
            normalization_status="resolved",
        )

    is_uncertain_decomp = canonical_material in reg.uncertain_canonical_decompositions
    is_non_fiber_or_uncertain = (
        canonical_material in reg.non_fiber_materials or is_uncertain_decomp
    )
    return MaterialNormalization(
        raw_input=raw_input,
        normalized_input=normalized_input,
        canonical_material=canonical_material,
        base_fiber=None if is_non_fiber_or_uncertain else canonical_material,
        modifiers=_EMPTY_MODIFIERS,
        taxonomy_status=taxonomy_status,
        normalization_status="ambiguous" if is_uncertain_decomp else "resolved",
    )


def normalize_material(
    raw_input: str,
    registry: TaxonomyRegistry | None = None,
) -> MaterialNormalization:
    """Normalize a single material text input conservatively against the taxonomy."""
    reg = registry if registry is not None else default_registry()
    normalized_input = clean_material_text(raw_input)

    if normalized_input == "":
        return MaterialNormalization(
            raw_input=raw_input,
            normalized_input="",
            canonical_material=None,
            base_fiber=None,
            modifiers=_EMPTY_MODIFIERS,
            taxonomy_status="invalid",
            normalization_status="invalid",
        )

    if normalized_input in reg.aliases_en:
        return _build_resolved(
            raw_input,
            normalized_input,
            reg.aliases_en[normalized_input],
            "mapped_alias",
            reg,
        )

    if normalized_input in reg.aliases_id:
        return _build_resolved(
            raw_input,
            normalized_input,
            reg.aliases_id[normalized_input],
            "mapped_alias",
            reg,
        )

    if normalized_input in reg.canonical:
        return _build_resolved(
            raw_input,
            normalized_input,
            normalized_input,
            "canonical",
            reg,
        )

    if normalized_input in reg.uncertain_terms:
        return MaterialNormalization(
            raw_input=raw_input,
            normalized_input=normalized_input,
            canonical_material=None,
            base_fiber=None,
            modifiers=_EMPTY_MODIFIERS,
            taxonomy_status="uncertain_review",
            normalization_status="ambiguous",
        )

    return MaterialNormalization(
        raw_input=raw_input,
        normalized_input=normalized_input,
        canonical_material=None,
        base_fiber=None,
        modifiers=_EMPTY_MODIFIERS,
        taxonomy_status="unrecognized",
        normalization_status="unknown",
    )


def normalize_material_list(
    inputs: Sequence[object],
    registry: TaxonomyRegistry | None = None,
) -> MaterialListNormalization:
    """Normalize a list of material preference inputs, preserving unresolved terms fail-closed."""
    reg = registry if registry is not None else default_registry()
    items: list[MaterialNormalization] = []
    effective: list[str] = []
    seen_effective: set[str] = set()
    unresolved: list[UnresolvedTerm] = []

    for raw in inputs:
        if not isinstance(raw, str):
            coerced_raw = php_scalar_to_str(raw)
            invalid_item = MaterialNormalization(
                raw_input=coerced_raw,
                normalized_input="",
                canonical_material=None,
                base_fiber=None,
                modifiers=_EMPTY_MODIFIERS,
                taxonomy_status="invalid",
                normalization_status="invalid",
            )
            items.append(invalid_item)
            unresolved.append(
                UnresolvedTerm(
                    raw_input=coerced_raw,
                    normalized_input="",
                    normalization_status="invalid",
                    taxonomy_status="invalid",
                )
            )
            continue

        result = normalize_material(raw, reg)
        items.append(result)

        if result.normalization_status == "resolved" and result.canonical_material is not None:
            if result.canonical_material not in seen_effective:
                seen_effective.add(result.canonical_material)
                effective.append(result.canonical_material)
        elif result.normalized_input != "":
            if result.normalized_input not in seen_effective:
                seen_effective.add(result.normalized_input)
                effective.append(result.normalized_input)
            unresolved.append(
                UnresolvedTerm(
                    raw_input=result.raw_input,
                    normalized_input=result.normalized_input,
                    normalization_status=result.normalization_status,
                    taxonomy_status=result.taxonomy_status,
                )
            )

    return MaterialListNormalization(
        items=tuple(items),
        effective_terms=tuple(effective),
        unresolved_terms=tuple(unresolved),
    )
