"""FastAPI dependencies: application settings, ranking service, service-to-service auth.

Authentication uses the ``X-Service-Token`` header compared in constant time.
When no token is configured (development/testing only — production settings
require one), requests are allowed; once a token exists it is always required.
"""

from __future__ import annotations

import secrets
from typing import Annotated, cast

from fastapi import Depends, Header, Request

from skinfit_ai.config import Settings
from skinfit_ai.exceptions.errors import AuthenticationFailed
from skinfit_ai.ranking.service import RankingService


def get_app_settings(request: Request) -> Settings:
    """Return the Settings instance bound to the running application."""
    return cast(Settings, request.app.state.settings)


def get_ranking_service(request: Request) -> RankingService:
    """Return the RankingService bound to the running application."""
    return cast(RankingService, request.app.state.ranking_service)


def require_service_auth(
    settings: Annotated[Settings, Depends(get_app_settings)],
    x_service_token: Annotated[str | None, Header(alias="X-Service-Token")] = None,
) -> None:
    """Reject missing/invalid service tokens with 401 (constant-time compare)."""
    expected = settings.service_token
    if expected is None:
        return
    provided = x_service_token or ""
    if not secrets.compare_digest(
        provided.encode("utf-8"), expected.get_secret_value().encode("utf-8")
    ):
        raise AuthenticationFailed("Invalid or missing service token.")
