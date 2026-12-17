"""Typed API errors and their mapping onto the structured ErrorResponse contract.

Handlers never leak tracebacks, secrets, or internal paths: validation details
keep only loc/msg/type, and HTTP errors use stable codes with generic messages.
"""

from __future__ import annotations

import uuid
from typing import Any

from fastapi import FastAPI, Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from starlette.exceptions import HTTPException as StarletteHTTPException

from skinfit_ai.schemas.errors import ErrorResponse


class ApiError(Exception):
    """Base class for errors that map directly onto the error contract."""

    status_code: int = 500
    code: str = "internal_error"

    def __init__(self, message: str, *, details: dict[str, Any] | None = None) -> None:
        super().__init__(message)
        self.message = message
        self.details = details


class AuthenticationFailed(ApiError):
    status_code = 401
    code = "authentication_failed"


class CandidateNotAllowed(ApiError):
    status_code = 422
    code = "candidate_not_allowed"


class TaxonomyVersionMismatch(ApiError):
    status_code = 409
    code = "taxonomy_version_mismatch"


class TaxonomyUnavailable(ApiError):
    status_code = 503
    code = "taxonomy_unavailable"


class RankingUnavailable(ApiError):
    status_code = 503
    code = "ranking_unavailable"


class PayloadTooLarge(ApiError):
    status_code = 413
    code = "payload_too_large"


_HTTP_CODES = {
    401: "authentication_failed",
    404: "not_found",
    405: "method_not_allowed",
    413: "payload_too_large",
    422: "validation_error",
}


def resolve_request_id(request: Request) -> str:
    """Correlation id: caller-supplied header wins, otherwise generate one."""
    supplied = request.headers.get("x-request-id")
    if supplied:
        return supplied
    return uuid.uuid4().hex


def _error_response(
    request: Request, *, status_code: int, code: str, message: str, details: dict[str, Any] | None
) -> JSONResponse:
    body = ErrorResponse(
        code=code,
        message=message,
        details=details,
        request_id=resolve_request_id(request),
    )
    return JSONResponse(status_code=status_code, content=body.model_dump(mode="json"))


async def _api_error_handler(request: Request, exc: Exception) -> JSONResponse:
    assert isinstance(exc, ApiError)
    return _error_response(
        request,
        status_code=exc.status_code,
        code=exc.code,
        message=exc.message,
        details=exc.details,
    )


async def _validation_handler(request: Request, exc: Exception) -> JSONResponse:
    assert isinstance(exc, RequestValidationError)
    errors = [
        {
            "loc": ".".join(str(part) for part in item["loc"]),
            "msg": str(item["msg"]),
            "type": str(item["type"]),
        }
        for item in exc.errors()
    ]
    # Contract-version negotiation is a version conflict (409), not a generic
    # validation failure — scoped to the profile inference endpoint only so
    # /api/v1/rank error behavior is untouched.
    if request.url.path == "/api/v1/profile/infer" and any(
        str(item["loc"][-1]) == "contract_version" for item in exc.errors()
    ):
        return _error_response(
            request,
            status_code=409,
            code="contract_version_mismatch",
            message="Unsupported or missing contract_version.",
            details={"errors": errors},
        )
    return _error_response(
        request,
        status_code=422,
        code="validation_error",
        message="Request validation failed.",
        details={"errors": errors},
    )


async def _http_exception_handler(request: Request, exc: Exception) -> JSONResponse:
    assert isinstance(exc, StarletteHTTPException)
    code = _HTTP_CODES.get(exc.status_code, "http_error")
    message = exc.detail if isinstance(exc.detail, str) else "Request failed."
    return _error_response(
        request, status_code=exc.status_code, code=code, message=message, details=None
    )


def register_exception_handlers(app: FastAPI) -> None:
    """Attach the structured error contract to an application instance."""
    app.add_exception_handler(ApiError, _api_error_handler)
    app.add_exception_handler(RequestValidationError, _validation_handler)
    app.add_exception_handler(StarletteHTTPException, _http_exception_handler)
