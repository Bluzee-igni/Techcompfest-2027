"""FastAPI application factory for skinfit-ai."""

from fastapi import FastAPI

from skinfit_ai import __version__
from skinfit_ai.api.middleware import RequestSizeLimitMiddleware
from skinfit_ai.api.routes.health import router as health_router
from skinfit_ai.api.routes.profile import router as profile_router
from skinfit_ai.api.routes.rank import router as rank_router
from skinfit_ai.config import Settings, get_settings
from skinfit_ai.exceptions.errors import register_exception_handlers
from skinfit_ai.ranking.rule_based import RuleBasedV2RankingService
from skinfit_ai.ranking.service import RankingService


def create_app(
    settings: Settings | None = None, ranking_service: RankingService | None = None
) -> FastAPI:
    """Create and configure the stateless SkinFit AI FastAPI application.

    Interactive docs/OpenAPI are disabled in production. The ranking service
    defaults to the Rule-Based V2 engine; tests may inject a stub or the
    unavailable service via ``ranking_service``.
    """
    resolved_settings = settings if settings is not None else get_settings()
    production = resolved_settings.app_env == "production"

    app = FastAPI(
        title=resolved_settings.app_name,
        version=__version__,
        description="Stateless candidate ranking service for SkinFit.",
        docs_url=None if production else "/docs",
        redoc_url=None if production else "/redoc",
        openapi_url=None if production else "/openapi.json",
    )
    app.state.settings = resolved_settings
    app.state.ranking_service = ranking_service or RuleBasedV2RankingService()
    app.add_middleware(RequestSizeLimitMiddleware)
    register_exception_handlers(app)
    app.include_router(health_router)
    app.include_router(rank_router)
    app.include_router(profile_router)
    return app
