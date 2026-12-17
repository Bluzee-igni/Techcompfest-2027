"""Request/response contract for POST /api/v1/rank (Hybrid Candidate Envelope).

Frozen in Stage 3. No ranking engine exists yet: these models only describe the
wire contract. Fields beyond product/material identity are proposals pending
Laravel/product confirmation (see docs/stage-3/API_CONTRACT_DESIGN.md §14).
"""

from __future__ import annotations

import math
from typing import Annotated, Literal

from pydantic import BaseModel, ConfigDict, Field, field_validator, model_validator

ContactLikelihood = Literal["likely_direct", "possible_direct", "unlikely_direct", "unknown"]

MAX_ALLOWED_PRODUCT_IDS = 5000
MAX_INLINE_CANDIDATES = 500
MAX_MATERIALS_PER_CANDIDATE = 50
MAX_PRODUCT_ID_LENGTH = 255  # aligned with Laravel v2_products.product_id (Stage 4.2)
MAX_PREFERENCE_TERMS = 100

ScalarValue = str | int | float | bool | None


class MaterialInput(BaseModel):
    """One material component as supplied inline by Laravel (taxonomy-mirroring fields).

    Stage 7 (experimental engine): ``percentage`` scales the preferred-material
    boost by relative composition share when every row carries one, and
    ``contact_likelihood`` scales it by contact weight when present. Both are
    strictly validated here; the Laravel serializer does not emit
    ``contact_likelihood`` yet, so contact scoring stays dormant on the wire
    until the sender provides it. The sourcing/treatment/variant modifiers
    remain transport-only.
    """

    model_config = ConfigDict(extra="forbid")

    raw_label: str = Field(min_length=1, max_length=256)
    canonical_material: str | None = Field(default=None, max_length=128)
    material_class: str | None = Field(default=None, max_length=64)
    base_fiber: str | None = Field(default=None, max_length=128)
    taxonomy_status: str | None = Field(default=None, max_length=32)
    percentage: float | None = Field(default=None, ge=0.0, le=100.0)
    contact_likelihood: ContactLikelihood | None = None
    sourcing_modifier: str | None = Field(default=None, max_length=64)
    treatment_modifier: str | None = Field(default=None, max_length=64)
    fiber_variant_modifier: str | None = Field(default=None, max_length=64)
    decomposition_status: str | None = Field(default=None, max_length=64)


class CandidateInput(BaseModel):
    """One inline candidate. Carries only ranking-relevant, non-personal data."""

    model_config = ConfigDict(extra="forbid")

    product_id: str = Field(min_length=1, max_length=MAX_PRODUCT_ID_LENGTH)
    category: str | None = Field(default=None, max_length=64)
    subcategory: str | None = Field(default=None, max_length=128)
    materials: list[MaterialInput] = Field(
        default_factory=list, max_length=MAX_MATERIALS_PER_CANDIDATE
    )
    color_families: list[Annotated[str, Field(max_length=64)]] = Field(
        default_factory=list, max_length=50
    )
    attributes: dict[str, ScalarValue] = Field(default_factory=dict, max_length=50)

    @field_validator("product_id", mode="after")
    @classmethod
    def _strip_product_id(cls, value: str) -> str:
        stripped = value.strip()
        if not stripped:
            raise ValueError("product_id must not be blank")
        return stripped


class PreferenceInput(BaseModel):
    """Ranking preference context. PROPOSED fields pending Laravel confirmation."""

    model_config = ConfigDict(extra="forbid")

    preferred_materials: list[Annotated[str, Field(max_length=128)]] = Field(
        default_factory=list, max_length=MAX_PREFERENCE_TERMS
    )
    avoided_materials: list[Annotated[str, Field(max_length=128)]] = Field(
        default_factory=list, max_length=MAX_PREFERENCE_TERMS
    )


class RankRequest(BaseModel):
    """Hybrid Candidate Envelope: allowed IDs (eligibility decided by Laravel) + inline detail."""

    model_config = ConfigDict(extra="forbid")

    request_id: str | None = Field(default=None, min_length=1, max_length=128)
    allowed_product_ids: list[Annotated[str, Field(max_length=MAX_PRODUCT_ID_LENGTH)]] = Field(
        min_length=1, max_length=MAX_ALLOWED_PRODUCT_IDS
    )
    inline_candidates: list[CandidateInput] = Field(min_length=1, max_length=MAX_INLINE_CANDIDATES)
    preferences: PreferenceInput | None = None
    expected_taxonomy_version: str | None = Field(default=None, max_length=32)

    @model_validator(mode="after")
    def _ids_must_be_unique(self) -> RankRequest:
        allowed = [pid.strip() for pid in self.allowed_product_ids]
        if any(not pid for pid in allowed):
            raise ValueError("allowed_product_ids must not contain blank ids")
        if len(set(allowed)) != len(allowed):
            raise ValueError("allowed_product_ids contains duplicates")
        self.allowed_product_ids = allowed
        inline_ids = [c.product_id for c in self.inline_candidates]
        if len(set(inline_ids)) != len(inline_ids):
            raise ValueError("inline_candidates contains duplicate product_ids")
        return self


class RankedCandidate(BaseModel):
    """One ranked candidate. Never carries eligibility or verification status."""

    model_config = ConfigDict(extra="forbid")

    product_id: str
    score: float
    rank: int = Field(ge=1)
    reason_codes: list[str] = Field(default_factory=list)

    @field_validator("score", mode="after")
    @classmethod
    def _score_must_be_finite(cls, value: float) -> float:
        if not math.isfinite(value):
            raise ValueError("score must be finite")
        return value


class RankResponse(BaseModel):
    """Deterministic ranking result. Invariant: returned ids subset of submitted ids."""

    model_config = ConfigDict(extra="forbid")

    request_id: str
    algorithm: str
    algorithm_version: str
    taxonomy_version: str
    ranked: list[RankedCandidate] = Field(default_factory=list)
