"""Immutable data contracts. Field names intentionally mirror the Laravel PHP array keys."""

from __future__ import annotations

from typing import Literal

from pydantic import BaseModel, ConfigDict

TaxonomyStatus = Literal["canonical", "mapped_alias", "uncertain_review", "unrecognized", "invalid"]
NormalizationStatus = Literal["resolved", "ambiguous", "unknown", "invalid"]
DecompositionStatus = Literal["exact_base", "decomposed", "non_fiber", "uncertain", "unsupported"]


class _Frozen(BaseModel):
    model_config = ConfigDict(frozen=True)


class Modifiers(_Frozen):
    sourcing_modifier: str | None = None
    treatment_modifier: str | None = None
    fiber_variant_modifier: str | None = None


class DecompositionSpec(_Frozen):
    base_fiber: str | None = None
    sourcing_modifier: str | None = None
    treatment_modifier: str | None = None
    fiber_variant_modifier: str | None = None


class MaterialNormalization(_Frozen):
    raw_input: str
    normalized_input: str
    canonical_material: str | None
    base_fiber: str | None
    modifiers: Modifiers
    taxonomy_status: TaxonomyStatus
    normalization_status: NormalizationStatus


class UnresolvedTerm(_Frozen):
    raw_input: str
    normalized_input: str
    normalization_status: NormalizationStatus
    taxonomy_status: TaxonomyStatus


class MaterialListNormalization(_Frozen):
    items: tuple[MaterialNormalization, ...]
    effective_terms: tuple[str, ...]
    unresolved_terms: tuple[UnresolvedTerm, ...]


class Decomposition(_Frozen):
    canonical_fiber: str | None
    material_class: str | None
    base_fiber: str | None
    sourcing_modifier: str | None
    treatment_modifier: str | None
    fiber_variant_modifier: str | None
    taxonomy_status: TaxonomyStatus
    decomposition_status: DecompositionStatus
