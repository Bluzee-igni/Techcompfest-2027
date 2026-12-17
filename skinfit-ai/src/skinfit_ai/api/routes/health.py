"""Health (liveness) and readiness endpoints.

``/health`` is unauthenticated liveness for probes/orchestrators.
``/ready`` additionally proves the checksummed taxonomy loads; both are
unauthenticated by design (internal deployment), while data endpoints
require the service token.
"""

from typing import Literal

from fastapi import APIRouter, Request
from pydantic import BaseModel

from skinfit_ai import __version__
from skinfit_ai.config import AppEnvironment, Settings
from skinfit_ai.ranking.service import current_taxonomy_version


class HealthResponse(BaseModel):
    """Response payload returned by GET /health."""

    status: Literal["ok"]
    service: str
    version: str
    environment: AppEnvironment


class ReadyResponse(BaseModel):
    """Response payload returned by GET /ready (taxonomy integrity proven)."""

    status: Literal["ready"]
    taxonomy_version: str


router = APIRouter(tags=["system"])


@router.get("/health", response_model=HealthResponse)
def get_health(request: Request) -> HealthResponse:
    """Return service liveness and environment metadata."""
    settings: Settings = request.app.state.settings
    return HealthResponse(
        status="ok",
        service=settings.app_name,
        version=__version__,
        environment=settings.app_env,
    )


@router.get("/ready", response_model=ReadyResponse)
def get_ready() -> ReadyResponse:
    """Return readiness: 200 only when the taxonomy passes integrity checks."""
    return ReadyResponse(status="ready", taxonomy_version=current_taxonomy_version())
