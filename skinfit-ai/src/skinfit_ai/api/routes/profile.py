"""POST /api/v1/profile/infer — B-1 profile inference endpoint (Stage 5.2).

Thin HTTP adapter over the pure inference library: authentication and
taxonomy pin are enforced here, inference itself lives in
``experiments/inference_contract.infer_from_contract``. Nothing is persisted;
Laravel owns storage and reconciliation.
"""

from __future__ import annotations

from fastapi import APIRouter, Depends

from skinfit_ai.dependencies.security import require_service_auth
from skinfit_ai.exceptions.errors import TaxonomyVersionMismatch
from skinfit_ai.experiments.inference_contract import (
    InferenceRequest,
    InferenceResponse,
    infer_from_contract,
)
from skinfit_ai.ranking.service import current_taxonomy_version
from skinfit_ai.schemas.errors import ErrorResponse

router = APIRouter(prefix="/api/v1/profile", tags=["profile-inference"])


@router.post(
    "/infer",
    response_model=InferenceResponse,
    summary="Infer profile preferences from aggregate evidence",
    description=(
        "Accepts aggregate evidence counts per context bucket plus explicit "
        "terms for precedence, and returns strong inferred buckets with a "
        "per-key evaluation outcome. Stateless: nothing is stored."
    ),
    dependencies=[Depends(require_service_auth)],
    responses={
        401: {"model": ErrorResponse, "description": "Missing or invalid service token."},
        409: {"model": ErrorResponse, "description": "Contract or taxonomy version mismatch."},
        413: {"model": ErrorResponse, "description": "Request body too large."},
        422: {"model": ErrorResponse, "description": "Request validation failed."},
        503: {"model": ErrorResponse, "description": "Taxonomy unavailable."},
    },
)
def infer_profile(payload: InferenceRequest) -> InferenceResponse:
    """Validate the taxonomy pin, then delegate to the pure inference library."""
    taxonomy_version = current_taxonomy_version()
    if (
        payload.expected_taxonomy_version is not None
        and payload.expected_taxonomy_version != taxonomy_version
    ):
        raise TaxonomyVersionMismatch(
            "Requested taxonomy version does not match the loaded taxonomy.",
            details={
                "expected": payload.expected_taxonomy_version,
                "actual": taxonomy_version,
            },
        )
    return infer_from_contract(payload, taxonomy_version=taxonomy_version)
