"""Stage 3 API contract tests for POST /api/v1/rank (stub-controlled, no engine).

Covers the frozen contract: valid request, missing/invalid fields, empty and
duplicate candidates, count limits, auth, response schema, subset invariant,
deterministic tie-break, structured errors, taxonomy pin, readiness, docs
policy, and body-size limit. The real ranking engine does not exist yet;
StubRankingService is a test double injected through the factory.
"""

from __future__ import annotations

from typing import Any

import pytest
from fastapi.testclient import TestClient
from pydantic import SecretStr

from skinfit_ai.api.app import create_app
from skinfit_ai.config import Settings
from skinfit_ai.ranking.service import UnavailableRankingService
from skinfit_ai.schemas.rank import RankedCandidate, RankRequest, RankResponse

TOKEN = "test-service-token-for-contract-0123456789"
AUTH = {"X-Service-Token": TOKEN}


class StubRankingService:
    """Deterministic test double: equal scores, tie-break by product_id ascending."""

    def rank(self, request: RankRequest, *, request_id: str, taxonomy_version: str) -> RankResponse:
        ordered = sorted(request.inline_candidates, key=lambda c: c.product_id)
        return RankResponse(
            request_id=request_id,
            algorithm="stub",
            algorithm_version="test-1",
            taxonomy_version=taxonomy_version,
            ranked=[
                RankedCandidate(
                    product_id=candidate.product_id,
                    score=0.5,
                    rank=index + 1,
                    reason_codes=["stub_equal_score"],
                )
                for index, candidate in enumerate(ordered)
            ],
        )


def _client(**settings_overrides: Any) -> TestClient:
    settings = Settings(app_env="testing", service_token=SecretStr(TOKEN), **settings_overrides)
    return TestClient(create_app(settings, ranking_service=StubRankingService()))


def _payload(**overrides: Any) -> dict[str, Any]:
    payload: dict[str, Any] = {
        "request_id": "req-contract-1",
        "allowed_product_ids": ["prod-b", "prod-a", "prod-c"],
        "inline_candidates": [
            {"product_id": "prod-b", "category": "top", "materials": [{"raw_label": "Cotton"}]},
            {"product_id": "prod-a", "category": "top", "materials": [{"raw_label": "Katun"}]},
        ],
        "preferences": {"preferred_materials": ["cotton"], "avoided_materials": ["wool"]},
    }
    payload.update(overrides)
    return payload


def _assert_error_shape(body: dict[str, Any], code: str) -> None:
    assert set(body) == {"code", "message", "details", "request_id"}
    assert body["code"] == code
    assert isinstance(body["message"], str) and body["message"]
    assert body["request_id"]


# 1. Valid request + 9. response schema + 10. subset + 11. deterministic tie-break.
def test_valid_request_returns_contract_response() -> None:
    response = _client().post("/api/v1/rank", json=_payload(), headers=AUTH)

    assert response.status_code == 200
    parsed = RankResponse.model_validate(response.json())
    assert parsed.request_id == "req-contract-1"
    assert parsed.algorithm == "stub"
    assert parsed.taxonomy_version == "1.0.0"
    # Equal stub scores -> stable tie-break by product_id ascending.
    assert [item.product_id for item in parsed.ranked] == ["prod-a", "prod-b"]
    assert [item.rank for item in parsed.ranked] == [1, 2]
    # Subset invariant: only inline-and-allowed ids come back (prod-c excluded).
    assert {item.product_id for item in parsed.ranked} <= {"prod-a", "prod-b", "prod-c"}


def test_ranking_is_deterministic_across_calls() -> None:
    client = _client()
    first = client.post("/api/v1/rank", json=_payload(), headers=AUTH)
    second = client.post("/api/v1/rank", json=_payload(), headers=AUTH)
    assert first.json() == second.json()


def test_request_id_header_is_echoed_when_payload_omits_it() -> None:
    payload = _payload(request_id=None)
    response = _client().post(
        "/api/v1/rank", json=payload, headers={**AUTH, "x-request-id": "corr-42"}
    )
    assert response.status_code == 200
    assert response.json()["request_id"] == "corr-42"


# 2. Missing required fields + 3. invalid types + 12. error structure.
@pytest.mark.parametrize("missing", ["allowed_product_ids", "inline_candidates"])
def test_missing_required_fields_return_structured_422(missing: str) -> None:
    payload = _payload()
    del payload[missing]
    response = _client().post("/api/v1/rank", json=payload, headers=AUTH)
    assert response.status_code == 422
    _assert_error_shape(response.json(), "validation_error")
    errors = response.json()["details"]["errors"]
    assert any(missing in error["loc"] for error in errors)
    # Sanitized: no echoed input values leak into error details.
    assert all(set(error) == {"loc", "msg", "type"} for error in errors)


def test_invalid_field_types_return_structured_422() -> None:
    response = _client().post(
        "/api/v1/rank", json=_payload(allowed_product_ids="prod-a"), headers=AUTH
    )
    assert response.status_code == 422
    _assert_error_shape(response.json(), "validation_error")


