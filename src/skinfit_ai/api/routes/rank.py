"""POST /api/v1/rank — candidate ranking contract endpoint (Stage 3).

The route validates the envelope (taxonomy pin, candidate⊆allowed) and
delegates ordering to the injected RankingService. Until the engine lands,
the default service answers 503 ranking_unavailable; contract tests inject
a controlled stub through the application factory.
"""

from __future__ import annotations

from typing import Annotated

from fastapi import APIRouter, Depends, Request

from skinfit_ai.dependencies.security import get_ranking_service, require_service_auth
from skinfit_ai.exceptions.errors import (
    CandidateNotAllowed,
    TaxonomyVersionMismatch,
    resolve_request_id,
)
from skinfit_ai.ranking.service import RankingService, current_taxonomy_version
from skinfit_ai.schemas.errors import ErrorResponse
from skinfit_ai.schemas.rank import RankRequest, RankResponse

router = APIRouter(prefix="/api/v1", tags=["ranking"])


@router.post(
    "/rank",
    response_model=RankResponse,
    summary="Rank submitted candidates",
    description=(
        "Accepts the Hybrid Candidate Envelope (allowed_product_ids + "
        "inline_candidates), validates it, and returns a deterministic "
        "ordering. Returned ids are always a subset of submitted ids. "
        "Eligibility and verification decisions remain Laravel's."
    ),
    dependencies=[Depends(require_service_auth)],
    responses={
        401: {"model": ErrorResponse, "description": "Missing or invalid service token."},
        409: {"model": ErrorResponse, "description": "Taxonomy version mismatch."},
        413: {"model": ErrorResponse, "description": "Request body too large."},
        422: {"model": ErrorResponse, "description": "Validation or candidate-set failure."},
        503: {"model": ErrorResponse, "description": "Ranking engine or taxonomy unavailable."},
    },
)
def rank_candidates(
    payload: RankRequest,
    request: Request,
    service: Annotated[RankingService, Depends(get_ranking_service)],
) -> RankResponse:
    """Validate taxonomy pin + candidate allowance, then delegate ranking."""
    request_id = payload.request_id or resolve_request_id(request)
    taxonomy_version = current_taxonomy_version()
    expected = payload.expected_taxonomy_version
    if expected is not None and expected != taxonomy_version:
        raise TaxonomyVersionMismatch(
            "Requested taxonomy version does not match the loaded taxonomy.",
            details={"expected": expected, "actual": taxonomy_version},
        )
    allowed = set(payload.allowed_product_ids)
    offending = [c.product_id for c in payload.inline_candidates if c.product_id not in allowed]
    if offending:
        raise CandidateNotAllowed(
            "Inline candidate ids must be present in allowed_product_ids.",
            details={"product_ids": offending},
        )
    return service.rank(payload, request_id=request_id, taxonomy_version=taxonomy_version)
