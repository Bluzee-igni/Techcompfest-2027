"""HTTP middleware for the API layer.

``RequestSizeLimitMiddleware`` rejects oversized bodies by ``Content-Length``
before routing/parsing, answering with the structured error contract (413).
Limitation: chunked bodies without Content-Length are not measured here;
a streaming counter belongs with the deployment hardening stage.
"""

from __future__ import annotations

import json
import uuid

from starlette.datastructures import Headers
from starlette.types import ASGIApp, Receive, Scope, Send

from skinfit_ai.exceptions.errors import PayloadTooLarge
from skinfit_ai.schemas.errors import ErrorResponse

MAX_BODY_BYTES = 1_048_576


class RequestSizeLimitMiddleware:
    """Reject requests whose declared body size exceeds the contract limit."""

    def __init__(self, app: ASGIApp, max_body_bytes: int = MAX_BODY_BYTES) -> None:
        self.app = app
        self.max_body_bytes = max_body_bytes

    async def __call__(self, scope: Scope, receive: Receive, send: Send) -> None:
        if scope["type"] == "http":
            headers = Headers(scope=scope)
            declared = headers.get("content-length", "")
            if declared.isdigit() and int(declared) > self.max_body_bytes:
                request_id = headers.get("x-request-id") or uuid.uuid4().hex
                body = ErrorResponse(
                    code=PayloadTooLarge.code,
                    message="Request body exceeds the maximum allowed size.",
                    details={"max_body_bytes": self.max_body_bytes},
                    request_id=request_id,
                ).model_dump(mode="json")
                payload = json.dumps(body).encode("utf-8")
                await send(
                    {
                        "type": "http.response.start",
                        "status": PayloadTooLarge.status_code,
                        "headers": [
                            (b"content-type", b"application/json"),
                            (b"content-length", str(len(payload)).encode("ascii")),
                        ],
                    }
                )
                await send({"type": "http.response.body", "body": payload})
                return
        await self.app(scope, receive, send)