# 4. Empty candidates.
def test_empty_inline_candidates_rejected() -> None:
    response = _client().post("/api/v1/rank", json=_payload(inline_candidates=[]), headers=AUTH)
    assert response.status_code == 422
    _assert_error_shape(response.json(), "validation_error")


# 5. Duplicate ids (allowed list and inline candidates).
def test_duplicate_allowed_ids_rejected() -> None:
    response = _client().post(
        "/api/v1/rank",
        json=_payload(allowed_product_ids=["prod-a", "prod-a"]),
        headers=AUTH,
    )
    assert response.status_code == 422
    _assert_error_shape(response.json(), "validation_error")


def test_duplicate_inline_candidate_ids_rejected() -> None:
    dupes = [{"product_id": "prod-a"}, {"product_id": "prod-a"}]
    response = _client().post("/api/v1/rank", json=_payload(inline_candidates=dupes), headers=AUTH)
    assert response.status_code == 422
    _assert_error_shape(response.json(), "validation_error")


# 6. Count limit.
def test_inline_candidate_count_limit_enforced() -> None:
    many = [{"product_id": f"prod-{index:04d}"} for index in range(501)]
    payload = _payload(allowed_product_ids=[c["product_id"] for c in many], inline_candidates=many)
    response = _client().post("/api/v1/rank", json=payload, headers=AUTH)
    assert response.status_code == 422
    _assert_error_shape(response.json(), "validation_error")


# Candidate outside the allowed set -> dedicated 422 code.
def test_candidate_not_in_allowed_ids_rejected() -> None:
    response = _client().post(
        "/api/v1/rank",
        json=_payload(allowed_product_ids=["prod-a"]),
        headers=AUTH,
    )
    assert response.status_code == 422
    body = response.json()
    _assert_error_shape(body, "candidate_not_allowed")
    assert body["details"]["product_ids"] == ["prod-b"]


# Taxonomy pin mismatch -> 409.
def test_taxonomy_version_mismatch_returns_409() -> None:
    response = _client().post(
        "/api/v1/rank",
        json=_payload(expected_taxonomy_version="9.9.9"),
        headers=AUTH,
    )
    assert response.status_code == 409
    _assert_error_shape(response.json(), "taxonomy_version_mismatch")


# 7. Invalid authentication + 8. valid authentication.
@pytest.mark.parametrize(
    "headers", [{}, {"X-Service-Token": "wrong-token"}, {"X-Service-Token": ""}]
)
def test_missing_or_wrong_token_returns_401(headers: dict[str, str]) -> None:
    response = _client().post("/api/v1/rank", json=_payload(), headers=headers)
    assert response.status_code == 401
    _assert_error_shape(response.json(), "authentication_failed")
    assert TOKEN not in response.text


def test_no_token_configured_allows_non_production() -> None:
    client = TestClient(
        create_app(Settings(app_env="development"), ranking_service=StubRankingService())
    )
    assert client.post("/api/v1/rank", json=_payload()).status_code == 200


# Explicitly unavailable service -> 503 (default factory now serves the real engine;
# see tests/test_recommendation_engine.py for engine behavior).
def test_unavailable_service_reports_ranking_unavailable() -> None:
    client = TestClient(
        create_app(
            Settings(app_env="testing", service_token=SecretStr(TOKEN)),
            ranking_service=UnavailableRankingService(),
        )
    )
    response = client.post("/api/v1/rank", json=_payload(), headers=AUTH)
    assert response.status_code == 503
    _assert_error_shape(response.json(), "ranking_unavailable")


# Health is liveness (unauthenticated); ready proves taxonomy integrity.
def test_health_and_ready_endpoints() -> None:
    client = _client()
    health = client.get("/health")
    assert health.status_code == 200
    assert health.json()["status"] == "ok"
    ready = client.get("/ready")
    assert ready.status_code == 200
    assert ready.json() == {"status": "ready", "taxonomy_version": "1.0.0"}


# Unknown routes also follow the structured error contract.
def test_unknown_route_uses_error_contract() -> None:
    response = _client().get("/api/v1/nope")
    assert response.status_code == 404
    _assert_error_shape(response.json(), "not_found")


# Production: interactive docs/OpenAPI disabled.
def test_production_disables_docs() -> None:
    client = TestClient(
        create_app(
            Settings(app_env="production", service_token=SecretStr("p" * 32)),
            ranking_service=StubRankingService(),
        )
    )
    assert client.get("/docs").status_code == 404
    assert client.get("/openapi.json").status_code == 404
    assert client.get("/health").status_code == 200


def test_development_exposes_openapi_with_rank_path() -> None:
    client = _client()
    spec = client.get("/openapi.json")
    assert spec.status_code == 200
    assert "/api/v1/rank" in spec.json()["paths"]
    assert "RankRequest" in spec.json()["components"]["schemas"]


# Oversized declared body -> 413 before parsing.
def test_oversized_body_rejected_with_413() -> None:
    response = _client().post("/api/v1/rank", content=b"x" * (1_048_576 + 1), headers={**AUTH})
    assert response.status_code == 413
    _assert_error_shape(response.json(), "payload_too_large")
